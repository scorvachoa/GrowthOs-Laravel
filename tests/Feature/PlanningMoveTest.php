<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ExtraTask;
use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\VideoTask;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Movimiento de tareas desde el calendario semanal (drag & drop).
 *
 * Cubre `POST /tasks/{video_task}/move` y `PATCH /tasks/extra/{extra_task}/move`:
 * autorización por policy (dueño, share editor, share reader), validación de
 * día laborable/bloques, conflictos de hueco y aislamiento entre empresas.
 */
class PlanningMoveTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $owner;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->channel = Channel::factory()->create(['organization_id' => $this->org->id]);

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');

        $this->owner = $this->planningUser();
    }

    private function planningUser(): User
    {
        $user = User::factory()->create(['organization_id' => $this->org->id]);
        $user->assignRole('Employee');
        $user->givePermissionTo([
            'view planning',
            'create planning',
            'edit planning',
            'delete planning',
        ]);

        return $user;
    }

    private function videoTask(array $attributes = []): VideoTask
    {
        return VideoTask::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'created_by' => $this->owner->id,
            'channel_id' => $this->channel->id,
            // 2026-11-05 es jueves (día laborable con la config por defecto).
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ], $attributes));
    }

    private function extraTask(array $attributes = []): ExtraTask
    {
        // `ExtraTask` no expone `organization_id` en $fillable (lo estampa el
        // controlador con el tenant activo), así que aquí se usa forceFill.
        $task = new ExtraTask;
        $task->forceFill(array_merge([
            'organization_id' => $this->org->id,
            'created_by' => $this->owner->id,
            'task_date' => '2026-11-05',
            'time_range' => '09:00-11:00',
            'title' => 'Tarea extra',
            'status' => 'pending',
            'location' => 'oficina',
        ], $attributes))->save();

        return $task;
    }

    private function shareWith(User $taskOwner, VideoTask $task, User $recipient, string $role): TaskShare
    {
        return $task->shares()->create([
            'organization_id' => $task->organization_id,
            'shared_with_user_id' => $recipient->id,
            'shared_by_user_id' => $taskOwner->id,
            'role' => $role,
            'accepted_at' => now(),
        ]);
    }

    public function test_owner_moves_a_video_task_to_a_free_block(): void
    {
        $task = $this->videoTask();

        $this->actingAs($this->owner)
            ->postJson("/tasks/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $task->refresh();

        $this->assertSame('2026-11-06', $task->task_date->format('Y-m-d'));
        $this->assertSame('11:00-13:00', $task->time_range);
    }

    public function test_video_move_rejects_a_block_already_taken(): void
    {
        $task = $this->videoTask();

        $this->videoTask([
            'created_by' => $this->admin->id,
            'task_date' => Carbon::parse('2026-11-06'),
            'time_range' => '11:00-13:00',
        ]);

        $this->actingAs($this->owner)
            ->postJson("/tasks/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertStatus(422);

        $this->assertSame('2026-11-05', $task->refresh()->task_date->format('Y-m-d'));
        $this->assertSame('09:00-11:00', $task->time_range);
    }

    public function test_video_move_rejects_a_non_working_day(): void
    {
        $task = $this->videoTask();

        // 2026-11-07 es sábado.
        $this->actingAs($this->owner)
            ->postJson("/tasks/{$task->id}/move", [
                'task_date' => '2026-11-07',
                'time_range' => '09:00-11:00',
            ])
            ->assertStatus(422);

        $this->assertSame('2026-11-05', $task->refresh()->task_date->format('Y-m-d'));
    }

    public function test_video_move_rejects_a_block_outside_the_configured_blocks(): void
    {
        $task = $this->videoTask();

        $this->actingAs($this->owner)
            ->postJson("/tasks/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '10:00-12:00',
            ])
            ->assertStatus(422);

        $this->assertSame('09:00-11:00', $task->refresh()->time_range);
    }

    public function test_employee_cannot_move_a_task_he_does_not_own(): void
    {
        $task = $this->videoTask();
        $intruder = $this->planningUser();

        $this->actingAs($intruder)
            ->postJson("/tasks/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertForbidden();

        $this->assertSame('2026-11-05', $task->refresh()->task_date->format('Y-m-d'));
    }

    public function test_reader_share_cannot_move_the_task(): void
    {
        $task = $this->videoTask();
        $reader = $this->planningUser();
        $this->shareWith($this->owner, $task, $reader, 'reader');

        $this->actingAs($reader)
            ->postJson("/tasks/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertForbidden();
    }

    public function test_editor_share_can_move_the_task(): void
    {
        $task = $this->videoTask();
        $editor = $this->planningUser();
        $this->shareWith($this->owner, $task, $editor, 'editor');

        $this->actingAs($editor)
            ->postJson("/tasks/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertOk();

        $this->assertSame('2026-11-06', $task->refresh()->task_date->format('Y-m-d'));
    }

    public function test_video_task_from_another_organization_is_not_reachable(): void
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

        $this->actingAs($this->admin)
            ->postJson("/tasks/{$foreignTask->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertNotFound();
    }

    public function test_owner_moves_an_extra_task(): void
    {
        $task = $this->extraTask();

        $this->actingAs($this->owner)
            ->patchJson("/tasks/extra/{$task->id}/move", [
                'task_date' => '2026-11-07',
                'time_range' => '16:00-18:00',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $task->refresh();

        $this->assertSame('2026-11-07', $task->task_date->format('Y-m-d'));
        $this->assertSame('16:00-18:00', $task->time_range);
    }

    public function test_extra_move_rejects_an_invalid_time_range(): void
    {
        $task = $this->extraTask();

        $this->actingAs($this->owner)
            ->patchJson("/tasks/extra/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '18:00-16:00',
            ])
            ->assertStatus(422);

        $this->assertSame('2026-11-05', $task->refresh()->task_date->format('Y-m-d'));
        $this->assertSame('09:00-11:00', $task->time_range);
    }

    public function test_extra_move_rejects_a_block_taken_by_another_extra_task(): void
    {
        $task = $this->extraTask();
        $this->extraTask([
            'task_date' => '2026-11-06',
            'time_range' => '11:00-13:00',
            'title' => 'Ocupa el hueco',
        ]);

        $this->actingAs($this->owner)
            ->patchJson("/tasks/extra/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertStatus(422);

        $this->assertSame('2026-11-05', $task->refresh()->task_date->format('Y-m-d'));
    }

    public function test_employee_without_edit_permission_cannot_move_an_extra_task(): void
    {
        $task = $this->extraTask();
        $viewer = User::factory()->create(['organization_id' => $this->org->id]);
        $viewer->assignRole('Employee');
        $viewer->givePermissionTo('view planning');

        $this->actingAs($viewer)
            ->patchJson("/tasks/extra/{$task->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertForbidden();
    }

    public function test_extra_task_from_another_organization_is_not_reachable(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignTask = new ExtraTask;
        $foreignTask->forceFill([
            'organization_id' => $foreignOrg->id,
            'created_by' => $this->admin->id,
            'task_date' => '2026-11-05',
            'time_range' => '09:00-11:00',
            'title' => 'Extra ajena',
            'status' => 'pending',
            'location' => 'oficina',
        ])->save();

        $this->actingAs($this->admin)
            ->patchJson("/tasks/extra/{$foreignTask->id}/move", [
                'task_date' => '2026-11-06',
                'time_range' => '11:00-13:00',
            ])
            ->assertNotFound();
    }
}
