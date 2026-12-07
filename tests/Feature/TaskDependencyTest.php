<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\TaskDependency;
use App\Models\User;
use App\Models\VideoTask;
use App\Services\TaskDependencyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Dependencias / bloqueos entre tareas de video.
 *
 * Cubre: alta y edición de dependencias, rechazo de auto-dependencias, de ids
 * de otra empresa y de ciclos (directos y transitivos), bloqueo de publicación
 * mientras las dependencias no estén resueltas y protección de borrado cuando
 * la tarea bloquea a otras.
 */
class TaskDependencyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $owner;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->channel = Channel::factory()->create(['organization_id' => $this->org->id]);

        $this->owner = User::factory()->create(['organization_id' => $this->org->id]);
        $this->owner->assignRole('Employee');
        $this->owner->givePermissionTo([
            'view planning',
            'create planning',
            'edit planning',
            'delete planning',
        ]);
    }

    private function makeTask(array $attributes = []): VideoTask
    {
        return VideoTask::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'created_by' => $this->owner->id,
            'channel_id' => $this->channel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'title' => 'Tarea',
            'status' => 'pending',
            'is_pending' => false,
        ], $attributes));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'task_date' => '2026-11-05',
            'time_range' => '09:00-11:00',
            'title' => 'Tarea editada',
            'status' => 'pending',
            'channel_id' => $this->channel->id,
            'locale' => 'es',
        ], $overrides);
    }

    public function test_creating_a_task_persists_its_dependencies(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante']);

        $this->actingAs($this->owner)
            ->post('/tasks', $this->payload([
                'title' => 'Dependiente',
                'time_range' => '11:00-13:00',
                'depends_on_ids' => [$blocker->id],
            ]))
            ->assertRedirect();

        $task = VideoTask::where('title', 'Dependiente')->firstOrFail();

        $this->assertDatabaseHas('task_dependencies', [
            'task_id' => $task->id,
            'depends_on_task_id' => $blocker->id,
            'created_by' => $this->owner->id,
        ]);
    }

    public function test_a_task_cannot_depend_on_itself(): void
    {
        $task = $this->makeTask();

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload([
                'depends_on_ids' => [$task->id],
            ]))
            ->assertSessionHasErrors('depends_on_ids');

        $this->assertDatabaseCount('task_dependencies', 0);
    }

    public function test_cannot_depend_on_a_task_from_another_organization(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignChannel = Channel::factory()->create(['organization_id' => $foreignOrg->id]);
        $foreignTask = VideoTask::factory()->create([
            'organization_id' => $foreignOrg->id,
            'channel_id' => $foreignChannel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        $task = $this->makeTask();

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload([
                'depends_on_ids' => [$foreignTask->id],
            ]))
            ->assertSessionHasErrors('depends_on_ids.0');

        $this->assertDatabaseCount('task_dependencies', 0);
    }

    public function test_a_direct_cycle_is_rejected(): void
    {
        $a = $this->makeTask(['title' => 'A']);
        $b = $this->makeTask([
            'title' => 'B',
            'task_date' => Carbon::parse('2026-11-06'),
            'time_range' => '09:00-11:00',
        ]);

        // A depende de B.
        $this->actingAs($this->owner)
            ->put("/tasks/{$a->id}", $this->payload([
                'title' => 'A',
                'depends_on_ids' => [$b->id],
            ]))
            ->assertSessionHasNoErrors();

        // B no puede depender de A: cerraría el ciclo.
        $this->actingAs($this->owner)
            ->put("/tasks/{$b->id}", $this->payload([
                'title' => 'B',
                'task_date' => '2026-11-06',
                'depends_on_ids' => [$a->id],
            ]))
            ->assertSessionHasErrors('depends_on_ids');

        $this->assertDatabaseCount('task_dependencies', 1);
        $this->assertDatabaseMissing('task_dependencies', [
            'task_id' => $b->id,
            'depends_on_task_id' => $a->id,
        ]);
    }

    public function test_a_transitive_cycle_is_rejected(): void
    {
        $a = $this->makeTask(['title' => 'A']);
        $b = $this->makeTask([
            'title' => 'B',
            'task_date' => Carbon::parse('2026-11-06'),
        ]);
        $c = $this->makeTask([
            'title' => 'C',
            'task_date' => Carbon::parse('2026-11-09'),
        ]);

        // A -> B -> C
        TaskDependency::create(['task_id' => $a->id, 'depends_on_task_id' => $b->id, 'created_by' => $this->owner->id]);
        TaskDependency::create(['task_id' => $b->id, 'depends_on_task_id' => $c->id, 'created_by' => $this->owner->id]);

        // C -> A cerraría el ciclo A -> B -> C -> A.
        $this->actingAs($this->owner)
            ->put("/tasks/{$c->id}", $this->payload([
                'title' => 'C',
                'task_date' => '2026-11-09',
                'depends_on_ids' => [$a->id],
            ]))
            ->assertSessionHasErrors('depends_on_ids');

        $this->assertDatabaseCount('task_dependencies', 2);
    }

    public function test_a_blocked_task_cannot_be_published(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante', 'status' => 'editing']);
        $task = $this->makeTask([
            'title' => 'Dependiente',
            'task_date' => Carbon::parse('2026-11-06'),
        ]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->patchJson("/tasks/{$task->id}/status", ['status' => 'published'])
            ->assertStatus(422);

        $this->assertSame('pending', $task->refresh()->status);
    }

    public function test_a_task_can_be_published_once_its_blockers_are_resolved(): void
    {
        $published = $this->makeTask(['title' => 'Publicada', 'status' => 'published']);
        $cancelled = $this->makeTask([
            'title' => 'Cancelada',
            'status' => 'cancelled',
            'task_date' => Carbon::parse('2026-11-06'),
        ]);
        $task = $this->makeTask([
            'title' => 'Dependiente',
            'task_date' => Carbon::parse('2026-11-09'),
        ]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $published->id, 'created_by' => $this->owner->id]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $cancelled->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->patchJson("/tasks/{$task->id}/status", [
                'status' => 'published',
                'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'published');

        $this->assertSame('published', $task->refresh()->status);
    }

    public function test_editing_a_task_into_published_is_rejected_while_blocked(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante', 'status' => 'pending']);
        $task = $this->makeTask([
            'title' => 'Dependiente',
            'task_date' => Carbon::parse('2026-11-06'),
            'time_range' => '11:00-13:00',
        ]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload([
                'title' => 'Dependiente',
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
                'status' => 'published',
                'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
            ]))
            ->assertSessionHasErrors('status');

        $this->assertSame('pending', $task->refresh()->status);
    }

    public function test_a_task_with_dependents_cannot_be_deleted(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante']);
        $task = $this->makeTask([
            'title' => 'Dependiente',
            'task_date' => Carbon::parse('2026-11-06'),
        ]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->deleteJson("/tasks/{$blocker->id}")
            ->assertStatus(422);

        $this->assertNotSoftDeleted('video_tasks', ['id' => $blocker->id]);
    }

    public function test_a_task_that_only_depends_on_others_can_be_deleted(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante']);
        $task = $this->makeTask([
            'title' => 'Dependiente',
            'task_date' => Carbon::parse('2026-11-06'),
        ]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->deleteJson("/tasks/{$task->id}")
            ->assertOk();

        $this->assertSoftDeleted('video_tasks', ['id' => $task->id]);
    }

    public function test_show_page_exposes_dependencies_and_blocked_state(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante', 'status' => 'editing']);
        $task = $this->makeTask(['title' => 'Dependiente']);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->get("/tasks/{$task->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VideoTasks/Show')
                ->where('is_blocked', true)
                ->has('dependencies', 1)
                ->where('dependencies.0.id', $blocker->id)
                ->where('dependencies.0.status', 'editing'));

        $this->actingAs($this->owner)
            ->get("/tasks/{$blocker->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('is_blocked', false)
                ->has('dependencies', 0)
                ->has('dependents', 1)
                ->where('dependents.0.id', $task->id));
    }

    public function test_edit_page_prefills_the_selected_dependencies(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante']);
        $task = $this->makeTask(['title' => 'Dependiente', 'task_date' => Carbon::parse('2026-11-06')]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->get("/tasks/{$task->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VideoTasks/Edit')
                ->where('task.depends_on_ids', fn ($ids) => collect($ids)->map(fn ($id) => (int) $id)->all() === [$blocker->id])
                // La tarea editada no debe ofrecerse a sí misma como dependencia.
                ->where('available_tasks', fn ($tasks) => collect($tasks)->pluck('id')->doesntContain($task->id)));
    }

    public function test_removing_all_dependencies_detaches_them(): void
    {
        $blocker = $this->makeTask(['title' => 'Bloqueante']);
        $task = $this->makeTask([
            'title' => 'Dependiente',
            'task_date' => Carbon::parse('2026-11-06'),
            'time_range' => '11:00-13:00',
        ]);
        TaskDependency::create(['task_id' => $task->id, 'depends_on_task_id' => $blocker->id, 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload([
                'title' => 'Dependiente',
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
                'depends_on_ids' => [],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('task_dependencies', 0);
    }

    public function test_dependency_service_rejects_ids_from_another_organization_even_when_bypassing_the_request(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignChannel = Channel::factory()->create(['organization_id' => $foreignOrg->id]);
        $foreignTask = VideoTask::factory()->create([
            'organization_id' => $foreignOrg->id,
            'channel_id' => $foreignChannel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        $task = $this->makeTask();
        $this->actingAs($this->owner);

        $this->expectException(ValidationException::class);

        app(TaskDependencyService::class)->sync($task, [$foreignTask->id]);
    }

    public function test_an_employee_cannot_depend_on_an_unshared_task_of_another_user(): void
    {
        $colleague = User::factory()->create(['organization_id' => $this->org->id]);
        $colleague->assignRole('Employee');
        $colleague->givePermissionTo([
            'view planning',
            'create planning',
            'edit planning',
        ]);

        // Tarea de otro empleado, sin compartir con `$this->owner`.
        $private = $this->makeTask([
            'title' => 'Privada de otro',
            'created_by' => $colleague->id,
        ]);

        $task = $this->makeTask([
            'title' => 'Dependiente',
            'task_date' => Carbon::parse('2026-11-06'),
        ]);

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload([
                'title' => 'Dependiente',
                'task_date' => '2026-11-06',
                'depends_on_ids' => [$private->id],
            ]))
            ->assertSessionHasErrors('depends_on_ids');

        $this->assertDatabaseCount('task_dependencies', 0);

        // Y no aparece como opción en el formulario.
        $this->actingAs($this->owner)
            ->get("/tasks/{$task->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('available_tasks', fn ($tasks) => collect($tasks)->pluck('id')->doesntContain($private->id)));
    }

    public function test_an_admin_can_depend_on_any_task_of_the_organization(): void
    {
        $admin = User::factory()->create(['organization_id' => $this->org->id]);
        $admin->assignRole('Admin');

        $colleagueTask = $this->makeTask([
            'title' => 'De otro empleado',
            'created_by' => User::factory()->create(['organization_id' => $this->org->id])->id,
        ]);

        $task = $this->makeTask([
            'title' => 'Dependiente',
            'created_by' => $admin->id,
            'task_date' => Carbon::parse('2026-11-06'),
        ]);

        $this->actingAs($admin)
            ->put("/tasks/{$task->id}", $this->payload([
                'title' => 'Dependiente',
                'task_date' => '2026-11-06',
                'depends_on_ids' => [$colleagueTask->id],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('task_dependencies', [
            'task_id' => $task->id,
            'depends_on_task_id' => $colleagueTask->id,
        ]);
    }
}
