<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AdminAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    }

    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create(['organization_id' => null]);
        $user->assignRole('Super Admin');

        return $user;
    }

    private function log(
        string $description,
        ?Organization $organization = null,
        ?User $causer = null,
        array $properties = [],
        string $logName = 'default',
        ?string $event = 'created',
        mixed $createdAt = null,
    ): Activity {
        return Activity::create([
            'log_name' => $logName,
            'description' => $description,
            'event' => $event,
            'properties' => $properties,
            'organization_id' => $organization?->id,
            'causer_type' => $causer ? User::class : null,
            'causer_id' => $causer?->id,
            'created_at' => $createdAt ?? now(),
            'updated_at' => $createdAt ?? now(),
        ]);
    }

    public function test_non_super_admin_cannot_access_audit(): void
    {
        $org = Organization::factory()->create();
        $admin = User::factory()->create(['organization_id' => $org->id]);
        $admin->assignRole('Admin');

        $this->actingAs($admin)->get('/admin/audit')->assertForbidden();
    }

    public function test_super_admin_sees_activity_from_all_organizations(): void
    {
        $orgA = Organization::factory()->create(['name' => 'Alfa']);
        $orgB = Organization::factory()->create(['name' => 'Beta']);
        $causer = User::factory()->create(['organization_id' => $orgA->id, 'name' => 'Carla Causante']);
        $superAdmin = $this->makeSuperAdmin();

        // La creación de usuarios también se audita: partimos de un log limpio.
        Activity::query()->delete();

        $this->log('Tarea creada', $orgA, $causer);
        $this->log('Empresa suspendida', $orgB, logName: 'admin', event: 'updated');

        $this->actingAs($superAdmin)
            ->get('/admin/audit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Audit')
                ->where('platform_mode', true)
                ->where('activities.total', 2)
                ->where('summary.total', 2)
                ->has('activities.data', 2)
                ->has('organizationOptions', 3)
                ->has('eventOptions')
                ->has('logOptions'));
    }

    public function test_filters_by_organization(): void
    {
        $orgA = Organization::factory()->create(['name' => 'Alfa']);
        $orgB = Organization::factory()->create(['name' => 'Beta']);
        $superAdmin = $this->makeSuperAdmin();

        Activity::query()->delete();

        $this->log('Evento de Alfa', $orgA);
        $this->log('Evento de Beta', $orgB);

        $this->actingAs($superAdmin)
            ->get('/admin/audit?organization_id='.$orgA->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 1)
                ->where('activities.data.0.description', 'Evento de Alfa')
                ->where('activities.data.0.organization', 'Alfa')
                ->where('filters.organization_id', $orgA->id));
    }

    public function test_filters_by_event_and_log_channel(): void
    {
        $org = Organization::factory()->create();
        $superAdmin = $this->makeSuperAdmin();

        Activity::query()->delete();

        $this->log('Tarea creada', $org, logName: 'default', event: 'created');
        $this->log('Tarea actualizada', $org, logName: 'default', event: 'updated');
        $this->log('admin.organization.suspended', $org, logName: 'admin', event: null);

        $this->actingAs($superAdmin)
            ->get('/admin/audit?event=updated')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 1)
                ->where('activities.data.0.description', 'Tarea actualizada'));

        $this->actingAs($superAdmin)
            ->get('/admin/audit?log=admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 1)
                ->where('activities.data.0.log_label', 'Administración')
                ->where('activities.data.0.event_label', null));
    }

    public function test_searches_by_description_and_causer(): void
    {
        $org = Organization::factory()->create();
        $causer = User::factory()->create(['organization_id' => $org->id, 'name' => 'Carla Causante']);
        $superAdmin = $this->makeSuperAdmin();

        Activity::query()->delete();

        $this->log('Tarea publicada', $org, $causer);
        $this->log('Idea creada', $org);

        $this->actingAs($superAdmin)
            ->get('/admin/audit?search=publicada')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 1)
                ->where('activities.data.0.description', 'Tarea publicada'));

        $this->actingAs($superAdmin)
            ->get('/admin/audit?search=Carla')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 1)
                ->where('activities.data.0.causer', 'Carla Causante'));
    }

    public function test_filters_by_date_range(): void
    {
        $org = Organization::factory()->create();
        $superAdmin = $this->makeSuperAdmin();

        Activity::query()->delete();

        $this->log('Evento viejo', $org, createdAt: now()->subDays(10));
        $this->log('Evento reciente', $org, createdAt: now());

        $this->actingAs($superAdmin)
            ->get('/admin/audit?from='.now()->subDay()->toDateString())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 1)
                ->where('activities.data.0.description', 'Evento reciente'));

        $this->actingAs($superAdmin)
            ->get('/admin/audit?to='.now()->subDays(5)->toDateString())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 1)
                ->where('activities.data.0.description', 'Evento viejo'));
    }

    public function test_invalid_date_filter_is_ignored(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/audit?from=not-a-date&to=2026-13-45')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('filters.from', null));
    }

    public function test_changes_are_presented_from_properties(): void
    {
        $org = Organization::factory()->create();
        $superAdmin = $this->makeSuperAdmin();

        Activity::query()->delete();

        $this->log('Tarea actualizada', $org, properties: [
            'attributes' => ['title' => 'Nuevo título', 'status' => 'published'],
            'old' => ['title' => 'Viejo título'],
        ]);

        $this->actingAs($superAdmin)
            ->get('/admin/audit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.data.0.changes.0.key', 'title')
                ->where('activities.data.0.changes.0.value', 'Nuevo título')
                ->where('activities.data.0.changes.1.key', 'status'));
    }

    public function test_activities_are_paginated(): void
    {
        $org = Organization::factory()->create();
        $superAdmin = $this->makeSuperAdmin();

        Activity::query()->delete();

        foreach (range(1, 31) as $i) {
            $this->log("Evento {$i}", $org);
        }

        $this->actingAs($superAdmin)
            ->get('/admin/audit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activities.total', 31)
                ->has('activities.data', 30)
                ->has('activities.links'));
    }
}
