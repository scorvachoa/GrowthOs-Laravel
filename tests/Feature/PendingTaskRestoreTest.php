<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\User;
use App\Models\VideoTask;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Restaurar tareas desde la bandeja de pendientes y desde la ficha de la
 * tarea (`/tasks/{id}`), que debe exponer `is_pending` para pintar el botón.
 */
class PendingTaskRestoreTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->channel = Channel::factory()->create(['organization_id' => $this->org->id]);

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');
    }

    private function nextWorkingDay(int $addDays = 0): Carbon
    {
        $date = Carbon::today()->addDays($addDays);
        while ($date->isWeekend()) {
            $date->addDay();
        }

        return $date;
    }

    private function pendingTask(array $attributes = []): VideoTask
    {
        return VideoTask::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'channel_id' => $this->channel->id,
            'task_date' => $this->nextWorkingDay(),
            'time_range' => '09:00-11:00',
            'is_pending' => true,
        ], $attributes));
    }

    public function test_show_page_exposes_the_pending_flag(): void
    {
        $task = $this->pendingTask();

        $this->actingAs($this->admin)
            ->get("/tasks/{$task->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VideoTasks/Show')
                ->where('task.is_pending', true)
                ->where('task.id', $task->id));
    }

    public function test_non_pending_task_exposes_a_false_flag(): void
    {
        $task = $this->pendingTask(['is_pending' => false]);

        $this->actingAs($this->admin)
            ->get("/tasks/{$task->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VideoTasks/Show')
                ->where('task.is_pending', false));
    }

    public function test_restore_assigns_a_new_date_and_clears_the_pending_flag(): void
    {
        $task = $this->pendingTask();
        $target = $this->nextWorkingDay(1);

        $this->actingAs($this->admin)
            ->patchJson("/tasks/{$task->id}/restore", [
                'task_date' => $target->format('Y-m-d'),
                'time_range' => '14:00-16:00',
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'task_id' => $task->id]);

        $task->refresh();

        $this->assertFalse($task->is_pending);
        $this->assertSame($target->format('Y-m-d'), $task->task_date->format('Y-m-d'));
        $this->assertSame('14:00-16:00', $task->time_range);
    }

    public function test_restore_rejects_an_occupied_slot(): void
    {
        $date = $this->nextWorkingDay();
        $task = $this->pendingTask(['task_date' => $date]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'channel_id' => $this->channel->id,
            'task_date' => $date,
            'time_range' => '14:00-16:00',
            'is_pending' => false,
        ]);

        $this->actingAs($this->admin)
            ->patchJson("/tasks/{$task->id}/restore", [
                'task_date' => $date->format('Y-m-d'),
                'time_range' => '14:00-16:00',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Bloque ocupado en la fecha seleccionada.');

        $this->assertTrue($task->refresh()->is_pending);
    }

    public function test_restore_requires_the_edit_planning_permission(): void
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');
        $employee->givePermissionTo('view planning');

        $task = $this->pendingTask(['created_by' => $employee->id]);

        $this->actingAs($employee)
            ->patchJson("/tasks/{$task->id}/restore", [
                'task_date' => $this->nextWorkingDay()->format('Y-m-d'),
                'time_range' => '14:00-16:00',
            ])
            ->assertForbidden();

        $this->assertTrue($task->refresh()->is_pending);
    }
}
