<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cobertura de CRUD de roles: scoping por empresa, sync de permisos y
 * aislamiento entre empresas (las rutas sólo tienen `can:*` y el scoping vive
 * en el controlador).
 */
class RoleCrudTest extends TestCase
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
        // El rol Admin no incluye la gestión de roles: se conceden sólo para
        // poder ejercitar el CRUD (el scoping de empresa es lo que se prueba).
        $this->admin->givePermissionTo(['view roles', 'create roles', 'edit roles', 'delete roles']);
    }

    private function roleOf(Organization $org, string $name): Role
    {
        return Role::create([
            'name' => $name,
            'guard_name' => 'web',
            'organization_id' => $org->id,
        ]);
    }

    public function test_admin_only_sees_roles_of_his_organization(): void
    {
        $foreignOrg = Organization::factory()->create();
        $this->roleOf($foreignOrg, 'Rol Ajeno');
        $this->roleOf($this->org, 'Rol Propio');

        $this->actingAs($this->admin)
            ->get('/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Roles/Index')
                ->where('roles', fn ($roles) => collect($roles)->pluck('name')->contains('Rol Propio')
                    && ! collect($roles)->pluck('name')->contains('Rol Ajeno')
                    && ! collect($roles)->pluck('name')->contains('Super Admin')));
    }

    public function test_admin_creates_a_role_with_permissions_in_his_organization(): void
    {
        $this->actingAs($this->admin)
            ->post('/roles', [
                'name' => 'Editor de Ideas',
                'permissions' => ['view ideas', 'create ideas'],
            ])
            ->assertRedirect('/roles');

        $role = Role::where('name', 'Editor de Ideas')
            ->where('organization_id', $this->org->id)
            ->firstOrFail();

        $this->assertEqualsCanonicalizing(
            ['view ideas', 'create ideas'],
            $role->permissions->pluck('name')->all()
        );
    }

    public function test_role_name_must_be_unique_within_the_organization(): void
    {
        $this->roleOf($this->org, 'Repetido');

        $this->actingAs($this->admin)
            ->post('/roles', ['name' => 'Repetido'])
            ->assertSessionHasErrors('name');
    }

    public function test_admin_updates_role_name_and_permissions(): void
    {
        $role = $this->roleOf($this->org, 'Rol Original');
        $role->syncPermissions(['view planning']);

        $this->actingAs($this->admin)
            ->put("/roles/{$role->id}", [
                'name' => 'Rol Renombrado',
                'permissions' => ['view planning', 'edit planning'],
            ])
            ->assertRedirect('/roles');

        $role->refresh();

        $this->assertSame('Rol Renombrado', $role->name);
        $this->assertEqualsCanonicalizing(
            ['view planning', 'edit planning'],
            $role->permissions->pluck('name')->all()
        );
    }

    public function test_admin_cannot_edit_update_or_delete_a_role_from_another_organization(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignRole = $this->roleOf($foreignOrg, 'Rol Ajeno');

        $this->actingAs($this->admin)->get("/roles/{$foreignRole->id}/edit")->assertForbidden();
        $this->actingAs($this->admin)
            ->put("/roles/{$foreignRole->id}", ['name' => 'Secuestrado'])
            ->assertForbidden();
        $this->actingAs($this->admin)->delete("/roles/{$foreignRole->id}")->assertForbidden();

        $this->assertDatabaseHas('roles', ['id' => $foreignRole->id, 'name' => 'Rol Ajeno']);
    }

    public function test_admin_deletes_a_role_of_his_organization(): void
    {
        $role = $this->roleOf($this->org, 'Temporal');

        $this->actingAs($this->admin)
            ->delete("/roles/{$role->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_employee_without_permissions_cannot_manage_roles(): void
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');

        $this->actingAs($employee)->get('/roles')->assertForbidden();
        $this->actingAs($employee)->post('/roles', ['name' => 'Nuevo'])->assertForbidden();
    }
}
