<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\User;
use App\Models\VideoTask;
use App\Models\WorkGroup;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Grupo de trabajo en las tareas: asignación por parte de un manager,
 * herencia del grupo del creador para el resto, aislamiento entre empresas
 * y herencia en la traducción.
 */
class VideoTaskWorkGroupTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

    private Channel $channel;

    private WorkGroup $design;

    private WorkGroup $production;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->channel = Channel::factory()->create([
            'organization_id' => $this->org->id,
            'locales' => ['es'],
        ]);

        $this->design = WorkGroup::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Diseño',
        ]);
        $this->production = WorkGroup::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Producción',
        ]);

        $this->admin = User::factory()->create([
            'organization_id' => $this->org->id,
            'work_group_id' => $this->design->id,
        ]);
        $this->admin->assignRole('Admin');

        $this->employee = User::factory()->create([
            'organization_id' => $this->org->id,
            'work_group_id' => $this->production->id,
        ]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo([
            'view planning',
            'create planning',
            'edit planning',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'task_date' => '2026-11-05',
            'time_range' => '09:00-11:00',
            'title' => 'Tarea con grupo',
            'status' => 'pending',
            'channel_id' => $this->channel->id,
            'locale' => 'es',
        ], $overrides);
    }

    private function makeTask(array $attributes = []): VideoTask
    {
        return VideoTask::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'created_by' => $this->employee->id,
            'channel_id' => $this->channel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'title' => 'Tarea',
            'status' => 'pending',
            'is_pending' => false,
        ], $attributes));
    }

    public function test_admin_can_assign_a_group_when_creating_a_task(): void
    {
        $this->actingAs($this->admin)
            ->post('/tasks', $this->payload(['work_group_id' => $this->production->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('video_tasks', [
            'title' => 'Tarea con grupo',
            'organization_id' => $this->org->id,
            'work_group_id' => $this->production->id,
        ]);
    }

    public function test_group_from_another_organization_is_rejected(): void
    {
        $foreign = WorkGroup::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
        ]);

        $this->actingAs($this->admin)
            ->post('/tasks', $this->payload(['work_group_id' => $foreign->id]))
            ->assertSessionHasErrors('work_group_id');

        $this->assertDatabaseMissing('video_tasks', ['title' => 'Tarea con grupo']);
    }

    public function test_employee_cannot_assign_a_foreign_group_on_create(): void
    {
        $this->actingAs($this->employee)
            ->post('/tasks', $this->payload([
                'work_group_id' => $this->design->id,
                'time_range' => '14:00-16:00',
            ]))
            ->assertRedirect();

        // El grupo enviado se ignora: la tarea nace en el grupo del creador.
        $this->assertDatabaseHas('video_tasks', [
            'title' => 'Tarea con grupo',
            'created_by' => $this->employee->id,
            'work_group_id' => $this->production->id,
        ]);
    }

    public function test_employee_cannot_reassign_the_group_on_update(): void
    {
        $task = $this->makeTask(['work_group_id' => $this->production->id]);

        $this->actingAs($this->employee)
            ->put("/tasks/{$task->id}", $this->payload([
                'title' => 'Tarea editada',
                'work_group_id' => $this->design->id,
            ]))
            ->assertRedirect();

        $task->refresh();

        $this->assertSame('Tarea editada', $task->title);
        $this->assertSame($this->production->id, $task->work_group_id);
    }

    public function test_admin_can_reassign_the_group_on_update(): void
    {
        $task = $this->makeTask(['work_group_id' => $this->production->id]);

        $this->actingAs($this->admin)
            ->put("/tasks/{$task->id}", $this->payload([
                'title' => 'Tarea editada',
                'work_group_id' => $this->design->id,
            ]))
            ->assertRedirect();

        $this->assertSame($this->design->id, $task->refresh()->work_group_id);
    }

    public function test_sending_no_group_on_update_inherits_the_creators_group(): void
    {
        // Creada por el employee (Producción) y luego editada por el admin (Diseño)
        // con "Sin grupo": debe volver al grupo del creador, no al del editor.
        $task = $this->makeTask(['work_group_id' => $this->design->id]);

        $this->actingAs($this->admin)
            ->put("/tasks/{$task->id}", $this->payload([
                'title' => 'Tarea editada',
                'work_group_id' => null,
            ]))
            ->assertRedirect();

        $this->assertSame($this->production->id, $task->refresh()->work_group_id);
    }

    public function test_translation_inherits_the_source_task_group(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'deepl', [
            'api_key' => 'test-key',
        ])->create();
        Http::fake(['*api.deepl.com*' => Http::response([
            'translations' => [
                ['text' => 'Translated title'],
                ['text' => 'Translated script'],
                ['text' => 'Translated copy'],
            ],
        ], 200)]);

        $enChannel = Channel::factory()->create([
            'organization_id' => $this->org->id,
            'locales' => ['en'],
        ]);

        $monday = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        $source = $this->makeTask([
            'work_group_id' => $this->production->id,
            'task_date' => $monday,
            'time_range' => '09:00-11:00',
            'script' => str_repeat('Guion original. ', 10),
        ]);

        $response = $this->actingAs($this->admin)->postJson("/tasks/{$source->id}/translate", [
            'locale' => 'en',
            'channel_id' => $enChannel->id,
            'task_date' => $monday,
            'time_range' => '14:00-16:00',
        ]);

        $response->assertStatus(201);

        $translated = VideoTask::findOrFail($response->json('task_id'));

        $this->assertSame($this->production->id, $translated->work_group_id);
    }

    public function test_available_work_groups_prop_is_manager_only(): void
    {
        $this->actingAs($this->admin)
            ->get('/tasks/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VideoTasks/Create')
                ->has('available_work_groups', 2));

        $this->actingAs($this->employee)
            ->get('/tasks/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VideoTasks/Create')
                ->has('available_work_groups', 0));
    }
}
