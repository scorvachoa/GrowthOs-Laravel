<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Cobertura de CRUD de usuarios (backlog: ampliar tests de módulos restantes).
 * Complementa UserPolicyTest, que sólo evalúa el policy en memoria.
 */
class UserCrudTest extends TestCase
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

    private function employeeWithoutPermissions(): User
    {
        $user = User::factory()->create(['organization_id' => $this->org->id]);
        $user->assignRole('Employee');

        return $user;
    }

    public function test_admin_lists_only_users_of_his_organization(): void
    {
        User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Compañero']);

        $foreignOrg = Organization::factory()->create();
        User::factory()->create(['organization_id' => $foreignOrg->id, 'name' => 'Ajeno']);

        $superAdmin = User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Root']);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($this->admin)
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->has('users.data', 2)
                ->where('users.data', fn ($users) => collect($users)->pluck('name')->contains('Compañero')
                    && ! collect($users)->pluck('name')->contains('Ajeno')
                    && ! collect($users)->pluck('name')->contains('Root'))
                ->missing('filters.search'));
    }

    public function test_admin_can_search_users_by_name(): void
    {
        User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Buscado']);
        User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Otro']);

        $this->actingAs($this->admin)
            ->get('/users?search=Buscado')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Buscado')
                ->where('filters.search', 'Buscado'));
    }

    public function test_admin_creates_a_user_in_his_organization_with_role(): void
    {
        $this->actingAs($this->admin)
            ->post('/users', [
                'name' => 'Nuevo Empleado',
                'email' => 'nuevo@growthos.test',
                'password' => 'Password123!',
                'role' => 'Employee',
            ])
            ->assertRedirect('/users');

        $created = User::where('email', 'nuevo@growthos.test')->firstOrFail();

        $this->assertSame($this->org->id, $created->organization_id);
        $this->assertSame('Nuevo Empleado', $created->name);
        $this->assertTrue(Hash::check('Password123!', $created->password));
        $this->assertTrue($created->hasRole('Employee'));
    }

    public function test_admin_cannot_assign_super_admin_role(): void
    {
        $this->actingAs($this->admin)
            ->post('/users', [
                'name' => 'Intruso',
                'email' => 'intruso@growthos.test',
                'password' => 'Password123!',
                'role' => 'Super Admin',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'intruso@growthos.test']);
    }

    public function test_admin_updates_a_user_and_changes_his_role(): void
    {
        $employee = $this->employeeWithoutPermissions();
        $originalPassword = $employee->password;

        $this->actingAs($this->admin)
            ->put("/users/{$employee->id}", [
                'name' => 'Renombrado',
                'email' => 'renombrado@growthos.test',
                'role' => 'Admin',
            ])
            ->assertRedirect('/users');

        $employee->refresh();

        $this->assertSame('Renombrado', $employee->name);
        $this->assertSame('renombrado@growthos.test', $employee->email);
        $this->assertTrue($employee->hasRole('Admin'));
        // Sin password en el payload la contraseña no debe cambiar.
        $this->assertSame($originalPassword, $employee->password);
    }

    public function test_admin_updates_a_password_only_when_sent(): void
    {
        $employee = $this->employeeWithoutPermissions();

        $this->actingAs($this->admin)
            ->put("/users/{$employee->id}", [
                'name' => $employee->name,
                'email' => $employee->email,
                'password' => 'NuevaClave123!',
            ])
            ->assertRedirect('/users');

        $this->assertTrue(Hash::check('NuevaClave123!', $employee->refresh()->password));
    }

    public function test_admin_cannot_update_a_user_from_another_organization(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignUser = User::factory()->create(['organization_id' => $foreignOrg->id]);

        $this->actingAs($this->admin)
            ->put("/users/{$foreignUser->id}", [
                'name' => 'Hackeado',
                'email' => $foreignUser->email,
            ])
            ->assertForbidden();

        $this->assertSame($foreignUser->name, $foreignUser->refresh()->name);
    }

    public function test_admin_cannot_edit_a_super_admin(): void
    {
        $superAdmin = User::factory()->create(['organization_id' => $this->org->id]);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($this->admin)
            ->put("/users/{$superAdmin->id}", [
                'name' => 'No permitido',
                'email' => $superAdmin->email,
            ])
            ->assertForbidden();

        $this->assertNotSame('No permitido', $superAdmin->refresh()->name);
    }

    public function test_admin_deletes_a_user_from_his_organization(): void
    {
        $employee = $this->employeeWithoutPermissions();

        $this->actingAs($this->admin)
            ->delete("/users/{$employee->id}")
            ->assertRedirect('/users');

        $this->assertDatabaseMissing('users', ['id' => $employee->id]);
    }

    public function test_admin_cannot_delete_a_user_from_another_organization(): void
    {
        $foreignOrg = Organization::factory()->create();
        $foreignUser = User::factory()->create(['organization_id' => $foreignOrg->id]);

        $this->actingAs($this->admin)
            ->delete("/users/{$foreignUser->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $foreignUser->id]);
    }

    public function test_employee_without_permissions_cannot_manage_users(): void
    {
        $employee = $this->employeeWithoutPermissions();

        $this->actingAs($employee)->get('/users')->assertForbidden();
        $this->actingAs($employee)->get('/users/create')->assertForbidden();
        $this->actingAs($employee)->post('/users', [])->assertForbidden();
    }

    public function test_user_creation_validates_duplicate_email(): void
    {
        User::factory()->create(['organization_id' => $this->org->id, 'email' => 'dup@growthos.test']);

        $this->actingAs($this->admin)
            ->post('/users', [
                'name' => 'Duplicado',
                'email' => 'dup@growthos.test',
                'password' => 'Password123!',
            ])
            ->assertSessionHasErrors('email');
    }
}
