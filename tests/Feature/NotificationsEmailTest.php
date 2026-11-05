<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\TimeOff;
use App\Models\User;
use App\Models\Vacation;
use App\Models\VideoTask;
use App\Notifications\AbsenceReviewedNotification;
use App\Notifications\TaskSharedNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Notificaciones in-app + email: los shares avisan sólo al destinatario y las
 * ausencias avisan al solicitante cuando un manager las revisa.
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

    public function test_vacation_approval_notifies_the_requester_with_mail(): void
    {
        Notification::fake();

        $vacation = Vacation::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->employee->id,
            'status' => 'pendiente',
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-12',
        ]);

        $this->actingAs($this->admin)
            ->patch("/vacations/{$vacation->id}/approve")
            ->assertRedirect();

        Notification::assertSentTo(
            $this->employee,
            AbsenceReviewedNotification::class,
            function (AbsenceReviewedNotification $notification, array $channels) {
                $this->assertSame('vacation', $notification->absenceType);
                $this->assertSame('aprobado', $notification->status);
                $this->assertSame($this->admin->id, $notification->reviewedBy->id);
                $this->assertEqualsCanonicalizing(['database', 'mail'], $channels);
                $this->assertStringContainsString('aprobó tus vacaciones', $notification->toArray($this->employee)['message']);

                return true;
            }
        );

        Notification::assertNotSentTo($this->admin, AbsenceReviewedNotification::class);
    }

    public function test_vacation_rejection_notifies_the_requester(): void
    {
        Notification::fake();

        $vacation = Vacation::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->employee->id,
            'status' => 'pendiente',
        ]);

        $this->actingAs($this->admin)
            ->patch("/vacations/{$vacation->id}/reject")
            ->assertRedirect();

        Notification::assertSentTo(
            $this->employee,
            AbsenceReviewedNotification::class,
            function (AbsenceReviewedNotification $notification) {
                $this->assertSame('rechazado', $notification->status);
                $this->assertStringContainsString('rechazó tus vacaciones', $notification->toArray($this->employee)['message']);

                return true;
            }
        );
    }

    public function test_time_off_approval_notifies_the_requester(): void
    {
        Notification::fake();

        $timeOff = TimeOff::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->employee->id,
            'status' => 'pendiente',
            'date' => '2026-11-06',
        ]);

        $this->actingAs($this->admin)
            ->patch("/time-off/{$timeOff->id}/approve")
            ->assertRedirect();

        Notification::assertSentTo(
            $this->employee,
            AbsenceReviewedNotification::class,
            function (AbsenceReviewedNotification $notification) {
                $this->assertSame('time_off', $notification->absenceType);
                $this->assertSame('aprobado', $notification->status);

                return true;
            }
        );
    }

    public function test_absence_notification_is_persisted_in_the_inbox_when_mail_fails(): void
    {
        // Sin fakes: se envía de verdad (MAIL_MAILER=array) y debe quedar la
        // fila de la base con el payload que consume el frontend.
        $vacation = Vacation::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->employee->id,
            'status' => 'pendiente',
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-12',
        ]);

        $this->actingAs($this->admin)
            ->patch("/vacations/{$vacation->id}/approve")
            ->assertRedirect();

        $notification = $this->employee->notifications()->firstOrFail();
        $data = $notification->data;

        $this->assertSame('absence_reviewed', $data['type']);
        $this->assertSame($this->admin->name, $data['actor_name']);
        $this->assertSame('Vacaciones aprobadas', $data['title']);
        $this->assertSame(route('vacations.index'), $data['action_url']);
        $this->assertStringContainsString('2026-11-10', $data['message']);
        $this->assertStringContainsString('2026-11-12', $data['message']);
    }

    public function test_share_and_absence_notifications_share_the_generic_actor_and_title_keys(): void
    {
        $vacation = Vacation::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->employee->id,
            'status' => 'pendiente',
        ]);

        $this->actingAs($this->admin)->patch("/vacations/{$vacation->id}/approve");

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

        $absence = $this->employee->notifications()->firstOrFail();
        $this->assertArrayHasKey('actor_name', $absence->data);
        $this->assertArrayHasKey('title', $absence->data);
    }
}
