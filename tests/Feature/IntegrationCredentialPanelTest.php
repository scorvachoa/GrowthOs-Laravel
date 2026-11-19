<?php

namespace Tests\Feature;

use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\Integrations\IntegrationKeyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Credenciales de integraciones externas.
 *
 * YouTube y Facebook/Instagram se administran en empresa → Conexiones
 * sociales (/company) y ElevenLabs/DeepL en /settings/keys. Cubre permisos por
 * proveedor, cifrado, que los secretos no salgan del servidor, el upsert que
 * conserva campos vacíos y las pruebas contra el proveedor.
 */
class IntegrationCredentialPanelTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

    private User $youtubeOnly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');

        $this->employee = User::factory()->create(['organization_id' => $this->org->id]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo('generate ai');

        $this->youtubeOnly = User::factory()->create(['organization_id' => $this->org->id]);
        $this->youtubeOnly->assignRole('Employee');
        $this->youtubeOnly->givePermissionTo(['configure youtube', 'view empresa']);

        config([
            'services.youtube.api_key' => null,
            'services.facebook.client_id' => null,
            'services.facebook.client_secret' => null,
            'services.elevenlabs.api_key' => null,
            'services.elevenlabs.voice_id' => null,
            'services.elevenlabs.model_id' => null,
            'services.deepl.api_key' => null,
        ]);
    }

    public function test_the_keys_panel_lists_only_the_ai_providers_without_leaking_secrets(): void
    {
        $key = 'xi-company-key-1234567890abcdef';

        IntegrationCredential::factory()->forOrganization($this->org, 'elevenlabs', [
            'api_key' => $key,
        ])->create();

        $this->actingAs($this->admin)
            ->get('/settings/keys')
            ->assertOk()
            ->assertDontSee($key)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Keys')
                ->has('integrations', 2)
                ->where('integrations.0.id', 'elevenlabs')
                ->where('integrations.0.can_manage_company', true)
                ->where('integrations.0.company.fields.0.name', 'api_key')
                ->where('integrations.0.company.fields.0.secret', true)
                ->where('integrations.0.company.fields.0.value', null)
                ->where('integrations.0.company.fields.0.hint', IntegrationCredential::hintFor($key))
                ->where('integrations.0.company.fields.0.source', 'company')
                ->has('integrations.0.company.id')
                ->where('integrations.1.id', 'deepl'));
    }

    public function test_the_company_page_lists_the_social_integrations_without_leaking_secrets(): void
    {
        $key = 'AIzaSyCompanyKey1234567890abcdefghij';

        IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => $key,
        ])->create();

        $this->actingAs($this->admin)
            ->get('/company')
            ->assertOk()
            ->assertDontSee($key)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Company/Index')
                ->has('social_integrations', 2)
                ->where('social_integrations.0.id', 'youtube')
                ->where('social_integrations.0.can_manage_company', true)
                ->where('social_integrations.0.can_manage_own', false)
                ->where('social_integrations.0.own', null)
                ->where('social_integrations.0.company.fields.0.name', 'api_key')
                ->where('social_integrations.0.company.fields.0.secret', true)
                ->where('social_integrations.0.company.fields.0.value', null)
                ->where('social_integrations.0.company.fields.0.hint', IntegrationCredential::hintFor($key))
                ->where('social_integrations.0.company.fields.0.source', 'company')
                ->has('social_integrations.0.company.id')
                ->where('social_integrations.1.id', 'facebook'));
    }

    public function test_integrations_ready_is_false_without_any_credentials(): void
    {
        $this->actingAs($this->admin)
            ->get('/company')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Company/Index')
                ->where('integrations_ready.youtube', false)
                ->where('integrations_ready.facebook', false));
    }

    public function test_integrations_ready_uses_the_company_credentials(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'AIzaSyReadyYoutubeKey1234567890abcd',
        ])->create();

        IntegrationCredential::factory()->forOrganization($this->org, 'facebook', [
            'app_id' => '1234567890',
            'app_secret' => 'app-secret-1234567890',
        ])->create();

        $this->actingAs($this->admin)
            ->get('/company')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('integrations_ready.youtube', true)
                ->where('integrations_ready.facebook', true));
    }

    public function test_integrations_ready_falls_back_to_the_env_values(): void
    {
        config([
            'services.youtube.api_key' => 'AIzaSyEnvYoutubeKey1234567890abcdef',
            'services.facebook.client_id' => '9876543210',
            'services.facebook.client_secret' => 'env-secret-0987654321',
        ]);

        $this->actingAs($this->admin)
            ->get('/company')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('integrations_ready.youtube', true)
                ->where('integrations_ready.facebook', true));
    }

    public function test_facebook_readiness_requires_both_the_app_id_and_the_secret(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'facebook', [
            'app_id' => '1234567890',
        ])->create();

        $this->actingAs($this->admin)
            ->get('/company')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('integrations_ready.youtube', false)
                ->where('integrations_ready.facebook', false));
    }

    public function test_integrations_ready_is_false_in_platform_mode(): void
    {
        $superAdmin = User::factory()->create(['organization_id' => null]);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($superAdmin)
            ->get('/company')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Company/Index')
                ->where('integrations_ready.youtube', false)
                ->where('integrations_ready.facebook', false));
    }

    public function test_an_employee_sees_personal_providers_and_inherits_the_company_value(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'elevenlabs', [
            'voice_id' => 'company-voice',
        ])->create();

        IntegrationCredential::factory()->forUser($this->employee, 'elevenlabs', [
            'api_key' => 'my-personal-key-1234567890',
        ])->create();

        $this->actingAs($this->employee)
            ->get('/settings/keys')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('integrations.0.id', 'elevenlabs')
                ->where('integrations.0.can_manage_company', false)
                ->where('integrations.0.company', null)
                ->where('integrations.0.own.fields.0.name', 'api_key')
                ->where('integrations.0.own.fields.0.source', 'user')
                ->where('integrations.0.own.fields.0.hint', 'my-p…7890')
                ->where('integrations.0.own.fields.1.name', 'voice_id')
                ->where('integrations.0.own.fields.1.value', 'company-voice')
                ->where('integrations.0.own.fields.1.source', 'company')
                ->where('integrations.0.own.fields.2.name', 'model_id')
                ->where('integrations.0.own.fields.2.source', 'default'));
    }

    public function test_an_admin_can_store_social_credentials_encrypted(): void
    {
        $key = 'AIzaSyPanelKey1234567890abcdefghij';

        $this->actingAs($this->admin)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'youtube',
                'api_key' => $key,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential = IntegrationCredential::query()->withoutGlobalScope('organization')->firstOrFail();

        $this->assertSame(IntegrationCredential::OWNER_ORGANIZATION, $credential->owner_type);
        $this->assertSame(0, (int) $credential->owner_id);
        $this->assertSame($this->org->id, (int) $credential->organization_id);
        $this->assertSame($key, $credential->value('api_key'));

        $raw = DB::table('integration_credentials')->where('id', $credential->id)->value('credentials');
        $this->assertStringNotContainsString($key, (string) $raw);

        $logged = DB::table('activity_log')->pluck('properties')->implode(' ');
        $this->assertStringNotContainsString($key, $logged);
        $this->assertStringContainsString('youtube', $logged);
    }

    public function test_an_employee_cannot_manage_social_credentials(): void
    {
        $this->actingAs($this->employee)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'youtube',
                'api_key' => 'AIzaSyNotAllowed1234567890abcdefgh',
            ])
            ->assertForbidden();

        $this->assertSame(0, IntegrationCredential::query()->withoutGlobalScope('organization')->count());
    }

    public function test_personal_credentials_require_the_generate_ai_permission(): void
    {
        $plainEmployee = User::factory()->create(['organization_id' => $this->org->id]);
        $plainEmployee->assignRole('Employee');

        $this->actingAs($plainEmployee)
            ->post('/settings/keys/integrations', [
                'scope' => 'user',
                'provider' => 'deepl',
                'api_key' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee:fx',
            ])
            ->assertForbidden();

        $this->actingAs($this->employee)
            ->post('/settings/keys/integrations', [
                'scope' => 'user',
                'provider' => 'deepl',
                'api_key' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee:fx',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential = IntegrationCredential::query()->withoutGlobalScope('organization')->firstOrFail();

        $this->assertSame(IntegrationCredential::OWNER_USER, $credential->owner_type);
        $this->assertSame($this->employee->id, (int) $credential->owner_id);
    }

    public function test_company_only_providers_reject_the_personal_scope(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/social/credentials', [
                'scope' => 'user',
                'provider' => 'youtube',
                'api_key' => 'AIzaSyPersonal1234567890abcdefghij',
            ])
            ->assertForbidden();
    }

    public function test_configure_youtube_can_manage_the_youtube_company_credential_only(): void
    {
        $this->actingAs($this->youtubeOnly)
            ->get('/company')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('social_integrations.0.id', 'youtube')
                ->where('social_integrations.0.can_manage_company', true)
                ->where('social_integrations.1.id', 'facebook')
                ->where('social_integrations.1.can_manage_company', false));

        $this->actingAs($this->youtubeOnly)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'youtube',
                'api_key' => 'AIzaSyConfigureOnly1234567890abcdef',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->youtubeOnly)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'facebook',
                'app_id' => '1234567890',
                'app_secret' => 'app-secret-1234567890',
            ])
            ->assertForbidden();
    }

    public function test_updating_keeps_the_fields_left_blank(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'facebook',
                'app_id' => '1234567890',
                'app_secret' => 'old-app-secret-123456',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'facebook',
                'app_id' => '',
                'app_secret' => 'new-app-secret-123456',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential = IntegrationCredential::query()->withoutGlobalScope('organization')->firstOrFail();

        $this->assertSame('1234567890', $credential->value('app_id'));
        $this->assertSame('new-app-secret-123456', $credential->value('app_secret'));
        $this->assertSame(1, IntegrationCredential::query()->withoutGlobalScope('organization')->count());
    }

    public function test_a_personal_credential_can_omit_fields_that_the_company_already_provides(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'elevenlabs', [
            'voice_id' => 'company-voice',
        ])->create();

        $this->actingAs($this->employee)
            ->post('/settings/keys/integrations', [
                'scope' => 'user',
                'provider' => 'elevenlabs',
                'api_key' => 'xi-personal-key-1234567890',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $personal = IntegrationCredential::query()
            ->withoutGlobalScope('organization')
            ->where('owner_type', IntegrationCredential::OWNER_USER)
            ->firstOrFail();

        $this->assertNull($personal->value('voice_id'));

        app(IntegrationKeyResolver::class)->flush();

        $this->assertSame('company-voice', app(IntegrationKeyResolver::class)->value('elevenlabs', 'voice_id'));
    }

    public function test_the_required_fields_are_enforced_on_creation(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'facebook',
                'app_id' => '1234567890',
            ])
            ->assertSessionHasErrors('app_secret');

        $this->assertSame(0, IntegrationCredential::query()->withoutGlobalScope('organization')->count());
    }

    public function test_the_prefix_is_validated(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'youtube',
                'api_key' => 'wrong-prefix-key-1234567890abcdef',
            ])
            ->assertSessionHasErrors('api_key');

        $this->assertSame(0, IntegrationCredential::query()->withoutGlobalScope('organization')->count());
    }

    public function test_a_super_admin_without_an_active_company_can_save_for_the_requested_company(): void
    {
        $superAdmin = User::factory()->create(['organization_id' => null]);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($superAdmin)
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'youtube',
                'organization_id' => $this->org->id,
                'api_key' => 'AIzaSySuperAdmin1234567890abcdefgh',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential = IntegrationCredential::query()->withoutGlobalScope('organization')->firstOrFail();

        $this->assertSame($this->org->id, (int) $credential->organization_id);
    }

    public function test_a_super_admin_with_another_active_company_cannot_write_for_a_different_one(): void
    {
        $otherOrg = Organization::factory()->create();

        $superAdmin = User::factory()->create(['organization_id' => null]);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($superAdmin)
            ->withSession(['active_company_id' => $otherOrg->id])
            ->post('/company/social/credentials', [
                'scope' => 'company',
                'provider' => 'youtube',
                'organization_id' => $this->org->id,
                'api_key' => 'AIzaSySuperAdmin1234567890abcdefgh',
            ])
            ->assertForbidden();

        $this->assertSame(0, IntegrationCredential::query()->withoutGlobalScope('organization')->count());
    }

    public function test_testing_valid_credentials_marks_them_ok(): void
    {
        $credential = IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'AIzaSyGoodKey1234567890abcdefghijk',
        ])->create();

        Http::fake(['*' => Http::response(['items' => [['id' => 'dQw4w9WgXcQ']]])]);

        $this->actingAs($this->admin)
            ->post("/company/social/credentials/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential->refresh();
        $this->assertSame(IntegrationCredential::STATUS_OK, $credential->last_status);
        $this->assertNull($credential->last_error);
        $this->assertNotNull($credential->last_checked_at);
    }

    public function test_testing_invalid_credentials_marks_them_invalid(): void
    {
        $credential = IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'AIzaSyBrokenKey1234567890abcdefghij',
        ])->create();

        Http::fake(['*' => Http::response([
            'error' => ['code' => 400, 'message' => 'API key not valid.'],
        ], 400)]);

        $this->actingAs($this->admin)
            ->post("/company/social/credentials/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('error');

        $credential->refresh();
        $this->assertSame(IntegrationCredential::STATUS_INVALID, $credential->last_status);
        $this->assertStringContainsString('API key not valid', (string) $credential->last_error);
    }

    public function test_a_rate_limited_credential_is_marked_as_such(): void
    {
        $credential = IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'AIzaSyRateLimited1234567890abcdefg',
        ])->create();

        Http::fake(['*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429)]);

        $this->actingAs($this->admin)
            ->post("/company/social/credentials/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(IntegrationCredential::STATUS_RATE_LIMIT, $credential->fresh()->last_status);
    }

    public function test_testing_a_foreign_credential_is_out_of_reach(): void
    {
        $otherOrg = Organization::factory()->create();
        $foreign = IntegrationCredential::factory()->forOrganization($otherOrg, 'youtube')->create();

        Http::preventStrayRequests();

        $this->actingAs($this->admin)
            ->post("/company/social/credentials/{$foreign->id}/test")
            ->assertNotFound();
    }

    public function test_a_user_cannot_delete_another_users_personal_credential(): void
    {
        $colleague = User::factory()->create(['organization_id' => $this->org->id]);
        $colleague->assignRole('Employee');
        $colleague->givePermissionTo('generate ai');

        $theirs = IntegrationCredential::factory()->forUser($colleague, 'deepl')->create();

        $this->assertNotNull($theirs->fresh());

        $this->actingAs($this->employee)
            ->delete("/settings/keys/integrations/{$theirs->id}")
            ->assertForbidden();

        $this->assertNotNull($theirs->fresh());
    }

    public function test_the_owner_can_delete_their_own_credential(): void
    {
        $mine = IntegrationCredential::factory()->forOrganization($this->org, 'youtube')->create();

        $this->actingAs($this->admin)
            ->delete("/company/social/credentials/{$mine->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($mine->fresh());
    }
}
