<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Cobertura de /settings: lectura con `view configuracion`, escritura con
 * cualquiera de los permisos `configure *` (middleware permission.any) y
 * validación de rangos horarios.
 */
class SettingsTest extends TestCase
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

    private function employeeWithPermissions(array $permissions): User
    {
        $user = User::factory()->create(['organization_id' => $this->org->id]);
        $user->assignRole('Employee');

        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    public function test_user_with_view_permission_can_open_settings(): void
    {
        $this->actingAs($this->admin)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Index')
                ->has('settings'));
    }

    public function test_user_without_view_permission_cannot_open_settings(): void
    {
        $employee = $this->employeeWithPermissions(['configure work hours']);

        $this->actingAs($employee)->get('/settings')->assertForbidden();
    }

    public function test_any_single_configure_permission_allows_updating_settings(): void
    {
        $employee = $this->employeeWithPermissions(['configure youtube']);

        $this->actingAs($employee)
            ->put('/settings', [
                'use_blocks' => true,
                'block_hours' => 2,
                'show_youtube_chart' => false,
            ])
            ->assertRedirect('/settings');

        $settings = $employee->refresh()->settings;

        $this->assertTrue($settings['use_blocks']);
        $this->assertSame(2, $settings['block_hours']);
        $this->assertFalse($settings['show_youtube_chart']);
    }

    public function test_user_without_configure_permissions_cannot_update_settings(): void
    {
        $employee = $this->employeeWithPermissions([]);

        $this->actingAs($employee)
            ->put('/settings', ['block_hours' => 2])
            ->assertForbidden();

        $this->assertNull($employee->refresh()->settings);
    }

    public function test_settings_are_merged_instead_of_replaced(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings', [
                'use_blocks' => true,
                'block_hours' => 2,
                'default_work_start' => '08:00',
                'default_work_end' => '17:00',
            ])
            ->assertRedirect('/settings');

        $this->actingAs($this->admin)
            ->put('/settings', ['block_hours' => 3])
            ->assertRedirect('/settings');

        $settings = $this->admin->refresh()->settings;

        $this->assertSame(3, $settings['block_hours']);
        $this->assertTrue($settings['use_blocks']);
        $this->assertSame('08:00', $settings['default_work_start']);
        $this->assertSame('17:00', $settings['default_work_end']);
    }

    public function test_work_end_before_work_start_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings', [
                'default_work_start' => '10:00',
                'default_work_end' => '09:00',
            ])
            ->assertSessionHasErrors('default_work_end');

        $this->assertNull($this->admin->refresh()->settings);
    }

    public function test_lunch_end_before_lunch_start_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings', [
                'lunch_start' => '13:00',
                'lunch_end' => '12:00',
            ])
            ->assertSessionHasErrors('lunch_end');
    }

    public function test_invalid_block_hours_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings', ['block_hours' => 9])
            ->assertSessionHasErrors('block_hours');
    }
}
