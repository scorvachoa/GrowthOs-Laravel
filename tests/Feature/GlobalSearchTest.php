<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ExtraTask;
use App\Models\Idea;
use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\VideoTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Búsqueda global del command palette: cada grupo se poda por permiso y las
 * tareas respetan visibleTo() (propias + compartidas aceptadas), nunca datos de
 * otra empresa.
 */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $otherOrg;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create(['name' => 'Empresa Alfa']);
        $this->otherOrg = Organization::factory()->create(['name' => 'Empresa Beta']);

        $this->admin = User::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ana Admin',
            'email' => 'ana@example.com',
        ]);
        $this->admin->assignRole('Admin');

        $this->employee = User::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ema Empleada',
            'email' => 'ema@example.com',
        ]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo('view planning');
    }

    private function channel(Organization $org, ?string $name = null): Channel
    {
        return Channel::factory()->create([
            'organization_id' => $org->id,
            'name' => $name ?? 'canal-'.uniqid(),
        ]);
    }

    private function task(User $owner, Organization $org, string $title, array $attributes = []): VideoTask
    {
        return VideoTask::factory()->create(array_merge([
            'organization_id' => $org->id,
            'created_by' => $owner->id,
            'channel_id' => $this->channel($org)->id,
            'title' => $title,
            'task_date' => '2026-11-10',
            'time_range' => '09:00-11:00',
        ], $attributes));
    }

    private function groupKeys(array $response): array
    {
        return array_column($response, 'key');
    }

    public function test_search_requires_authentication(): void
    {
        $this->getJson('/search?q=guion')->assertUnauthorized();
    }

    public function test_query_is_validated(): void
    {
        // El handler de bootstrap/app.php aplana los errores de validación JSON
        // a {error}, así que se verifica el status (misma convención del resto
        // de la suite).
        $this->actingAs($this->admin)->getJson('/search')->assertStatus(422);
        $this->actingAs($this->admin)->getJson('/search?q=a')->assertStatus(422);
        $this->actingAs($this->admin)->getJson('/search?q='.str_repeat('a', 101))->assertStatus(422);
    }

    public function test_finds_visible_video_tasks_with_status_label(): void
    {
        $task = $this->task($this->admin, $this->org, 'Guion de lanzamiento');

        $response = $this->actingAs($this->admin)->getJson('/search?q=lanzamiento')->assertOk();

        $response->assertJsonPath('query', 'lanzamiento')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('groups.0.key', 'tasks')
            ->assertJsonPath('groups.0.label', 'Tareas')
            ->assertJsonPath('groups.0.items.0.id', $task->id)
            ->assertJsonPath('groups.0.items.0.type', 'task')
            ->assertJsonPath('groups.0.items.0.url', '/tasks/'.$task->id)
            ->assertJsonPath('groups.0.items.0.status_label', 'Pendiente');
    }

    public function test_pending_tasks_are_excluded(): void
    {
        $this->task($this->admin, $this->org, 'Lanzamiento en espera', ['is_pending' => true]);

        $this->actingAs($this->admin)
            ->getJson('/search?q=lanzamiento')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('groups', []);
    }

    public function test_employee_only_sees_own_and_accepted_shared_tasks(): void
    {
        $own = $this->task($this->employee, $this->org, 'Lanzamiento propio');
        $foreign = $this->task($this->admin, $this->org, 'Lanzamiento ajeno');

        $this->actingAs($this->employee)
            ->getJson('/search?q=lanzamiento')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('groups.0.items.0.id', $own->id);

        TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $foreign->id,
            'organization_id' => $this->org->id,
            'shared_with_user_id' => $this->employee->id,
            'shared_by_user_id' => $this->admin->id,
            'accepted_at' => now(),
            'role' => 'reader',
        ]);

        $this->actingAs($this->employee)
            ->getJson('/search?q=lanzamiento')
            ->assertOk()
            ->assertJsonPath('total', 2);
    }

    public function test_pending_share_does_not_expose_the_task(): void
    {
        $foreign = $this->task($this->admin, $this->org, 'Lanzamiento ajeno');

        TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $foreign->id,
            'organization_id' => $this->org->id,
            'shared_with_user_id' => $this->employee->id,
            'shared_by_user_id' => $this->admin->id,
            'accepted_at' => null,
            'role' => 'reader',
        ]);

        $this->actingAs($this->employee)
            ->getJson('/search?q=lanzamiento')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_never_returns_tasks_from_another_organization(): void
    {
        $otherUser = User::factory()->create(['organization_id' => $this->otherOrg->id]);
        $this->task($otherUser, $this->otherOrg, 'Lanzamiento secreto');

        $this->actingAs($this->admin)
            ->getJson('/search?q=lanzamiento')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('groups', []);
    }

    public function test_includes_extra_tasks_and_links_to_the_calendar_day(): void
    {
        $this->actingAs($this->admin);

        ExtraTask::create([
            'title' => 'Grabar lanzamiento',
            'task_date' => '2026-11-12',
            'time_range' => '15:00-17:00',
            'status' => 'pending',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->getJson('/search?q=lanzamiento')->assertOk();

        $response->assertJsonPath('groups.0.key', 'extras')
            ->assertJsonPath('groups.0.items.0.type', 'extra')
            ->assertJsonPath('groups.0.items.0.url', '/planning?date=2026-11-12')
            ->assertJsonPath('groups.0.items.0.status_label', 'Pendiente');
    }

    public function test_ideas_only_show_for_users_with_the_permission(): void
    {
        $this->actingAs($this->admin);

        Idea::create([
            'channel_id' => $this->channel($this->org)->id,
            'content' => 'Lanzamiento en TikTok con invitados',
            'created_by' => $this->admin->id,
            'priority' => 1,
        ]);

        $withoutPermission = $this->actingAs($this->employee)->getJson('/search?q=lanzamiento')->assertOk();
        $this->assertNotContains('ideas', $this->groupKeys($withoutPermission->json('groups')));

        $withPermission = $this->actingAs($this->admin)->getJson('/search?q=lanzamiento')->assertOk();
        $this->assertContains('ideas', $this->groupKeys($withPermission->json('groups')));
    }

    public function test_ideas_url_keeps_the_search_term(): void
    {
        $this->actingAs($this->admin);

        $channel = $this->channel($this->org);
        Idea::create([
            'channel_id' => $channel->id,
            'content' => 'Lanzamiento especial',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->getJson('/search?q=lanzamiento')->assertOk();

        $this->assertSame('/ideas?q=lanzamiento&channel_id='.$channel->id, $response->json('groups.0.items.0.url'));
    }

    public function test_users_only_show_for_users_with_the_permission(): void
    {
        $withoutPermission = $this->actingAs($this->employee)->getJson('/search?q=ema')->assertOk();
        $this->assertNotContains('users', $this->groupKeys($withoutPermission->json('groups')));

        $withPermission = $this->actingAs($this->admin)->getJson('/search?q=ema')->assertOk();
        $this->assertContains('users', $this->groupKeys($withPermission->json('groups')));
        $withPermission->assertJsonPath('groups.0.items.0.type', 'user')
            ->assertJsonPath('groups.0.items.0.title', 'Ema Empleada')
            ->assertJsonPath('groups.0.items.0.subtitle', 'ema@example.com');
    }

    public function test_users_are_scoped_to_the_active_organization_and_hide_super_admins(): void
    {
        User::factory()->create([
            'organization_id' => $this->otherOrg->id,
            'name' => 'Ema Ajena',
            'email' => 'ema.ajena@example.com',
        ]);

        $superAdmin = User::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ema Super',
            'email' => 'ema.super@example.com',
        ]);
        $superAdmin->assignRole('Super Admin');

        $response = $this->actingAs($this->admin)->getJson('/search?q=ema')->assertOk();

        $titles = array_column($response->json('groups.0.items'), 'title');

        $this->assertSame(['Ema Empleada'], $titles);
    }

    public function test_channels_only_show_for_users_with_company_permission(): void
    {
        $this->channel($this->org, 'Canal de lanzamientos');

        $withoutPermission = $this->actingAs($this->employee)->getJson('/search?q=lanzamientos')->assertOk();
        $this->assertNotContains('channels', $this->groupKeys($withoutPermission->json('groups')));

        $withPermission = $this->actingAs($this->admin)->getJson('/search?q=lanzamientos')->assertOk();
        $this->assertContains('channels', $this->groupKeys($withPermission->json('groups')));
        $withPermission->assertJsonPath('groups.0.items.0.type', 'channel')
            ->assertJsonPath('groups.0.items.0.title', 'Canal de lanzamientos')
            ->assertJsonPath('groups.0.items.0.url', '/planning?channel_id='.$withPermission->json('groups.0.items.0.id'));
    }

    public function test_channel_links_fall_back_to_company_without_planning_permission(): void
    {
        $viewer = User::factory()->create(['organization_id' => $this->org->id]);
        $viewer->assignRole('Employee');
        $viewer->givePermissionTo('view empresa');

        $this->channel($this->org, 'Canal de lanzamientos');

        $this->actingAs($viewer)
            ->getJson('/search?q=lanzamientos')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('groups.0.items.0.url', '/company');
    }

    public function test_results_are_limited_per_group(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->task($this->admin, $this->org, "Lanzamiento {$i}");
        }

        $response = $this->actingAs($this->admin)->getJson('/search?q=lanzamiento')->assertOk();

        $this->assertCount(5, $response->json('groups.0.items'));
    }

    public function test_returns_empty_groups_array_when_nothing_matches(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/search?q=zzzzzz')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('groups', []);
    }
}
