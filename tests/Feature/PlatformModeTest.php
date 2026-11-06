<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Modo plataforma del Super Admin (F1): al entrar sin empresa activa se ve el
 * dashboard global y el menú SaaS; las rutas tenant quedan bloqueadas para no
 * mezclar datos de todas las empresas (el scope global es fail-open para el SA).
 */
class PlatformModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    }

    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create(['organization_id' => null]);
        $user->assignRole('Super Admin');

        return $user;
    }

    public function test_super_admin_without_active_company_lands_on_platform_dashboard(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->get('/dashboard')
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($this->makeSuperAdmin())
            ->get('/users')
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_tenant_routes_return_json_error_for_ajax_in_platform_mode(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->getJson('/planning/calendar/snapshot')
            ->assertForbidden()
            ->assertJsonPath('error', 'Selecciona una empresa para continuar.');
    }

    public function test_platform_dashboard_renders_global_stats(): void
    {
        // La migración de organizations siembra la empresa por defecto "GrowthOS".
        Organization::factory()->create(['name' => 'Alfa', 'status' => Organization::STATUS_ACTIVE]);
        Organization::factory()->create(['name' => 'Beta', 'status' => Organization::STATUS_TRIAL]);

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('platform_mode', true)
                ->where('stats.organizations_total', 3)
                ->has('stats.organizations_by_status', 4)
                ->has('stats.recent_organizations', 3));
    }

    public function test_platform_mode_is_shared_only_when_no_company_is_active(): void
    {
        $org = Organization::factory()->create();

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/companies')
            ->assertInertia(fn (Assert $page) => $page->where('platform_mode', true));

        $this->actingAs($this->makeSuperAdmin())
            ->withSession(['active_company_id' => $org->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('platform_mode', false));
    }

    public function test_super_admin_can_return_to_platform_mode(): void
    {
        $org = Organization::factory()->create();

        $this->actingAs($this->makeSuperAdmin())
            ->withSession(['active_company_id' => $org->id])
            ->post('/company/platform')
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionMissing('active_company_id');
    }

    public function test_switching_company_from_platform_goes_to_its_dashboard(): void
    {
        $org = Organization::factory()->create();

        $this->actingAs($this->makeSuperAdmin())
            ->post('/company/switch', [
                'company_id' => $org->id,
                'go_to_dashboard' => true,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('active_company_id', $org->id);
    }

    public function test_global_search_is_empty_in_platform_mode(): void
    {
        $org = Organization::factory()->create(['name' => 'Buscable']);

        $this->actingAs($this->makeSuperAdmin())
            ->getJson('/search?q=Buscable')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('groups', []);
    }

    public function test_platform_lists_and_shows_companies(): void
    {
        $org = Organization::factory()->create(['name' => 'Visible']);

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/companies?search=Visible')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Companies/Index')
                ->has('organizations', 1)
                ->where('organizations.0.id', $org->id)
                ->where('organizations.0.name', 'Visible'));

        $this->actingAs($this->makeSuperAdmin())
            ->get("/admin/companies/{$org->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Companies/Show')
                ->where('organization.id', $org->id)
                ->where('organization.name', 'Visible')
                ->has('metrics.users')
                ->has('users')
                ->has('activity'));
    }

    public function test_legacy_admin_organizations_url_redirects_to_companies(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/organizations')
            ->assertRedirect('/admin/companies');
    }

    public function test_pending_sections_render_the_coming_soon_page(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/subscriptions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ComingSoon')
                ->where('section.key', 'subscriptions')
                ->where('section.title', 'Suscripciones'));

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/no-existe')
            ->assertNotFound();
    }

    public function test_non_super_admin_cannot_access_platform_routes(): void
    {
        $org = Organization::factory()->create();
        $admin = User::factory()->create(['organization_id' => $org->id]);
        $admin->assignRole('Admin');

        foreach (['/admin', '/admin/companies', "/admin/companies/{$org->id}", '/admin/billing'] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }
    }
}
