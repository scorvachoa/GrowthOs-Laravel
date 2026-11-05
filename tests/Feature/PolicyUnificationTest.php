<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ExtraTask;
use App\Models\Idea;
use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\Vacation;
use App\Models\VideoTask;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P2 — las policies registradas son la fuente única de autorización:
 * shares reader/editor, propiedad de la tarea/idea y la regla de que nadie
 * aprueba su propia ausencia.
 */
class PolicyUnificationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $owner;

    private User $colleague;

    private Channel $channel;

    private VideoTask $task;

    private ExtraTask $extraTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->channel = Channel::factory()->create(['organization_id' => $this->org->id]);

        $permissions = ['view planning', 'create planning', 'edit planning', 'delete planning'];

        $this->owner = User::factory()->create(['organization_id' => $this->org->id]);
        $this->owner->assignRole('Employee');
        $this->owner->givePermissionTo($permissions);

        $this->colleague = User::factory()->create(['organization_id' => $this->org->id]);
        $this->colleague->assignRole('Employee');
        $this->colleague->givePermissionTo($permissions);

        $this->task = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->owner->id,
            'channel_id' => $this->channel->id,
            'task_date' => Carbon::parse('2026-11-02'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        // ExtraTask no usa HasFactory: se crea directo y se le asigna la org
        // (organization_id no es fillable; lo estampa el trait sólo con Auth).
        $this->extraTask = new ExtraTask([
            'created_by' => $this->owner->id,
            'task_date' => Carbon::parse('2026-11-02'),
            'time_range' => '11:00-13:00',
            'title' => 'Tarea extra base',
            'status' => 'pending',
            'location' => 'oficina',
        ]);
        $this->extraTask->organization_id = $this->org->id;
        $this->extraTask->save();
    }

    private function share(string $role, string $type = 'video'): void
    {
        $task = $type === 'video' ? $this->task : $this->extraTask;

        TaskShare::create([
            'shareable_type' => $task::class,
            'shareable_id' => $task->id,
            'organization_id' => $this->org->id,
            'shared_with_user_id' => $this->colleague->id,
            'shared_by_user_id' => $this->owner->id,
            'accepted_at' => now(),
            'role' => $role,
        ]);
    }

    public function test_reader_share_can_view_the_task_but_cannot_update_it(): void
    {
        $this->share('reader');

        $this->actingAs($this->colleague)
            ->get("/tasks/{$this->task->id}")
            ->assertOk();

        $this->actingAs($this->colleague)
            ->patchJson("/tasks/{$this->task->id}/status", ['status' => 'review'])
            ->assertForbidden();
    }

    public function test_editor_share_can_update_the_task_but_not_delete_it(): void
    {
        $this->share('editor');

        $this->actingAs($this->colleague)
            ->patchJson("/tasks/{$this->task->id}/status", ['status' => 'review'])
            ->assertOk();

        $this->actingAs($this->colleague)
            ->deleteJson("/tasks/{$this->task->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('video_tasks', ['id' => $this->task->id]);
    }

    public function test_extra_task_shares_follow_the_same_reader_editor_rules(): void
    {
        $this->share('reader', 'extra');

        $this->actingAs($this->colleague)
            ->patchJson("/tasks/extra/{$this->extraTask->id}", $this->extraPayload())
            ->assertForbidden();

        TaskShare::where('shareable_id', $this->extraTask->id)->update(['role' => 'editor']);

        $this->actingAs($this->colleague)
            ->patchJson("/tasks/extra/{$this->extraTask->id}", $this->extraPayload())
            ->assertOk();
    }

    private function extraPayload(): array
    {
        return [
            'task_date' => '2026-11-02',
            'time_range' => '11:00-13:00',
            'title' => 'Tarea extra editada',
            'status' => 'pending',
            'location' => 'oficina',
        ];
    }

    public function test_nobody_can_approve_his_own_vacation(): void
    {
        $admin = User::factory()->create(['organization_id' => $this->org->id]);
        $admin->assignRole('Admin');

        $vacation = Vacation::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $admin->id,
            'status' => 'pendiente',
        ]);

        $this->actingAs($admin)
            ->patch("/vacations/{$vacation->id}/approve")
            ->assertForbidden();

        $this->assertDatabaseHas('vacations', [
            'id' => $vacation->id,
            'status' => 'pendiente',
        ]);

        $otherAdmin = User::factory()->create(['organization_id' => $this->org->id]);
        $otherAdmin->assignRole('Admin');

        $this->actingAs($otherAdmin)
            ->patch("/vacations/{$vacation->id}/approve")
            ->assertRedirect();

        $this->assertDatabaseHas('vacations', [
            'id' => $vacation->id,
            'status' => 'aprobado',
            'approved_by' => $otherAdmin->id,
        ]);
    }

    public function test_employee_cannot_edit_or_delete_another_users_vacation(): void
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');
        $employee->givePermissionTo(['view vacations', 'create vacations', 'edit vacations', 'delete vacations']);

        $vacation = Vacation::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->colleague->id,
            'status' => 'pendiente',
        ]);

        $this->actingAs($employee)
            ->patch("/vacations/{$vacation->id}", [
                'type' => 'parcial',
                'start_date' => now()->addDay()->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($employee)
            ->delete("/vacations/{$vacation->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('vacations', ['id' => $vacation->id]);
    }

    public function test_employee_can_still_manage_his_own_vacation(): void
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');
        $employee->givePermissionTo(['view vacations', 'create vacations', 'edit vacations', 'delete vacations']);

        $vacation = Vacation::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $employee->id,
            'status' => 'pendiente',
        ]);

        $this->actingAs($employee)
            ->patch("/vacations/{$vacation->id}", [
                'type' => 'parcial',
                'start_date' => now()->addDay()->toDateString(),
            ])
            ->assertRedirect();

        $this->actingAs($employee)
            ->delete("/vacations/{$vacation->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('vacations', ['id' => $vacation->id]);
    }

    public function test_employee_cannot_edit_another_users_idea(): void
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');
        $employee->givePermissionTo(['view ideas', 'edit ideas', 'delete ideas']);

        $idea = Idea::factory()->create([
            'organization_id' => $this->org->id,
            'channel_id' => $this->channel->id,
            'created_by' => $this->colleague->id,
        ]);

        $this->actingAs($employee)
            ->patch("/ideas/{$idea->id}", ['content' => 'Editada por otro'])
            ->assertForbidden();

        $this->actingAs($employee)
            ->delete("/ideas/{$idea->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('ideas', ['id' => $idea->id, 'content' => $idea->content]);
    }
}
