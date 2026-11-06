<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationSubscriptionEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminSubscriptionTest extends TestCase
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

    public function test_non_super_admin_cannot_access_subscriptions(): void
    {
        $org = Organization::factory()->create();
        $admin = User::factory()->create(['organization_id' => $org->id]);
        $admin->assignRole('Admin');

        $this->actingAs($admin)->get('/admin/subscriptions')->assertForbidden();
        $this->actingAs($admin)
            ->patch('/admin/companies/'.$org->id.'/suspend', ['note' => 'x'])
            ->assertForbidden();
    }

    public function test_index_renders_summary_and_companies(): void
    {
        Organization::factory()->create(['name' => 'Alfa', 'status' => Organization::STATUS_ACTIVE]);
        Organization::factory()->create([
            'name' => 'Beta',
            'status' => Organization::STATUS_TRIAL,
            'plan' => 'trial',
            'trial_ends_at' => now()->addDays(3),
        ]);
        Organization::factory()->create([
            'name' => 'Gamma',
            'status' => Organization::STATUS_TRIAL,
            'trial_ends_at' => now()->subDay(),
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/subscriptions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Subscriptions')
                ->where('platform_mode', true)
                // GrowthOS (migración) + Alfa + Beta + Gamma
                ->where('summary.total', 4)
                ->where('summary.active', 2)
                ->where('summary.trial', 1)
                ->where('summary.expired', 1)
                ->where('summary.trial_ending_soon', 1)
                ->has('organizations', 4)
                ->has('events.data')
                ->has('statusOptions')
                ->has('typeOptions'));
    }

    public function test_expired_trials_are_persisted_with_an_event(): void
    {
        $org = Organization::factory()->create([
            'name' => 'Vencida',
            'status' => Organization::STATUS_TRIAL,
            'trial_ends_at' => now()->subDays(2),
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/subscriptions')
            ->assertOk();

        $this->assertDatabaseHas('organizations', [
            'id' => $org->id,
            'status' => Organization::STATUS_EXPIRED,
        ]);

        $this->assertDatabaseHas('organization_subscription_events', [
            'organization_id' => $org->id,
            'type' => OrganizationSubscriptionEvent::TYPE_TRIAL_EXPIRED,
            'from_status' => Organization::STATUS_TRIAL,
            'to_status' => Organization::STATUS_EXPIRED,
        ]);
    }

    public function test_running_trials_are_not_expired(): void
    {
        $org = Organization::factory()->create([
            'status' => Organization::STATUS_TRIAL,
            'trial_ends_at' => now()->addDays(5),
        ]);

        $this->actingAs($this->makeSuperAdmin())->get('/admin/subscriptions')->assertOk();

        $this->assertDatabaseHas('organizations', [
            'id' => $org->id,
            'status' => Organization::STATUS_TRIAL,
        ]);
        $this->assertSame(0, OrganizationSubscriptionEvent::count());
    }

    public function test_companies_can_be_filtered_by_status_and_plan(): void
    {
        Organization::factory()->create(['name' => 'Plan Pro', 'status' => Organization::STATUS_ACTIVE, 'plan' => 'pro']);
        Organization::factory()->create(['name' => 'Plan Basico', 'status' => Organization::STATUS_ACTIVE, 'plan' => 'basico']);
        Organization::factory()->create(['name' => 'Suspendida', 'status' => Organization::STATUS_SUSPENDED]);

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/subscriptions?plan=pro')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('organizations', 1)
                ->where('organizations.0.name', 'Plan Pro'));

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/subscriptions?status=suspended')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('organizations', 1)
                ->where('organizations.0.name', 'Suspendida'));
    }

    public function test_suspend_and_reactivate_are_recorded_with_note(): void
    {
        $org = Organization::factory()->create(['status' => Organization::STATUS_ACTIVE]);
        $superAdmin = $this->makeSuperAdmin();

        $this->actingAs($superAdmin)
            ->patch('/admin/companies/'.$org->id.'/suspend', ['note' => 'Falta de pago'])
            ->assertRedirect();

        $this->assertDatabaseHas('organization_subscription_events', [
            'organization_id' => $org->id,
            'type' => OrganizationSubscriptionEvent::TYPE_SUSPENDED,
            'from_status' => Organization::STATUS_ACTIVE,
            'to_status' => Organization::STATUS_SUSPENDED,
            'note' => 'Falta de pago',
            'caused_by' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->patch('/admin/companies/'.$org->id.'/activate')
            ->assertRedirect();

        $this->assertDatabaseHas('organization_subscription_events', [
            'organization_id' => $org->id,
            'type' => OrganizationSubscriptionEvent::TYPE_REACTIVATED,
            'from_status' => Organization::STATUS_SUSPENDED,
            'to_status' => Organization::STATUS_ACTIVE,
        ]);
    }

    public function test_plan_change_is_recorded(): void
    {
        $org = Organization::factory()->create(['status' => Organization::STATUS_ACTIVE, 'plan' => 'basico']);

        $this->actingAs($this->makeSuperAdmin())
            ->patch('/admin/companies/'.$org->id.'/plan', [
                'plan' => 'pro',
                'trial_ends_at' => now()->addDays(10)->toDateString(),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('organization_subscription_events', [
            'organization_id' => $org->id,
            'type' => OrganizationSubscriptionEvent::TYPE_PLAN_CHANGED,
            'from_plan' => 'basico',
            'to_plan' => 'pro',
        ]);

        // El trial elegido cubre el día completo.
        $org->refresh();
        $this->assertSame('23:59:59', $org->trial_ends_at->format('H:i:s'));
    }

    public function test_setting_a_future_trial_on_an_expired_org_reactivates_it_as_trial(): void
    {
        $org = Organization::factory()->create([
            'status' => Organization::STATUS_EXPIRED,
            'plan' => null,
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->patch('/admin/companies/'.$org->id.'/plan', [
                'plan' => null,
                'trial_ends_at' => now()->addDays(14)->toDateString(),
                'note' => 'Segunda oportunidad',
            ])
            ->assertRedirect();

        $org->refresh();
        $this->assertSame(Organization::STATUS_TRIAL, $org->status);

        $this->assertDatabaseHas('organization_subscription_events', [
            'organization_id' => $org->id,
            'type' => OrganizationSubscriptionEvent::TYPE_TRIAL_STARTED,
            'from_status' => Organization::STATUS_EXPIRED,
            'to_status' => Organization::STATUS_TRIAL,
            'note' => 'Segunda oportunidad',
        ]);
    }

    public function test_company_creation_records_the_first_event(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->post('/company', ['name' => 'Nueva Empresa', 'primary_color' => '#123456'])
            ->assertRedirect();

        $org = Organization::where('name', 'Nueva Empresa')->firstOrFail();

        $this->assertDatabaseHas('organization_subscription_events', [
            'organization_id' => $org->id,
            'type' => OrganizationSubscriptionEvent::TYPE_CREATED,
            'to_status' => Organization::STATUS_ACTIVE,
        ]);
    }

    public function test_company_detail_includes_subscription_history(): void
    {
        $org = Organization::factory()->create(['status' => Organization::STATUS_ACTIVE]);

        OrganizationSubscriptionEvent::create([
            'organization_id' => $org->id,
            'type' => OrganizationSubscriptionEvent::TYPE_PLAN_CHANGED,
            'from_plan' => 'basico',
            'to_plan' => 'pro',
            'from_status' => Organization::STATUS_ACTIVE,
            'to_status' => Organization::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/companies/'.$org->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Companies/Show')
                ->has('subscriptionEvents', 1)
                ->where('subscriptionEvents.0.type', OrganizationSubscriptionEvent::TYPE_PLAN_CHANGED)
                ->where('subscriptionEvents.0.type_label', 'Cambio de plan'));
    }

    public function test_console_command_syncs_expired_trials(): void
    {
        $org = Organization::factory()->create([
            'status' => Organization::STATUS_TRIAL,
            'trial_ends_at' => now()->subHours(2),
        ]);

        $this->artisan('subscriptions:sync-expired')->assertSuccessful();

        $this->assertDatabaseHas('organizations', [
            'id' => $org->id,
            'status' => Organization::STATUS_EXPIRED,
        ]);

        // Idempotente: una segunda pasada no duplica eventos.
        $this->artisan('subscriptions:sync-expired')->assertSuccessful();

        $this->assertSame(
            1,
            OrganizationSubscriptionEvent::where('organization_id', $org->id)->count()
        );
    }
}
