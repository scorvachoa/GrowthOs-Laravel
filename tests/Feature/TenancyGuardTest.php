<?php

namespace Tests\Feature;

use App\Models\Idea;
use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\VideoTask;
use App\Notifications\TaskSharedNotification;
use App\Services\TaskShareService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenancyGuardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    private User $adminB;

    private VideoTask $taskA;

    private Idea $ideaA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->orgA = Organization::factory()->create();
        $this->orgB = Organization::factory()->create();

        $this->adminA = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->adminA->assignRole('Admin');
        $this->adminB = User::factory()->create(['organization_id' => $this->orgB->id]);
        $this->adminB->assignRole('Admin');

        $this->taskA = VideoTask::factory()->create([
            'organization_id' => $this->orgA->id,
            'created_by' => $this->adminA->id,
        ]);
        $this->ideaA = Idea::factory()->create([
            'organization_id' => $this->orgA->id,
        ]);
    }

    public function test_user_without_organization_sees_no_scoped_data(): void
    {
        $orphan = User::factory()->create(['organization_id' => null]);

        $this->actingAs($orphan);

        $this->assertSame(0, VideoTask::count());
        $this->assertNull(VideoTask::find($this->taskA->id));
        $this->assertSame(0, Idea::count());
        $this->assertNull(Idea::find($this->ideaA->id));
    }

    public function test_super_admin_without_organization_keeps_global_read_access(): void
    {
        $superAdmin = User::factory()->create(['organization_id' => null]);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($superAdmin);

        $this->assertNotNull(VideoTask::find($this->taskA->id));
        $this->assertNotNull(Idea::find($this->ideaA->id));
    }

    public function test_user_only_sees_own_organization_data(): void
    {
        $this->actingAs($this->adminB);

        $this->assertSame(0, VideoTask::count());
        $this->assertNull(VideoTask::find($this->taskA->id));
        $this->assertNull(Idea::find($this->ideaA->id));
    }

    public function test_org_admin_cannot_create_a_company(): void
    {
        $this->assertTrue($this->adminA->can('create empresa'));

        $this->actingAs($this->adminA)
            ->get('/company/create')
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->post('/company', ['name' => 'Empresa Bloqueada'])
            ->assertForbidden();

        $this->assertDatabaseMissing('organizations', ['name' => 'Empresa Bloqueada']);
    }

    public function test_super_admin_can_create_a_company_with_default_roles(): void
    {
        $superAdmin = User::factory()->create(['organization_id' => null]);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($superAdmin)
            ->post('/company', ['name' => 'Empresa Nueva'])
            ->assertRedirect(route('company.index'));

        $organization = Organization::where('name', 'Empresa Nueva')->firstOrFail();

        $this->assertEqualsCanonicalizing(
            ['Admin', 'Employee'],
            Role::where('organization_id', $organization->id)->pluck('name')->all()
        );
    }

    public function test_task_share_rejects_user_from_another_organization(): void
    {
        $this->actingAs($this->adminA)
            ->post('/task-shares', [
                'shareable_type' => 'video_tasks',
                'shareable_id' => $this->taskA->id,
                'user_ids' => [$this->adminB->id],
                'roles' => ['reader'],
            ])
            ->assertSessionHasErrors('user_ids.0');

        $this->assertDatabaseMissing('task_sharings', [
            'shareable_id' => $this->taskA->id,
            'shared_with_user_id' => $this->adminB->id,
        ]);
    }

    public function test_roles_index_exposes_only_own_company_to_non_super_admin(): void
    {
        $this->adminA->givePermissionTo('view roles');

        $this->actingAs($this->adminA)
            ->get('/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Roles/Index')
                ->has('companies', 1)
                ->where('companies.0.id', $this->orgA->id));
    }

    public function test_users_index_hides_super_admins_from_admins(): void
    {
        $superAdmin = User::factory()->create(['organization_id' => null]);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($this->adminA)
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->has('super_admins', 0));

        $this->actingAs($superAdmin)
            ->withSession(['active_company_id' => $this->orgA->id])
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->has('super_admins', 1));
    }

    public function test_users_index_only_lists_users_from_own_organization(): void
    {
        $this->actingAs($this->adminA)
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->has('users.data', 1)
                ->where('users.data.0.email', $this->adminA->email));
    }

    public function test_task_routes_reject_user_from_another_organization(): void
    {
        $originalStatus = $this->taskA->status;

        $this->actingAs($this->adminB)
            ->get('/tasks/'.$this->taskA->id)
            ->assertNotFound();

        $this->actingAs($this->adminB)
            ->patch('/tasks/'.$this->taskA->id.'/status', ['status' => 'published'])
            ->assertNotFound();

        $this->actingAs($this->adminB)
            ->get('/tasks/'.$this->taskA->id.'/edit')
            ->assertNotFound();

        $this->actingAs($this->adminB)
            ->delete('/tasks/'.$this->taskA->id)
            ->assertNotFound();

        $this->assertDatabaseHas('video_tasks', [
            'id' => $this->taskA->id,
            'status' => $originalStatus,
        ]);
    }

    public function test_idea_mutation_routes_reject_user_from_another_organization(): void
    {
        $originalContent = $this->ideaA->content;

        $this->actingAs($this->adminB)
            ->patch('/ideas/'.$this->ideaA->id, ['content' => 'Contenido ajeno'])
            ->assertNotFound();

        $this->actingAs($this->adminB)
            ->patch('/ideas/'.$this->ideaA->id.'/used', ['used' => true])
            ->assertNotFound();

        $this->actingAs($this->adminB)
            ->delete('/ideas/'.$this->ideaA->id)
            ->assertNotFound();

        $this->assertDatabaseHas('ideas', [
            'id' => $this->ideaA->id,
            'content' => $originalContent,
        ]);
    }

    public function test_user_edit_rejected_for_user_from_another_organization(): void
    {
        $this->actingAs($this->adminA)
            ->get('/users/'.$this->adminB->id.'/edit')
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $this->adminB->id,
            'organization_id' => $this->orgB->id,
        ]);
    }

    public function test_org_admin_cannot_update_another_organization(): void
    {
        $originalName = $this->orgB->name;

        $this->actingAs($this->adminA)
            ->put('/company/'.$this->orgB->id, ['name' => 'Empresa Secuestrada'])
            ->assertForbidden();

        $this->assertDatabaseHas('organizations', [
            'id' => $this->orgB->id,
            'name' => $originalName,
        ]);
        $this->assertDatabaseMissing('organizations', ['name' => 'Empresa Secuestrada']);
    }

    public function test_org_admin_can_still_update_own_organization(): void
    {
        $this->actingAs($this->adminA)
            ->put('/company/'.$this->orgA->id, ['name' => 'Org A Renombrada'])
            ->assertRedirect(route('company.index'));

        $this->assertDatabaseHas('organizations', [
            'id' => $this->orgA->id,
            'name' => 'Org A Renombrada',
        ]);
    }

    public function test_video_task_form_rejects_share_with_user_from_another_organization(): void
    {
        $task = VideoTask::factory()->create([
            'organization_id' => $this->orgA->id,
            'created_by' => $this->adminA->id,
            'task_date' => Carbon::parse('next monday'),
            'time_range' => '16:00-18:00',
            'is_pending' => false,
        ]);

        $this->actingAs($this->adminA)
            ->put('/tasks/'.$task->id, [
                'task_date' => $task->task_date->format('Y-m-d'),
                'time_range' => $task->time_range,
                'title' => 'Tarea con share ajeno',
                'status' => 'pending',
                'shared_user_ids' => [$this->adminB->id],
                'shared_roles' => ['editor'],
            ])
            ->assertSessionHasErrors('shared_user_ids.0');

        $this->assertDatabaseMissing('task_sharings', [
            'shareable_id' => $task->id,
            'shared_with_user_id' => $this->adminB->id,
        ]);
    }

    public function test_extra_task_form_rejects_share_with_user_from_another_organization(): void
    {
        $this->actingAs($this->adminA)
            ->post('/tasks/extra', [
                'task_date' => Carbon::parse('next monday')->format('Y-m-d'),
                'time_range' => '09:00-10:00',
                'title' => 'Extra con share ajeno',
                'status' => 'pending',
                'location' => 'oficina',
                'shared_user_ids' => [$this->adminB->id],
                'shared_roles' => ['editor'],
            ])
            ->assertSessionHasErrors('shared_user_ids.0');

        $this->assertDatabaseCount('extra_tasks', 0);
        $this->assertDatabaseCount('task_sharings', 0);
    }

    public function test_task_share_service_ignores_users_from_another_organization(): void
    {
        $this->actingAs($this->adminA);

        app(TaskShareService::class)->sync($this->taskA, [$this->adminB->id], ['editor']);

        $this->assertDatabaseMissing('task_sharings', [
            'shareable_id' => $this->taskA->id,
            'shared_with_user_id' => $this->adminB->id,
        ]);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_task_share_service_still_shares_with_own_organization(): void
    {
        $colleague = User::factory()->create(['organization_id' => $this->orgA->id]);
        $colleague->assignRole('Employee');

        $this->actingAs($this->adminA);

        app(TaskShareService::class)->sync($this->taskA, [$colleague->id], ['reader']);

        $this->assertDatabaseHas('task_sharings', [
            'shareable_id' => $this->taskA->id,
            'shared_with_user_id' => $colleague->id,
            'role' => 'reader',
        ]);
    }

    public function test_notification_history_ignores_shares_from_other_organizations(): void
    {
        // Share aceptado en la empresa B, pero referenciado por una notificación
        // de un usuario de la empresa A (escenario que el filtro por rol metía
        // en la lista por no acotar TaskShare a la empresa activa).
        $foreignTask = VideoTask::factory()->create([
            'organization_id' => $this->orgB->id,
            'created_by' => $this->adminB->id,
        ]);

        $foreignShare = TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $foreignTask->id,
            'organization_id' => $this->orgB->id,
            'shared_with_user_id' => $this->adminA->id,
            'shared_by_user_id' => $this->adminB->id,
            'accepted_at' => now(),
            'role' => 'editor',
        ]);

        // Control: un share propio de la empresa A que sí debe aparecer.
        $ownShare = TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $this->taskA->id,
            'organization_id' => $this->orgA->id,
            'shared_with_user_id' => $this->adminA->id,
            'shared_by_user_id' => $this->adminA->id,
            'accepted_at' => now(),
            'role' => 'reader',
        ]);

        $this->makeNotification($this->adminA, $foreignShare->id, 'Compartida desde otra empresa');
        $this->makeNotification($this->adminA, $ownShare->id, 'Compartida en mi empresa');

        $this->actingAs($this->adminA)
            ->get('/notifications?status=accepted')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->has('notifications.data', 1)
                ->where('notifications.data.0.data.task_share_id', $ownShare->id));
    }

    private function makeNotification(User $user, int $shareId, string $message): void
    {
        DatabaseNotification::create([
            'id' => (string) Str::uuid(),
            'type' => TaskSharedNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => [
                'task_share_id' => $shareId,
                'message' => $message,
                'task_title' => 'Tarea de prueba',
                'task_type' => 'video_task',
                'task_id' => 1,
                'task_date' => '2026-11-03',
                'shared_by_user_id' => $this->adminB->id,
                'shared_by_user_name' => $this->adminB->name,
                'action_url' => '/planning',
            ],
            'read_at' => null,
        ]);
    }
}
