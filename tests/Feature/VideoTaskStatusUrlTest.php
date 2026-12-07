<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\User;
use App\Models\VideoTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regla de negocio: al crear o actualizar una tarea con estado Programado o
 * Publicado, el enlace del video (YouTube/TikTok) es obligatorio.
 */
class VideoTaskStatusUrlTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'task_date' => '2026-11-05',
            'time_range' => '09:00-11:00',
            'title' => 'Tarea de prueba',
            'status' => 'pending',
            'channel_id' => $this->channel->id,
            'locale' => 'es',
        ], $overrides);
    }

    private function makeTask(array $attributes = []): VideoTask
    {
        return VideoTask::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'created_by' => $this->owner->id,
            'channel_id' => $this->channel->id,
            'task_date' => '2026-11-05',
            'time_range' => '09:00-11:00',
            'title' => 'Tarea existente',
            'status' => 'editing',
            'youtube_url' => null,
            'is_pending' => false,
        ], $attributes));
    }

    public function test_creating_a_scheduled_task_without_url_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->post('/tasks', $this->payload(['status' => 'scheduled']))
            ->assertSessionHasErrors('youtube_url');

        $this->assertDatabaseCount('video_tasks', 0);
    }

    public function test_creating_a_published_task_without_url_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->post('/tasks', $this->payload(['status' => 'published']))
            ->assertSessionHasErrors('youtube_url');

        $this->assertDatabaseCount('video_tasks', 0);
    }

    public function test_creating_a_scheduled_task_with_url_is_saved(): void
    {
        $this->actingAs($this->owner)
            ->post('/tasks', $this->payload([
                'status' => 'scheduled',
                'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
            ]))
            ->assertRedirect();

        $this->assertDatabaseHas('video_tasks', [
            'title' => 'Tarea de prueba',
            'status' => 'scheduled',
            'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
        ]);
    }

    public function test_creating_a_task_without_url_and_a_non_final_status_is_still_allowed(): void
    {
        $this->actingAs($this->owner)
            ->post('/tasks', $this->payload(['status' => 'editing']))
            ->assertRedirect();

        $this->assertDatabaseHas('video_tasks', [
            'title' => 'Tarea de prueba',
            'status' => 'editing',
            'youtube_url' => null,
        ]);
    }

    public function test_updating_a_task_to_scheduled_without_url_is_rejected(): void
    {
        $task = $this->makeTask();

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload(['status' => 'scheduled']))
            ->assertSessionHasErrors('youtube_url');

        $this->assertSame('editing', $task->fresh()->status);
    }

    public function test_updating_a_task_to_published_without_url_is_rejected(): void
    {
        $task = $this->makeTask();

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload(['status' => 'published']))
            ->assertSessionHasErrors('youtube_url');

        $this->assertSame('editing', $task->fresh()->status);
    }

    public function test_updating_a_task_without_resending_the_url_keeps_the_saved_one(): void
    {
        $task = $this->makeTask([
            'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
        ]);

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload(['status' => 'scheduled']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame('scheduled', $task->status);
        $this->assertSame('https://www.youtube.com/watch?v=abcd1234', $task->youtube_url);
    }

    public function test_updating_a_task_cannot_clear_the_url_while_scheduled(): void
    {
        $task = $this->makeTask([
            'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
        ]);

        $this->actingAs($this->owner)
            ->put("/tasks/{$task->id}", $this->payload([
                'status' => 'scheduled',
                'youtube_url' => '',
            ]))
            ->assertSessionHasErrors('youtube_url');

        $this->assertSame('editing', $task->fresh()->status);
        $this->assertSame('https://www.youtube.com/watch?v=abcd1234', $task->fresh()->youtube_url);
    }

    public function test_changing_status_to_scheduled_without_url_is_rejected(): void
    {
        $task = $this->makeTask();

        $this->actingAs($this->owner)
            ->patchJson("/tasks/{$task->id}/status", ['status' => 'scheduled'])
            ->assertStatus(422);

        $this->assertSame('editing', $task->fresh()->status);
    }

    public function test_changing_status_to_scheduled_is_allowed_when_the_task_has_a_url(): void
    {
        $task = $this->makeTask([
            'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
        ]);

        $this->actingAs($this->owner)
            ->patchJson("/tasks/{$task->id}/status", ['status' => 'scheduled'])
            ->assertOk()
            ->assertJsonPath('status', 'scheduled');

        $this->assertSame('scheduled', $task->fresh()->status);
    }
}
