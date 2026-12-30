<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\VideoTask;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Cobertura de notificaciones y del flujo de shares: sólo el creador comparte
 * o deshace, sólo el destinatario acepta/rechaza, y las notificaciones se
 * limitan al usuario dueño de la bandeja.
 */
class NotificationsAndSharesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $owner;

    private User $colleague;

    private VideoTask $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $channel = Channel::factory()->create(['organization_id' => $this->org->id]);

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
            'channel_id' => $channel->id,
            'task_date' => Carbon::parse('2026-11-02'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);
    }

    private function sharePayload(array $userIds, string $role = 'editor'): array
    {
        return [
            'shareable_type' => 'video_tasks',
            'shareable_id' => $this->task->id,
            'user_ids' => $userIds,
            'roles' => [$role],
        ];
    }

    private function shareWithColleague(string $role = 'editor'): TaskShare
    {
        $this->actingAs($this->owner)
            ->post('/task-shares', $this->sharePayload([$this->colleague->id], $role))
            ->assertOk();

        return TaskShare::where('shared_with_user_id', $this->colleague->id)->firstOrFail();
    }

    public function test_sharing_a_task_notifies_only_the_new_recipient(): void
    {
        $this->shareWithColleague();

        $this->assertSame(1, $this->colleague->notifications()->count());
        $this->assertSame(0, $this->owner->notifications()->count());

        $notification = $this->colleague->notifications()->first();
        $this->assertSame($this->task->id, $notification->data['task_id']);
        $this->assertSame('video_task', $notification->data['task_type']);
        $this->assertNotNull($notification->data['task_share_id']);
        $this->assertStringContainsString($this->owner->name, $notification->data['message']);
    }

    public function test_resharing_does_not_duplicate_notifications(): void
    {
        $this->shareWithColleague();
        $this->shareWithColleague('reader');

        $this->assertSame(1, $this->colleague->notifications()->count());
        $this->assertSame('reader', TaskShare::where('shared_with_user_id', $this->colleague->id)->first()->role);
    }

    public function test_unread_endpoint_returns_notifications_and_count(): void
    {
        $this->shareWithColleague();

        $this->actingAs($this->colleague)
            ->getJson('/notifications/unread')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.data.task_id', $this->task->id);
    }

    public function test_marking_a_notification_as_read_decrements_the_unread_count(): void
    {
        $this->shareWithColleague();
        $notification = $this->colleague->notifications()->first();

        $this->actingAs($this->colleague)
            ->postJson("/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_cannot_read_a_notification_from_another_user(): void
    {
        $this->shareWithColleague();
        $notification = $this->colleague->notifications()->first();

        $this->actingAs($this->owner)
            ->postJson("/notifications/{$notification->id}/read")
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_read_all_and_clear_all_only_affect_the_own_inbox(): void
    {
        $this->shareWithColleague();

        // El dueño genera una notificación propia compartiendo una segunda tarea
        // con un tercer usuario, para comprobar que read-all/clear-all no tocan
        // bandejas ajenas.
        $third = User::factory()->create(['organization_id' => $this->org->id]);
        $third->assignRole('Employee');
        $third->givePermissionTo(['view planning', 'edit planning']);

        $secondTask = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->owner->id,
            'channel_id' => $this->task->channel_id,
            'task_date' => Carbon::parse('2026-11-03'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        $this->actingAs($this->owner)
            ->post('/task-shares', [
                'shareable_type' => 'video_tasks',
                'shareable_id' => $secondTask->id,
                'user_ids' => [$this->colleague->id],
                'roles' => ['editor'],
            ])
            ->assertOk();

        $this->assertSame(2, $this->colleague->notifications()->count());

        $this->actingAs($this->colleague)->postJson('/notifications/read-all')->assertOk();
        $this->assertSame(0, $this->colleague->unreadNotifications()->count());

        $this->actingAs($this->owner)->postJson('/notifications/clear-all')->assertOk();

        $this->assertSame(2, $this->colleague->notifications()->count());
        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_recipient_accepts_a_share(): void
    {
        $share = $this->shareWithColleague();

        $this->assertNull($share->accepted_at);

        $this->actingAs($this->colleague)
            ->postJson("/task-shares/{$share->id}/accept")
            ->assertOk();

        $this->assertNotNull($share->fresh()->accepted_at);
    }

    public function test_recipient_rejects_a_share(): void
    {
        $share = $this->shareWithColleague();

        $this->actingAs($this->colleague)
            ->postJson("/task-shares/{$share->id}/reject")
            ->assertOk();

        $this->assertDatabaseMissing('task_sharings', ['id' => $share->id]);
    }

    public function test_only_the_recipient_can_accept_or_reject(): void
    {
        $share = $this->shareWithColleague();

        $this->actingAs($this->owner)
            ->postJson("/task-shares/{$share->id}/accept")
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->postJson("/task-shares/{$share->id}/reject")
            ->assertForbidden();

        $this->assertDatabaseHas('task_sharings', ['id' => $share->id]);
    }

    public function test_only_the_creator_can_share_or_unshare(): void
    {
        $this->actingAs($this->colleague)
            ->postJson('/task-shares', $this->sharePayload([$this->owner->id]))
            ->assertForbidden();

        $this->actingAs($this->colleague)
            ->postJson('/task-shares/unshare', [
                'shareable_type' => 'video_tasks',
                'shareable_id' => $this->task->id,
                'user_id' => $this->owner->id,
            ])
            ->assertForbidden();
    }

    public function test_creator_can_unshare_a_task(): void
    {
        $this->shareWithColleague();

        $this->actingAs($this->owner)
            ->postJson('/task-shares/unshare', [
                'shareable_type' => 'video_tasks',
                'shareable_id' => $this->task->id,
                'user_id' => $this->colleague->id,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('task_sharings', [
            'shared_with_user_id' => $this->colleague->id,
            'shared_by_user_id' => $this->owner->id,
        ]);
    }

    public function test_cannot_share_with_a_user_from_another_organization(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignUser = User::factory()->create(['organization_id' => $foreignOrg->id]);

        $this->actingAs($this->owner)
            ->postJson('/task-shares', $this->sharePayload([$foreignUser->id]))
            ->assertStatus(422);

        $this->assertDatabaseMissing('task_sharings', [
            'shared_with_user_id' => $foreignUser->id,
        ]);
    }

    public function test_org_users_endpoint_lists_colleagues_excluding_self_and_other_orgs(): void
    {
        $foreignOrg = Organization::factory()->create();
        User::factory()->create(['organization_id' => $foreignOrg->id]);

        $this->actingAs($this->owner)
            ->getJson('/task-shares/users')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->colleague->id);
    }

    public function test_creator_can_clear_all_shares(): void
    {
        $this->shareWithColleague();

        $this->actingAs($this->owner)
            ->postJson('/task-shares', [
                'shareable_type' => 'video_tasks',
                'shareable_id' => $this->task->id,
                'user_ids' => [],
                'roles' => [],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('task_sharings', [
            'shareable_id' => $this->task->id,
            'shared_with_user_id' => $this->colleague->id,
        ]);
    }

    public function test_resharing_preserves_the_share_id_and_accepted_status(): void
    {
        $share = $this->shareWithColleague('editor');

        $this->actingAs($this->colleague)
            ->postJson("/task-shares/{$share->id}/accept")
            ->assertOk();

        $acceptedAt = $share->fresh()->accepted_at;

        $this->shareWithColleague('reader');

        $updated = TaskShare::where('shared_with_user_id', $this->colleague->id)->sole();

        $this->assertSame($share->id, $updated->id);
        $this->assertSame('reader', $updated->role);
        $this->assertNotNull($updated->accepted_at);
        $this->assertEquals($acceptedAt, $updated->accepted_at);
        $this->assertSame(1, $this->colleague->notifications()->count());
    }

    public function test_shared_editor_cannot_overwrite_shares_when_updating_the_task(): void
    {
        $share = $this->shareWithColleague('editor');

        $this->actingAs($this->colleague)
            ->postJson("/task-shares/{$share->id}/accept")
            ->assertOk();

        $third = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->colleague)
            ->put("/tasks/{$this->task->id}", [
                'task_date' => '2026-11-02',
                'time_range' => '09:00-11:00',
                'title' => 'Editada por el editor',
                'status' => 'pending',
                'channel_id' => $this->task->channel_id,
                'locale' => 'es',
                'shared_user_ids' => [$third->id],
                'shared_roles' => ['editor'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Editada por el editor', $this->task->fresh()->title);
        $this->assertDatabaseMissing('task_sharings', [
            'shareable_id' => $this->task->id,
            'shared_with_user_id' => $third->id,
        ]);
        $this->assertDatabaseHas('task_sharings', [
            'id' => $share->id,
            'shared_with_user_id' => $this->colleague->id,
        ]);
    }

    public function test_planning_day_tasks_include_share_details_for_the_share_modal(): void
    {
        $this->shareWithColleague('reader');

        $response = $this->actingAs($this->owner)
            ->getJson('/planning/tasks?fecha=2026-11-02')
            ->assertOk();

        $taskData = collect($response->json())->firstWhere('id', $this->task->id);

        $this->assertNotNull($taskData);
        $this->assertSame([$this->colleague->id], $taskData['shared_user_ids']);
        $this->assertSame(['reader'], $taskData['shared_roles']);
        $this->assertSame($this->colleague->name, $taskData['shared_with_users'][0]['name']);
        $this->assertSame('reader', $taskData['shared_with_users'][0]['role']);
    }

    public function test_notifications_history_page_renders_notifications_and_shares(): void
    {
        $this->shareWithColleague();

        $this->actingAs($this->colleague)
            ->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->has('notifications.data', 1)
                ->has('shares.data', 1)
                ->where('shares.data.0.status', 'pending')
                ->where('shares.data.0.role', 'editor'));
    }
}
