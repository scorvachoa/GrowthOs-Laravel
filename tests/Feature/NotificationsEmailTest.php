<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\User;
use App\Models\VideoTask;
use App\Notifications\TaskSharedNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Notificaciones in-app + email: los shares avisan sólo al destinatario.
 */
class NotificationsEmailTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');

        $planning = ['view planning', 'create planning', 'edit planning', 'delete planning'];

        $this->employee = User::factory()->create(['organization_id' => $this->org->id]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo($planning);

        $this->colleague = User::factory()->create(['organization_id' => $this->org->id]);
        $this->colleague->assignRole('Employee');
        $this->colleague->givePermissionTo($planning);
    }

    /**
     * @param  array<int, string>  $channels
     */
    private function assertChannels(object $notifiable, object $notification, array $channels): void
    {
        $this->assertEqualsCanonicalizing($channels, $notification->via($notifiable));
    }

    public function test_task_share_notification_uses_database_and_mail(): void
    {
        Notification::fake();

        $channel = Channel::factory()->create(['organization_id' => $this->org->id]);
        $task = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->employee->id,
            'channel_id' => $channel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        $this->actingAs($this->employee)
            ->post('/task-shares', [
                'shareable_type' => 'video_tasks',
                'shareable_id' => $task->id,
                'user_ids' => [$this->colleague->id],
                'roles' => ['editor'],
            ])
            ->assertOk();

        Notification::assertSentTo(
            $this->colleague,
            TaskSharedNotification::class,
            function (TaskSharedNotification $notification, array $channels) use ($task) {
                $this->assertChannels($this->colleague, $notification, ['database', 'mail']);
                $this->assertSame($task->id, $notification->task->id);
                $this->assertEqualsCanonicalizing(['database', 'mail'], $channels);

                return true;
            }
        );

        Notification::assertNotSentTo($this->employee, TaskSharedNotification::class);
    }

    public function test_share_notification_uses_the_generic_actor_and_title_keys(): void
    {
        $channel = Channel::factory()->create(['organization_id' => $this->org->id]);
        $task = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->employee->id,
            'channel_id' => $channel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        $this->actingAs($this->employee)
            ->post('/task-shares', [
                'shareable_type' => 'video_tasks',
                'shareable_id' => $task->id,
                'user_ids' => [$this->colleague->id],
                'roles' => ['reader'],
            ])
            ->assertOk();

        $share = $this->colleague->notifications()->firstOrFail();

        // El frontend usa `actor_name` y `message` de forma genérica.
        $this->assertSame($this->employee->name, $share->data['actor_name']);
        $this->assertArrayHasKey('message', $share->data);
        $this->assertArrayHasKey('action_url', $share->data);
    }
}
