<?php

namespace Tests\Feature;

use App\Models\ExtraTask;
use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\Vacation;
use App\Models\VideoTask;
use App\Models\WorkGroup;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Alcance del calendario: mine | group | global.
 * - Employee: siempre `mine` (propias + compartidas aceptadas), aunque pida global.
 * - Admin/Super Admin: eligen entre su calendario, un grupo de trabajo o toda la empresa.
 */
class PlanningScopeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');
    }

    private function snapshot(User $user, array $query = [])
    {
        $params = array_merge([
            'year' => Carbon::today()->year,
            'month' => Carbon::today()->month,
        ], $query);

        return $this->actingAs($user)->getJson('/planning/calendar/snapshot?'.http_build_query($params));
    }

    private function monthTasks($response): Collection
    {
        return collect($response->json('tasks_detail_map'))->flatten(1);
    }

    private function employee(): User
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');
        $employee->givePermissionTo('view planning');

        return $employee;
    }

    public function test_admin_defaults_to_the_global_calendar(): void
    {
        $this->actingAs($this->admin)
            ->get('/planning')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Planning/Index')
                ->where('scope', 'global')
                ->where('can_view_all_calendars', true)
                ->has('work_groups', 0));
    }

    public function test_admin_sees_work_groups_in_the_selector(): void
    {
        WorkGroup::factory()->create(['organization_id' => $this->org->id, 'name' => 'Diseño']);
        WorkGroup::factory()->create(['organization_id' => $this->org->id, 'name' => 'Edición']);

        $this->actingAs($this->admin)
            ->get('/planning')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('work_groups', 2)
                ->where('work_groups.0.name', 'Diseño'));
    }

    public function test_employee_is_forced_to_his_own_calendar(): void
    {
        $employee = $this->employee();
        $other = User::factory()->create(['organization_id' => $this->org->id]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $employee->id,
            'task_date' => Carbon::today(),
        ]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $other->id,
            'task_date' => Carbon::today(),
        ]);

        $response = $this->snapshot($employee, ['scope' => 'global']);

        $response->assertOk();
        $tasks = $this->monthTasks($response);

        $this->assertCount(1, $tasks);
        $this->assertSame($employee->id, $tasks->first()['created_by']);

        $this->actingAs($employee)
            ->get('/planning?scope=global')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('scope', 'mine')
                ->where('can_view_all_calendars', false)
                ->has('work_groups', 0));
    }

    public function test_employee_own_calendar_includes_accepted_shares_only(): void
    {
        $employee = $this->employee();
        $other = User::factory()->create(['organization_id' => $this->org->id]);

        $accepted = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $other->id,
            'task_date' => Carbon::today(),
        ]);

        TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $accepted->id,
            'organization_id' => $this->org->id,
            'shared_with_user_id' => $employee->id,
            'shared_by_user_id' => $other->id,
            'accepted_at' => now(),
            'role' => 'reader',
        ]);

        $pending = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $other->id,
            'task_date' => Carbon::today(),
        ]);

        TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $pending->id,
            'organization_id' => $this->org->id,
            'shared_with_user_id' => $employee->id,
            'shared_by_user_id' => $other->id,
            'role' => 'reader',
        ]);

        $tasks = $this->monthTasks($this->snapshot($employee));

        $this->assertCount(1, $tasks);
        $this->assertSame($accepted->id, $tasks->first()['id']);
    }

    public function test_admin_group_scope_only_shows_tasks_of_that_group(): void
    {
        $design = WorkGroup::factory()->create(['organization_id' => $this->org->id, 'name' => 'Diseño']);
        $editing = WorkGroup::factory()->create(['organization_id' => $this->org->id, 'name' => 'Edición']);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'work_group_id' => $design->id,
            'task_date' => Carbon::today(),
        ]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'work_group_id' => $editing->id,
            'task_date' => Carbon::today(),
        ]);

        $response = $this->snapshot($this->admin, ['scope' => 'group', 'group_id' => $design->id]);

        $response->assertOk();
        $tasks = $this->monthTasks($response);

        $this->assertCount(1, $tasks);
        $this->assertSame($design->id, $tasks->first()['work_group_id']);
    }

    public function test_admin_group_scope_includes_extra_tasks_of_the_group(): void
    {
        $design = WorkGroup::factory()->create(['organization_id' => $this->org->id]);

        ExtraTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'work_group_id' => $design->id,
            'task_date' => Carbon::today(),
        ]);

        ExtraTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'task_date' => Carbon::today(),
        ]);

        $response = $this->snapshot($this->admin, ['scope' => 'group', 'group_id' => $design->id]);
        $response->assertOk();

        $this->assertSame(1, array_sum($response->json('has_extra_tasks_map') ?? []));
    }

    public function test_admin_mine_scope_only_shows_own_tasks(): void
    {
        $other = User::factory()->create(['organization_id' => $this->org->id]);
        $other->assignRole('Admin');

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'task_date' => Carbon::today(),
        ]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $other->id,
            'task_date' => Carbon::today(),
        ]);

        $response = $this->snapshot($this->admin, ['scope' => 'mine']);

        $response->assertOk();
        $tasks = $this->monthTasks($response);

        $this->assertCount(1, $tasks);
        $this->assertSame($this->admin->id, $tasks->first()['created_by']);
    }

    public function test_admin_global_scope_shows_all_organization_tasks(): void
    {
        $other = User::factory()->create(['organization_id' => $this->org->id]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'task_date' => Carbon::today(),
        ]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $other->id,
            'task_date' => Carbon::today(),
        ]);

        $tasks = $this->monthTasks($this->snapshot($this->admin, ['scope' => 'global']));

        $this->assertCount(2, $tasks);
    }

    public function test_group_from_another_organization_falls_back_to_global(): void
    {
        $foreignGroup = WorkGroup::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
        ]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'task_date' => Carbon::today(),
        ]);

        $tasks = $this->monthTasks($this->snapshot($this->admin, [
            'scope' => 'group',
            'group_id' => $foreignGroup->id,
        ]));

        $this->assertCount(1, $tasks);
    }

    public function test_absences_follow_the_selected_scope(): void
    {
        $design = WorkGroup::factory()->create(['organization_id' => $this->org->id]);
        $editing = WorkGroup::factory()->create(['organization_id' => $this->org->id]);

        $designer = User::factory()->create([
            'organization_id' => $this->org->id,
            'work_group_id' => $design->id,
        ]);
        $editor = User::factory()->create([
            'organization_id' => $this->org->id,
            'work_group_id' => $editing->id,
        ]);

        foreach ([$designer, $editor] as $user) {
            Vacation::factory()->approved()->create([
                'organization_id' => $this->org->id,
                'user_id' => $user->id,
                'start_date' => Carbon::today()->format('Y-m-d'),
                'end_date' => Carbon::today()->addDay()->format('Y-m-d'),
            ]);
        }

        $today = Carbon::today()->format('Y-m-d');

        $groupResponse = $this->snapshot($this->admin, ['scope' => 'group', 'group_id' => $design->id]);
        $this->assertCount(1, $groupResponse->json('absences_map')[$today] ?? []);

        $globalResponse = $this->snapshot($this->admin, ['scope' => 'global']);
        $this->assertCount(2, $globalResponse->json('absences_map')[$today] ?? []);

        $mineResponse = $this->snapshot($this->admin, ['scope' => 'mine']);
        $this->assertSame([], $mineResponse->json('absences_map')[$today] ?? []);
    }

    public function test_day_endpoint_respects_the_scope(): void
    {
        $other = User::factory()->create(['organization_id' => $this->org->id]);
        $today = Carbon::today()->format('Y-m-d');

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $this->admin->id,
            'task_date' => Carbon::today(),
        ]);

        VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $other->id,
            'task_date' => Carbon::today(),
        ]);

        $mine = $this->actingAs($this->admin)
            ->getJson('/planning/tasks?fecha='.$today.'&scope=mine')
            ->assertOk()
            ->json();

        $this->assertCount(1, $mine);
        $this->assertSame($this->admin->id, $mine[0]['created_by']);

        $global = $this->actingAs($this->admin)
            ->getJson('/planning/tasks?fecha='.$today.'&scope=global')
            ->assertOk()
            ->json();

        $this->assertCount(2, $global);
    }
}
