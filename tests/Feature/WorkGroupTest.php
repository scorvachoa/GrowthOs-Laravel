<?php

namespace Tests\Feature;

use App\Models\ExtraTask;
use App\Models\Organization;
use App\Models\User;
use App\Models\VideoTask;
use App\Models\WorkGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Grupos de trabajo (áreas): CRUD desde /company, asignación de miembros y
 * herencia del grupo del creador en tareas.
 */
class WorkGroupTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Diseño',
            'color' => '#0ea5e9',
            'description' => 'Equipo creativo',
        ], $overrides);
    }

    public function test_admin_creates_a_group_in_his_organization(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/groups', $this->payload())
            ->assertRedirect();

        $group = WorkGroup::withoutGlobalScope('organization')
            ->where('name', 'Diseño')
            ->firstOrFail();

        $this->assertSame($this->org->id, $group->organization_id);
        $this->assertSame('#0ea5e9', $group->color);
    }

    public function test_group_name_is_unique_per_organization_only(): void
    {
        WorkGroup::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Repetido',
        ]);
        WorkGroup::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'name' => 'Repetido',
        ]);

        $this->actingAs($this->admin)
            ->post('/company/groups', $this->payload(['name' => 'Repetido']))
            ->assertSessionHasErrors('name');

        $this->actingAs($this->admin)
            ->post('/company/groups', $this->payload(['name' => 'Andino']))
            ->assertRedirect();

        $this->assertDatabaseHas('work_groups', [
            'name' => 'Andino',
            'organization_id' => $this->org->id,
        ]);
    }

    public function test_admin_updates_a_group_of_his_organization(): void
    {
        $group = WorkGroup::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Original',
        ]);

        $this->actingAs($this->admin)
            ->put("/company/groups/{$group->id}", $this->payload(['name' => 'Editado', 'color' => '#22c55e']))
            ->assertRedirect();

        $group->refresh();

        $this->assertSame('Editado', $group->name);
        $this->assertSame('#22c55e', $group->color);
    }

    public function test_deleting_a_group_clears_references_without_deleting_records(): void
    {
        $group = WorkGroup::factory()->create(['organization_id' => $this->org->id]);

        $member = User::factory()->create([
            'organization_id' => $this->org->id,
            'work_group_id' => $group->id,
        ]);

        $task = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $member->id,
            'work_group_id' => $group->id,
        ]);

        $extra = ExtraTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $member->id,
            'work_group_id' => $group->id,
        ]);

        $this->actingAs($this->admin)
            ->delete("/company/groups/{$group->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('work_groups', ['id' => $group->id]);
        $this->assertNull($member->refresh()->work_group_id);
        $this->assertNull($task->refresh()->work_group_id);
        $this->assertNull($extra->refresh()->work_group_id);
    }

    public function test_group_from_another_organization_is_not_reachable(): void
    {
        $foreign = WorkGroup::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'name' => 'Ajeno',
        ]);

        $this->actingAs($this->admin)
            ->put("/company/groups/{$foreign->id}", $this->payload(['name' => 'Secuestrado']))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->delete("/company/groups/{$foreign->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('work_groups', [
            'id' => $foreign->id,
            'name' => 'Ajeno',
        ]);
    }

    public function test_employee_without_company_permissions_cannot_manage_groups(): void
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');

        $this->actingAs($employee)
            ->post('/company/groups', $this->payload())
            ->assertForbidden();

        $this->assertDatabaseMissing('work_groups', ['name' => 'Diseño', 'organization_id' => $this->org->id]);
    }

    public function test_admin_assigns_and_unassigns_a_member(): void
    {
        $group = WorkGroup::factory()->create(['organization_id' => $this->org->id]);
        $user = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->admin)
            ->post('/company/groups/assign', [
                'user_id' => $user->id,
                'work_group_id' => $group->id,
            ])
            ->assertRedirect();

        $this->assertSame($group->id, $user->refresh()->work_group_id);

        $this->actingAs($this->admin)
            ->post('/company/groups/assign', [
                'user_id' => $user->id,
                'work_group_id' => null,
            ])
            ->assertRedirect();

        $this->assertNull($user->refresh()->work_group_id);
    }

    public function test_cannot_assign_a_user_or_group_from_another_organization(): void
    {
        $foreignGroup = WorkGroup::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
        ]);
        $foreignUser = User::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
        ]);

        $this->actingAs($this->admin)
            ->post('/company/groups/assign', [
                'user_id' => $foreignUser->id,
                'work_group_id' => $foreignGroup->id,
            ])
            ->assertSessionHasErrors('user_id');

        $this->assertNull($foreignUser->refresh()->work_group_id);
    }

    public function test_company_page_lists_groups_and_members(): void
    {
        $group = WorkGroup::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Producción',
        ]);
        User::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ana Miembro',
            'work_group_id' => $group->id,
        ]);

        $this->actingAs($this->admin)
            ->get('/company')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Company/Index')
                ->has('work_groups', 1)
                ->where('work_groups.0.name', 'Producción')
                ->has('work_groups.0.members', 1)
                ->where('work_groups.0.members.0.name', 'Ana Miembro')
                ->has('group_users', 2));
    }

    public function test_user_creation_assigns_a_work_group(): void
    {
        $group = WorkGroup::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->admin)
            ->post('/users', [
                'name' => 'Nuevo Miembro',
                'email' => 'nuevo@example.test',
                'password' => 'password123',
                'role' => 'Employee',
                'work_group_id' => $group->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'email' => 'nuevo@example.test',
            'work_group_id' => $group->id,
        ]);
    }

    public function test_tasks_inherit_the_creators_work_group_by_default(): void
    {
        $group = WorkGroup::factory()->create(['organization_id' => $this->org->id]);
        $creator = User::factory()->create([
            'organization_id' => $this->org->id,
            'work_group_id' => $group->id,
        ]);

        $task = VideoTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $creator->id,
        ]);

        $extra = ExtraTask::factory()->create([
            'organization_id' => $this->org->id,
            'created_by' => $creator->id,
        ]);

        $this->assertSame($group->id, $task->refresh()->work_group_id);
        $this->assertSame($group->id, $extra->refresh()->work_group_id);
    }
}
