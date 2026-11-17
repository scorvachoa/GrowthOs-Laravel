<?php

namespace Tests\Feature;

use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\AiRequestContext;
use App\Services\Integrations\IntegrationKeyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Jerarquía de credenciales de integraciones: usuario -> empresa -> .env,
 * más el contexto de consola y las credenciales de otra empresa.
 */
class IntegrationKeyResolverTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $user;

    private IntegrationKeyResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create();
        $this->user = User::factory()->create(['organization_id' => $this->org->id]);

        // Aísla los tests de las claves reales del entorno.
        config([
            'services.youtube.api_key' => null,
            'services.facebook.client_id' => null,
            'services.facebook.client_secret' => null,
            'services.elevenlabs.api_key' => null,
            'services.elevenlabs.voice_id' => null,
            'services.elevenlabs.model_id' => null,
            'services.deepl.api_key' => null,
        ]);

        $this->resolver = app(IntegrationKeyResolver::class);
    }

    public function test_the_company_credential_wins_over_the_env(): void
    {
        config(['services.youtube.api_key' => 'env-key']);

        IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'company-key',
        ])->create();

        $this->actingAs($this->user);

        $this->assertSame('company-key', $this->resolver->value('youtube', 'api_key'));
    }

    public function test_a_personal_key_wins_over_the_company_one(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'deepl', [
            'api_key' => 'company-deepl',
        ])->create();

        IntegrationCredential::factory()->forUser($this->user, 'deepl', [
            'api_key' => 'my-deepl',
        ])->create();

        $this->actingAs($this->user);

        $this->assertSame('my-deepl', $this->resolver->value('deepl', 'api_key'));

        $colleague = User::factory()->create(['organization_id' => $this->org->id]);

        $this->assertSame('company-deepl', $this->resolver->value('deepl', 'api_key', $colleague));
    }

    public function test_company_only_providers_ignore_personal_rows(): void
    {
        IntegrationCredential::factory()->forUser($this->user, 'youtube', [
            'api_key' => 'personal-youtube',
        ])->create();

        $this->actingAs($this->user);

        $this->assertNull($this->resolver->value('youtube', 'api_key'));
    }

    public function test_it_falls_back_to_the_env_and_then_to_the_default(): void
    {
        config(['services.elevenlabs.api_key' => 'env-eleven']);

        $this->actingAs($this->user);

        $this->assertSame('env-eleven', $this->resolver->value('elevenlabs', 'api_key'));
        // Sin clave ni voice_id configurados queda el valor por defecto del catálogo.
        $this->assertSame('21m00Tcm4TlvDq8ikWAM', $this->resolver->value('elevenlabs', 'voice_id'));
        $this->assertSame('eleven_multilingual_v2', $this->resolver->value('elevenlabs', 'model_id'));
        $this->assertNull($this->resolver->value('deepl', 'api_key'));
    }

    public function test_credentials_from_another_company_are_ignored(): void
    {
        $other = Organization::factory()->create();

        IntegrationCredential::factory()->forOrganization($other, 'youtube', [
            'api_key' => 'other-org-key',
        ])->create();

        $this->actingAs($this->user);

        $this->assertNull($this->resolver->value('youtube', 'api_key'));
    }

    public function test_flush_makes_the_next_read_see_the_new_value(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'first',
        ])->create();

        $this->actingAs($this->user);

        $this->assertSame('first', $this->resolver->value('youtube', 'api_key'));

        $row = IntegrationCredential::query()->withoutGlobalScope('organization')->firstOrFail();
        $row->update(['credentials' => ['api_key' => 'second']]);

        $this->assertSame('first', $this->resolver->value('youtube', 'api_key'));

        $this->resolver->flush();

        $this->assertSame('second', $this->resolver->value('youtube', 'api_key'));
    }

    public function test_the_console_context_selects_the_company_credentials(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'console-key',
        ])->create();

        app(AiRequestContext::class)->set($this->org->id);

        $this->assertSame('console-key', $this->resolver->value('youtube', 'api_key'));
    }

    public function test_sources_report_where_each_field_comes_from(): void
    {
        config(['services.elevenlabs.api_key' => 'env-eleven']);

        IntegrationCredential::factory()->forOrganization($this->org, 'elevenlabs', [
            'voice_id' => 'company-voice',
        ])->create();

        IntegrationCredential::factory()->forUser($this->user, 'elevenlabs', [
            'api_key' => 'my-eleven',
        ])->create();

        $this->actingAs($this->user);

        $this->assertSame([
            'api_key' => 'user',
            'voice_id' => 'company',
            'model_id' => 'default',
        ], $this->resolver->sourcesFor('elevenlabs'));
    }

    public function test_the_credentials_are_stored_encrypted(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'deepl', [
            'api_key' => 'super-secret-deepl',
        ])->create();

        $raw = DB::table('integration_credentials')->value('credentials');

        $this->assertStringNotContainsString('super-secret-deepl', (string) $raw);
        $this->assertSame('super-secret-deepl', IntegrationCredential::query()->first()->value('api_key'));
    }
}
