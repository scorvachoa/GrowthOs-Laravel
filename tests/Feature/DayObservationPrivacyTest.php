<?php

namespace Tests\Feature;

use App\Models\DayObservation;
use App\Models\Organization;
use App\Models\User;
use App\Services\PlanningCalendarService;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresión de la decisión "una observación por usuario y día": nadie lee la
 * nota de otro usuario, la nota no se sobrescribe y el reporte deja de elegir
 * una observación al azar cuando hay varias en la misma fecha.
 */
class DayObservationPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();

        $this->admin = User::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ana Admin',
        ]);
        $this->admin->assignRole('Admin');

        $this->employee = User::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ema Empleada',
        ]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo('view planning');
    }

    private function note(User $user, string $date, string $text): DayObservation
    {
        return DayObservation::create([
            'organization_id' => $this->org->id,
            'created_by' => $user->id,
            'task_date' => $date,
            'notes' => $text,
        ]);
    }

    public function test_each_user_reads_only_his_own_observation(): void
    {
        $this->note($this->employee, '2026-11-03', 'nota privada de la empleada');
        $this->note($this->admin, '2026-11-03', 'nota del admin');

        $this->actingAs($this->admin)
            ->getJson('/planning/observation?fecha=2026-11-03')
            ->assertOk()
            ->assertJson(['notes' => 'nota del admin']);

        $this->actingAs($this->employee)
            ->getJson('/planning/observation?fecha=2026-11-03')
            ->assertOk()
            ->assertJson(['notes' => 'nota privada de la empleada']);
    }

    public function test_admin_without_own_observation_does_not_see_the_employee_one(): void
    {
        $this->note($this->employee, '2026-11-04', 'solo la empleada escribió');

        $this->actingAs($this->admin)
            ->getJson('/planning/observation?fecha=2026-11-04')
            ->assertOk()
            ->assertJson(['notes' => '']);
    }

    public function test_saving_an_observation_never_overwrites_another_users_note(): void
    {
        $this->note($this->employee, '2026-11-05', 'nota original de la empleada');

        $this->actingAs($this->admin)
            ->postJson('/planning/observation', [
                'fecha' => '2026-11-05',
                'notes' => 'nota del admin',
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('day_observations', [
            'created_by' => $this->employee->id,
            'task_date' => '2026-11-05',
            'notes' => 'nota original de la empleada',
        ]);
        $this->assertDatabaseHas('day_observations', [
            'created_by' => $this->admin->id,
            'task_date' => '2026-11-05',
            'notes' => 'nota del admin',
        ]);
    }

    public function test_unique_index_allows_one_observation_per_user_and_day(): void
    {
        $this->note($this->employee, '2026-11-06', 'primera');

        $this->expectException(QueryException::class);

        $this->note($this->employee, '2026-11-06', 'segunda del mismo usuario');
    }

    public function test_calendar_snapshot_marks_only_the_viewer_observations(): void
    {
        $this->note($this->employee, '2026-11-10', 'nota de la empleada');
        $this->note($this->admin, '2026-11-11', 'nota del admin');

        $this->actingAs($this->admin);

        $snapshot = app(PlanningCalendarService::class)->snapshot(2026, 11);

        $this->assertArrayHasKey('2026-11-11', $snapshot['observations_map']);
        $this->assertArrayNotHasKey('2026-11-10', $snapshot['observations_map']);
    }

    public function test_report_identifies_each_author_when_a_day_has_several_observations(): void
    {
        $this->note($this->employee, '2026-11-12', 'nota de la empleada');
        $this->note($this->admin, '2026-11-12', 'nota del admin');

        $days = app(ReportService::class)->buildDayGroups(
            $this->org->id,
            collect(),
            collect(),
            Carbon::parse('2026-11-12')->startOfDay(),
            Carbon::parse('2026-11-13')->startOfDay(),
        );

        $this->assertCount(1, $days);
        $observation = $days[0]['observation'];

        $this->assertStringContainsString('Ema Empleada: nota de la empleada', $observation);
        $this->assertStringContainsString('Ana Admin: nota del admin', $observation);
    }
}
