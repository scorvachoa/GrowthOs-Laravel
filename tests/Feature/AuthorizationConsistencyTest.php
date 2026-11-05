<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\ReportHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * P1 — consistencia de autorización: las rutas de escritura deben exigir el
 * permiso de escritura (no el de lectura), la exportación de PDF y la
 * actualización de preferencias aceptan cualquiera de sus permisos válidos, y
 * el historial de reportes usa su policy en vez de comparar roles a mano.
 */
class AuthorizationConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
    }

    private function employee(string ...$permissions): User
    {
        $user = User::factory()->create(['organization_id' => $this->org->id]);
        $user->assignRole('Employee');

        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    public function test_saving_a_day_observation_requires_edit_planning_not_view(): void
    {
        $viewer = $this->employee('view planning');

        $this->actingAs($viewer)
            ->postJson('/planning/observation', [
                'fecha' => '2026-11-10',
                'notes' => 'no debería guardarse',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('day_observations', [
            'created_by' => $viewer->id,
            'notes' => 'no debería guardarse',
        ]);

        $editor = $this->employee('view planning', 'edit planning');

        $this->actingAs($editor)
            ->postJson('/planning/observation', [
                'fecha' => '2026-11-10',
                'notes' => 'nota del editor',
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('day_observations', [
            'created_by' => $editor->id,
            'notes' => 'nota del editor',
        ]);
    }

    public function test_requesting_vacations_requires_create_vacations_not_view(): void
    {
        $viewer = $this->employee('view vacations');

        $this->actingAs($viewer)
            ->post('/vacations', [
                'type' => 'parcial',
                'start_date' => now()->addDay()->toDateString(),
                'reason' => 'No debería crearse',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('vacations', ['user_id' => $viewer->id]);

        $requester = $this->employee('view vacations', 'create vacations');

        $this->actingAs($requester)
            ->post('/vacations', [
                'type' => 'parcial',
                'start_date' => now()->addDay()->toDateString(),
                'reason' => 'Vacaciones de prueba',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('vacations', [
            'user_id' => $requester->id,
            'status' => 'pendiente',
        ]);
    }

    public function test_requesting_time_off_requires_create_time_off_not_view(): void
    {
        $viewer = $this->employee('view time off');

        $this->actingAs($viewer)
            ->post('/time-off', [
                'date' => now()->addDay()->toDateString(),
                'type' => 'medico',
                'reason' => 'No debería crearse',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('time_off', ['user_id' => $viewer->id]);

        $requester = $this->employee('view time off', 'create time off');

        $this->actingAs($requester)
            ->post('/time-off', [
                'date' => now()->addDay()->toDateString(),
                'type' => 'medico',
                'reason' => 'Cita médica',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('time_off', [
            'user_id' => $requester->id,
            'status' => 'pendiente',
        ]);
    }

    public function test_pdf_export_requires_reports_or_planning_export_permission(): void
    {
        $withoutPermission = $this->employee('view planning');

        $this->actingAs($withoutPermission)
            ->get('/task-reports/pdf?scope=dia&day=2026-11-02')
            ->assertForbidden();

        $planner = $this->employee('export planning');

        $this->actingAs($planner)
            ->get('/task-reports/pdf?scope=dia&day=2026-11-02')
            ->assertOk();

        $reporter = $this->employee('download reports');

        $this->actingAs($reporter)
            ->get('/task-reports/pdf?scope=dia&day=2026-11-02')
            ->assertOk();
    }

    public function test_settings_can_be_updated_with_any_configure_permission(): void
    {
        $viewer = $this->employee('view configuracion');

        $this->actingAs($viewer)
            ->put('/settings', ['block_hours' => 2])
            ->assertForbidden();

        foreach (['configure work hours', 'configure youtube', 'configure dashboard'] as $permission) {
            $editor = $this->employee($permission);

            $this->actingAs($editor)
                ->put('/settings', ['block_hours' => 2])
                ->assertRedirect(route('settings.index'));

            $this->assertSame(2, $editor->fresh()->merged_settings['block_hours']);
        }
    }

    public function test_report_download_uses_the_policy_instead_of_role_checks(): void
    {
        Storage::fake('local');

        $owner = $this->employee('view reports', 'download reports');
        $colleague = $this->employee('view reports', 'download reports');
        $manager = $this->employee('view reports', 'download reports', 'delete reports');

        $this->actingAs($owner);

        $report = ReportHistory::create([
            'user_id' => $owner->id,
            'scope' => 'mensual',
            'filename' => 'reporte-prueba.pdf',
            'filters_json' => [],
        ]);

        Storage::disk('local')->put('reports/reporte-prueba.pdf', '%PDF-1.4 prueba');

        // El dueño del reporte sí puede descargarlo.
        $this->actingAs($owner)
            ->get("/report-history/{$report->id}/download")
            ->assertOk();

        // Un compañero con el mismo permiso no puede: la policy exige propiedad
        // o rol de manager (antes se comparaba el rol a mano en el controlador).
        $this->actingAs($colleague)
            ->get("/report-history/{$report->id}/download")
            ->assertForbidden();

        $manager->assignRole('Admin');

        $this->actingAs($manager)
            ->get("/report-history/{$report->id}/download")
            ->assertOk();
    }
}
