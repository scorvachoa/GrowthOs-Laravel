<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\VideoTask;
use App\Models\WorkSession;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresión del fix de Fase 1 en updateSession/destroySession: la autorización
 * se evalúa sobre la tarea de la URL y la sesión debe pertenecer a esa tarea.
 * Antes, un editor podía mover la sesión de una tarea ajena pasando su propio
 * task_id (IDOR intra-empresa).
 */
class WorkSessionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $otherOrg;

    private User $owner;

    private User $intruder;

    private User $reader;

    private VideoTask $taskA;

    private VideoTask $taskB;

    private WorkSession $sessionA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->otherOrg = Organization::factory()->create();

        $planning = ['view planning', 'create planning', 'edit planning', 'delete planning'];

        $this->owner = User::factory()->create(['organization_id' => $this->org->id]);
        $this->owner->assignRole('Employee');
        $this->owner->givePermissionTo($planning);

        $this->intruder = User::factory()->create(['organization_id' => $this->org->id]);
        $this->intruder->assignRole('Employee');
        $this->intruder->givePermissionTo($planning);

        $this->reader = User::factory()->create(['organization_id' => $this->org->id]);
        $this->reader->assignRole('Employee');
        $this->reader->givePermissionTo($planning);

        $this->taskA = $this->makeTask($this->owner);
        $this->taskB = $this->makeTask($this->intruder);

        $this->sessionA = WorkSession::factory()->create([
            'video_task_id' => $this->taskA->id,
            'organization_id' => $this->org->id,
            'date' => '2026-11-03',
            'time_range' => '09:00-11:00',
            'status' => 'in_progress',
        ]);
    }

    private function makeTask(User $owner): VideoTask
    {
        return VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $owner->id,
            'task_date' => Carbon::parse('2026-11-02'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);
    }

    public function test_session_of_another_task_cannot_be_updated_through_own_task(): void
    {
        $this->actingAs($this->intruder)
            ->patchJson("/tasks/{$this->taskB->id}/sessions/{$this->sessionA->id}", [
                'status' => 'completed',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('work_sessions', [
            'id' => $this->sessionA->id,
            'status' => 'in_progress',
        ]);
    }

    public function test_session_of_another_task_cannot_be_deleted_through_own_task(): void
    {
        $this->actingAs($this->intruder)
            ->deleteJson("/tasks/{$this->taskB->id}/sessions/{$this->sessionA->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('work_sessions', ['id' => $this->sessionA->id]);
    }

    public function test_owner_can_still_update_his_own_session(): void
    {
        $this->actingAs($this->owner)
            ->patchJson("/tasks/{$this->taskA->id}/sessions/{$this->sessionA->id}", [
                'status' => 'completed',
                'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('work_sessions', [
            'id' => $this->sessionA->id,
            'status' => 'completed',
        ]);
    }

    public function test_reader_share_cannot_update_a_session(): void
    {
        TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $this->taskA->id,
            'organization_id' => $this->org->id,
            'shared_with_user_id' => $this->reader->id,
            'shared_by_user_id' => $this->owner->id,
            'accepted_at' => now(),
            'role' => 'reader',
        ]);

        $this->actingAs($this->reader)
            ->patchJson("/tasks/{$this->taskA->id}/sessions/{$this->sessionA->id}", [
                'status' => 'completed',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('work_sessions', [
            'id' => $this->sessionA->id,
            'status' => 'in_progress',
        ]);
    }

    public function test_session_from_another_organization_is_not_found(): void
    {
        $foreignOwner = User::factory()->create(['organization_id' => $this->otherOrg->id]);
        $foreignOwner->assignRole('Admin');

        $foreignTask = VideoTask::factory()->create([
            'organization_id' => $this->otherOrg->id,
            'created_by' => $foreignOwner->id,
            'task_date' => Carbon::parse('2026-11-02'),
            'time_range' => '11:00-13:00',
            'is_pending' => false,
        ]);

        $foreignSession = WorkSession::factory()->create([
            'video_task_id' => $foreignTask->id,
            'organization_id' => $this->otherOrg->id,
            'date' => '2026-11-03',
            'time_range' => '11:00-13:00',
            'status' => 'in_progress',
        ]);

        $this->actingAs($this->owner)
            ->patchJson("/tasks/{$this->taskA->id}/sessions/{$foreignSession->id}", [
                'status' => 'completed',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('work_sessions', [
            'id' => $foreignSession->id,
            'status' => 'in_progress',
        ]);
    }
}
