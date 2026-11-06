<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\PlatformSettings;
use App\Models\User;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'platform_name' => 'GrowthOS',
            'support_email' => 'soporte@growthos.test',
            'default_trial_days' => 0,
            'quota_mode' => null,
            'safety_ceiling' => null,
        ], $overrides);
    }

    public function test_non_super_admin_cannot_access_or_update_settings(): void
    {
        $org = Organization::factory()->create();
        $admin = User::factory()->create(['organization_id' => $org->id]);
        $admin->assignRole('Admin');

        $this->actingAs($admin)->get('/admin/settings')->assertForbidden();
        $this->actingAs($admin)->put('/admin/settings', $this->payload())->assertForbidden();

        $this->assertSame('GrowthOS', PlatformSettings::current()->platform_name);
    }

    public function test_index_renders_settings_and_effective_quota_values(): void
    {
        config([
            'quotas.mode' => 'observe',
            'quotas.safety_ceiling' => 4321,
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings')
                ->where('platform_mode', true)
                ->where('settings.platform_name', 'GrowthOS')
                ->where('settings.default_trial_days', 0)
                ->where('settings.quota_mode', null)
                ->where('settings.safety_ceiling', null)
                // Sin override, el modo y el techo heredan config/quotas.php.
                ->where('effective.quota_mode', 'observe')
                ->where('effective.quota_mode_inherited', true)
                ->where('effective.safety_ceiling', 4321)
                ->where('effective.safety_ceiling_inherited', true)
                ->has('quotaModes', 2)
                ->has('eventLimits', 12));
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', [
                'platform_name' => '',
                'support_email' => 'no-es-un-email',
                'default_trial_days' => -5,
                'quota_mode' => 'inventado',
                'safety_ceiling' => 0,
            ])
            ->assertSessionHasErrors([
                'platform_name',
                'support_email',
                'default_trial_days',
                'quota_mode',
                'safety_ceiling',
            ]);

        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', $this->payload(['default_trial_days' => PlatformSettings::MAX_TRIAL_DAYS + 1]))
            ->assertSessionHasErrors('default_trial_days');
    }

    public function test_update_persists_and_logs_the_change(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', $this->payload([
                'platform_name' => 'GrowthOS Cloud',
                'support_email' => 'ayuda@growthos.test',
                'default_trial_days' => 14,
                'quota_mode' => 'enforce',
                'safety_ceiling' => 5000,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $settings = PlatformSettings::current();

        $this->assertSame('GrowthOS Cloud', $settings->platform_name);
        $this->assertSame('ayuda@growthos.test', $settings->support_email);
        $this->assertSame(14, $settings->default_trial_days);
        $this->assertSame('enforce', $settings->quota_mode);
        $this->assertSame(5000, $settings->safety_ceiling);

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'admin')
                ->where('description', 'admin.platform.settings_updated')
                ->exists()
        );
    }

    public function test_saving_without_changes_does_not_log(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', $this->payload(['support_email' => null]))
            ->assertRedirect()
            ->assertSessionHas('info');

        $this->assertSame(0, Activity::query()
            ->where('description', 'admin.platform.settings_updated')
            ->count());
    }

    public function test_quota_service_honors_the_platform_override_and_falls_back(): void
    {
        config([
            'quotas.mode' => 'observe',
            'quotas.safety_ceiling' => 9000,
        ]);

        $quota = app(QuotaService::class);

        $this->assertSame('observe', $quota->mode());
        $this->assertSame(9000, $quota->safetyCeiling());

        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', $this->payload([
                'quota_mode' => 'enforce',
                'safety_ceiling' => 50,
            ]));

        // El override de plataforma gana sobre la configuración del entorno.
        $this->assertSame('enforce', $quota->mode());
        $this->assertTrue($quota->isEnforcing());
        $this->assertSame(50, $quota->safetyCeiling());

        // Volver a vacío restaura la herencia de config/quotas.php.
        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', $this->payload([
                'quota_mode' => null,
                'safety_ceiling' => null,
            ]));

        $this->assertSame('observe', $quota->mode());
        $this->assertSame(9000, $quota->safetyCeiling());
    }

    public function test_default_trial_days_creates_new_companies_in_trial(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', $this->payload(['default_trial_days' => 14]));

        $this->actingAs($this->makeSuperAdmin())
            ->post('/company', ['name' => 'Empresa Trial', 'primary_color' => '#123456'])
            ->assertRedirect();

        $org = Organization::where('name', 'Empresa Trial')->firstOrFail();

        $this->assertSame(Organization::STATUS_TRIAL, $org->status);
        $this->assertSame(
            now()->addDays(14)->toDateString(),
            $org->trial_ends_at?->toDateString()
        );
        // El trial cubre el día completo para que no venza al instante.
        $this->assertSame('23:59:59', $org->trial_ends_at?->format('H:i:s'));
    }

    public function test_zero_trial_days_creates_companies_as_active(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->post('/company', ['name' => 'Empresa Activa', 'primary_color' => '#123456'])
            ->assertRedirect();

        $org = Organization::where('name', 'Empresa Activa')->firstOrFail();

        $this->assertSame(Organization::STATUS_ACTIVE, $org->status);
        $this->assertNull($org->trial_ends_at);
    }

    public function test_platform_identity_is_shared_with_inertia(): void
    {
        $this->actingAs($this->makeSuperAdmin())
            ->put('/admin/settings', $this->payload([
                'platform_name' => 'Mi SaaS',
                'support_email' => 'ayuda@mi-saas.test',
            ]));

        $this->actingAs($this->makeSuperAdmin())
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('platform.name', 'Mi SaaS')
                ->where('platform.support_email', 'ayuda@mi-saas.test'));
    }
}
