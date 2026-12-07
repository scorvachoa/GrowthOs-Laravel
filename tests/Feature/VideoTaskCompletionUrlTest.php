<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Models\VideoTask;
use App\Models\WorkSession;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regla de negocio: nada se marca "completado" (sesión) ni se publica (tarea)
 * sin el enlace del video (YouTube o TikTok).
 */
class VideoTaskCompletionUrlTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);
    }

    private function monday(): string
    {
        return Carbon::now()->next(Carbon::MONDAY)->toDateString();
    }

    private function task(array $overrides = []): VideoTask
    {
        return VideoTask::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'task_date' => $this->monday(),
            'is_pending' => false,
        ], $overrides));
    }

    private function makeSession(VideoTask $task, array $overrides = []): WorkSession
    {
        return $task->sessions()->create(array_merge([
            'date' => $this->monday(),
            'time_range' => null,
            'status' => 'in_progress',
            'locale' => 'es',
        ], $overrides));
    }

    public function test_completing_a_session_without_url_is_rejected(): void
    {
        $task = $this->task();
        $session = $this->makeSession($task);

        $response = $this->patchJson("/tasks/{$task->id}/sessions/{$session->id}", [
            'status' => 'completed',
        ])->assertStatus(422);

        $this->assertStringContainsString('URL del video', (string) $response->json('error'));
        $this->assertSame('in_progress', $session->fresh()->status);
    }

    public function test_completing_a_session_with_a_url_stores_it_on_the_task(): void
    {
        $task = $this->task();
        $session = $this->makeSession($task);

        $this->patchJson("/tasks/{$task->id}/sessions/{$session->id}", [
            'status' => 'completed',
            'youtube_url' => 'https://www.tiktok.com/@user/video/7123456789',
        ])->assertOk();

        $this->assertSame('completed', $session->fresh()->status);
        $this->assertSame('https://www.tiktok.com/@user/video/7123456789', $task->fresh()->youtube_url);
    }

    public function test_completing_a_session_is_allowed_when_the_task_already_has_a_url(): void
    {
        $task = $this->task(['youtube_url' => 'https://www.youtube.com/watch?v=abcd1234']);
        $session = $this->makeSession($task);

        $this->patchJson("/tasks/{$task->id}/sessions/{$session->id}", [
            'status' => 'completed',
        ])->assertOk();

        $this->assertSame('completed', $session->fresh()->status);
        $this->assertSame('https://www.youtube.com/watch?v=abcd1234', $task->fresh()->youtube_url);
    }

    public function test_creating_a_completed_session_without_url_is_rejected(): void
    {
        $task = $this->task();

        $response = $this->postJson("/tasks/{$task->id}/sessions", [
            'date' => $this->monday(),
            'status' => 'completed',
        ])->assertStatus(422);

        $this->assertStringContainsString('URL del video', (string) $response->json('error'));
        $this->assertDatabaseCount('work_sessions', 0);
    }

    public function test_moving_an_already_completed_session_does_not_require_the_url_again(): void
    {
        $task = $this->task();
        $session = $this->makeSession($task, ['status' => 'completed']);

        // Es el contrato del drag & drop del calendario: reenvía el estado tal
        // cual, sin URL. No debe "des-completar" ni rechazarse.
        $this->patchJson("/tasks/{$task->id}/sessions/{$session->id}", [
            'date' => $this->monday(),
            'time_range' => null,
            'status' => 'completed',
        ])->assertOk();

        $this->assertSame('completed', $session->fresh()->status);
    }

    public function test_publishing_a_task_without_url_is_rejected(): void
    {
        $task = $this->task(['status' => 'editing']);

        $response = $this->patchJson("/tasks/{$task->id}/status", [
            'status' => 'published',
        ])->assertStatus(422);

        $this->assertStringContainsString('URL del video', (string) $response->json('error'));
        $this->assertSame('editing', $task->fresh()->status);
    }

    public function test_publishing_a_task_is_allowed_when_it_already_has_a_url(): void
    {
        $task = $this->task([
            'status' => 'editing',
            'youtube_url' => 'https://www.youtube.com/watch?v=abcd1234',
        ]);

        $this->patchJson("/tasks/{$task->id}/status", [
            'status' => 'published',
        ])->assertOk()->assertJsonPath('status', 'published');

        $this->assertSame('published', $task->fresh()->status);
    }
}
