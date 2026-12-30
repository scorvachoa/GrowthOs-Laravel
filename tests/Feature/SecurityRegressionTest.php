<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\ExtraTask;
use App\Models\Idea;
use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\TaskShare;
use App\Models\User;
use App\Models\VideoTask;
use App\Models\WorkGroup;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regresiones de seguridad y bugs de autorización/aislamiento detectados en la
 * auditoría: escalada por renombrar un rol a "Super Admin", filtros OR sin
 * agrupar en notificaciones, vista previa de prompts de empresa sin permiso,
 * canales invisibles para el Super Admin y altas con empresa nula en modo
 * plataforma.
 */
class SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    }

    private function org(string $name = 'Empresa'): Organization
    {
        return Organization::factory()->create(['name' => $name]);
    }

    private function orgAdmin(Organization $org): User
    {
        $user = User::factory()->create(['organization_id' => $org->id]);
        $user->assignRole('Admin');
        $user->givePermissionTo(['view roles', 'create roles', 'edit roles', 'delete roles']);

        return $user;
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create(['organization_id' => null]);
        $user->assignRole('Super Admin');

        return $user;
    }

    private function orgRole(Organization $org, string $name): Role
    {
        return Role::create([
            'name' => $name,
            'guard_name' => 'web',
            'organization_id' => $org->id,
        ]);
    }

    public function test_org_admin_cannot_rename_a_role_to_super_admin(): void
    {
        $org = $this->org();
        $admin = $this->orgAdmin($org);
        $role = $this->orgRole($org, 'Supervisor');
        $admin->assignRole($role);

        $this->actingAs($admin)
            ->put("/roles/{$role->id}", [
                'name' => 'Super Admin',
                'permissions' => ['view planning'],
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame('Supervisor', $role->refresh()->name);
        $this->assertFalse($admin->refresh()->hasRole('Super Admin'));
        $this->actingAs($admin)->get('/admin')->assertForbidden();
    }

    public function test_org_admin_cannot_create_a_role_named_super_admin(): void
    {
        $org = $this->org();
        $admin = $this->orgAdmin($org);

        $this->actingAs($admin)
            ->post('/roles', [
                'name' => 'Super Admin',
                'permissions' => [],
            ])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseMissing('roles', [
            'name' => 'Super Admin',
            'organization_id' => $org->id,
        ]);
    }

    public function test_global_super_admin_role_cannot_be_renamed_or_deleted(): void
    {
        $sa = $this->superAdmin();
        $org = $this->org();
        $global = Role::where('name', 'Super Admin')->whereNull('organization_id')->firstOrFail();

        $this->actingAs($sa)
            ->withSession(['active_company_id' => $org->id])
            ->put("/roles/{$global->id}", [
                'name' => 'Root',
                'permissions' => [],
            ])
            ->assertForbidden();

        $this->actingAs($sa)
            ->withSession(['active_company_id' => $org->id])
            ->delete("/roles/{$global->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('roles', [
            'id' => $global->id,
            'name' => 'Super Admin',
            'organization_id' => null,
        ]);
    }

    public function test_invalid_permission_names_are_rejected_with_validation_error(): void
    {
        $org = $this->org();
        $admin = $this->orgAdmin($org);

        $this->actingAs($admin)
            ->post('/roles', [
                'name' => 'Rol con permiso inexistente',
                'permissions' => ['permiso que no existe'],
            ])
            ->assertSessionHasErrors('permissions.0');

        $this->assertDatabaseMissing('roles', [
            'name' => 'Rol con permiso inexistente',
            'organization_id' => $org->id,
        ]);
    }

    public function test_notification_share_filters_apply_to_both_share_directions(): void
    {
        $org = $this->org();
        $channel = Channel::factory()->create(['organization_id' => $org->id]);

        $owner = User::factory()->create(['organization_id' => $org->id]);
        $colleague = User::factory()->create(['organization_id' => $org->id]);

        $task = VideoTask::factory()->create([
            'organization_id' => $org->id,
            'created_by' => $owner->id,
            'channel_id' => $channel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => $task->id,
            'organization_id' => $org->id,
            'shared_by_user_id' => $owner->id,
            'shared_with_user_id' => $colleague->id,
            'accepted_at' => now(),
            'role' => 'editor',
        ]);

        // Sin filtro, el creador ve su share.
        $this->actingAs($owner)
            ->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->has('shares.data', 1));

        // Filtrar por tipo extra_task no debe devolver el share de video_task.
        $this->actingAs($owner)
            ->get('/notifications?type=extra_task')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->has('shares.data', 0));

        // Filtrar por estado pending no debe devolver un share ya aceptado.
        $this->actingAs($owner)
            ->get('/notifications?status=pending')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->has('shares.data', 0));
    }

    public function test_employee_cannot_preview_company_prompt(): void
    {
        $org = $this->org();
        $employee = User::factory()->create(['organization_id' => $org->id]);
        $employee->assignRole('Employee');
        $employee->givePermissionTo('generate ai');

        $this->actingAs($employee)
            ->postJson('/settings/prompts/preview', [
                'action' => 'script',
                'scope' => 'company',
                'options' => [],
            ])
            ->assertForbidden();

        $this->actingAs($employee)
            ->postJson('/settings/prompts/preview', [
                'action' => 'script',
                'scope' => 'user',
                'options' => [],
            ])
            ->assertOk();
    }

    public function test_super_admin_with_other_active_company_sees_target_company_channels(): void
    {
        $active = $this->org('Activa');
        $target = $this->org('Objetivo');

        Channel::factory()->create([
            'organization_id' => $target->id,
            'name' => 'Canal del Objetivo',
        ]);
        Channel::factory()->create([
            'organization_id' => $active->id,
            'name' => 'Canal de la Activa',
        ]);

        $this->actingAs($this->superAdmin())
            ->withSession(['active_company_id' => $active->id])
            ->get("/company/{$target->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Company/Index')
                ->where('channels', fn ($channels) => collect($channels)->pluck('name')->contains('Canal del Objetivo')
                    && ! collect($channels)->pluck('name')->contains('Canal de la Activa')));
    }

    public function test_super_admin_in_platform_mode_cannot_create_channel_without_company(): void
    {
        $sa = $this->superAdmin();

        $this->actingAs($sa)
            ->post('/company/channels', [
                'name' => 'Canal fantasma',
                'color' => '#ff0000',
                'locales' => ['es'],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('channels', ['name' => 'Canal fantasma']);
    }

    public function test_super_admin_in_platform_mode_cannot_create_work_group_without_company(): void
    {
        $sa = $this->superAdmin();

        $this->actingAs($sa)
            ->post('/company/groups', [
                'name' => 'Grupo fantasma',
                'color' => '#0ea5e9',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('work_groups', ['name' => 'Grupo fantasma']);
    }

    public function test_company_destroy_cleans_up_org_owned_data(): void
    {
        $org = $this->org('Borrable');
        $channel = Channel::factory()->create(['organization_id' => $org->id]);
        $group = WorkGroup::factory()->create(['organization_id' => $org->id]);

        VideoTask::factory()->create([
            'organization_id' => $org->id,
            'created_by' => User::factory()->create(['organization_id' => $this->org('Otra')->id])->id,
            'channel_id' => $channel->id,
            'task_date' => Carbon::parse('2026-11-05'),
            'time_range' => '09:00-11:00',
            'is_pending' => false,
        ]);

        $extra = new ExtraTask;
        $extra->forceFill([
            'organization_id' => $org->id,
            'created_by' => User::factory()->create(['organization_id' => $this->org('Otra 2')->id])->id,
            'task_date' => '2026-11-05',
            'time_range' => '09:00-11:00',
            'title' => 'Extra',
            'status' => 'pending',
            'location' => 'oficina',
        ])->save();

        $idea = new Idea;
        $idea->forceFill([
            'organization_id' => $org->id,
            'channel_id' => $channel->id,
            'content' => 'Idea de la empresa',
        ])->save();

        IntegrationCredential::create([
            'organization_id' => $org->id,
            'owner_type' => IntegrationCredential::OWNER_ORGANIZATION,
            'owner_id' => 0,
            'provider' => 'youtube',
            'credentials' => ['api_key' => 'AIza-secreto-de-prueba-123456'],
        ]);

        TaskShare::create([
            'shareable_type' => VideoTask::class,
            'shareable_id' => VideoTask::withoutGlobalScope('organization')->where('organization_id', $org->id)->value('id'),
            'organization_id' => $org->id,
            'shared_by_user_id' => User::where('organization_id', '!=', $org->id)->value('id'),
            'shared_with_user_id' => User::where('organization_id', '!=', $org->id)->value('id'),
            'accepted_at' => now(),
            'role' => 'editor',
        ]);

        $this->actingAs($this->superAdmin())
            ->delete("/company/{$org->id}")
            ->assertRedirect(route('company.index'));

        $this->assertDatabaseMissing('organizations', ['id' => $org->id]);
        $this->assertDatabaseMissing('channels', ['id' => $channel->id]);
        $this->assertDatabaseMissing('work_groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('video_tasks', ['organization_id' => $org->id]);
        $this->assertDatabaseMissing('extra_tasks', ['organization_id' => $org->id]);
        $this->assertDatabaseMissing('ideas', ['organization_id' => $org->id]);
        $this->assertDatabaseMissing('integration_credentials', ['organization_id' => $org->id]);
        $this->assertDatabaseMissing('task_sharings', ['organization_id' => $org->id]);
    }
}
