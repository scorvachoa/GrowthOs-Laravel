<?php

namespace Tests\Feature;

use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\DeepLService;
use App\Services\AI\ElevenLabsService;
use App\Services\Integrations\IntegrationKeyResolver;
use App\Services\YouTube\YouTubeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Los servicios externos deben leer primero las credenciales del panel y, si
 * no hay, caer al .env. Nada de esto puede requerir tocar el archivo .env.
 */
class IntegrationServicesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');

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

    public function test_youtube_uses_the_company_key_from_the_panel(): void
    {
        $this->actingAs($this->admin);

        $this->assertFalse(app(YouTubeService::class)->available());

        IntegrationCredential::factory()->forOrganization($this->org, 'youtube', [
            'api_key' => 'company-youtube',
        ])->create();

        app(IntegrationKeyResolver::class)->flush();

        $this->assertTrue(app(YouTubeService::class)->available());
    }

    public function test_facebook_exchanges_the_token_with_the_company_app_credentials(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'facebook', [
            'app_id' => '990011',
            'app_secret' => 'panel-app-secret',
        ])->create();

        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth/access_token')) {
                return Http::response(['access_token' => 'LLT', 'expires_in' => 5184000]);
            }

            if (str_contains($request->url(), 'me/accounts')) {
                return Http::response(['data' => [[
                    'id' => '123',
                    'name' => 'Página',
                    'picture' => ['data' => ['url' => 'https://graph.facebook.com/123/picture']],
                    'access_token' => 'PAGE-TOKEN',
                ]]]);
            }

            return Http::response([
                'id' => '123',
                'name' => 'Página',
                'picture' => ['data' => ['url' => 'https://graph.facebook.com/123/picture']],
            ]);
        });

        $this->actingAs($this->admin)
            ->post('/company/facebook/connect', ['access_token' => 'SHORT-USER'])
            ->assertRedirect()
            ->assertSessionHas('success');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth/access_token')
            && str_contains($request->url(), 'client_id=990011')
            && str_contains($request->url(), 'client_secret=panel-app-secret'));
    }

    public function test_elevenlabs_uses_the_personal_key_and_the_company_voice(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'elevenlabs', [
            'voice_id' => 'company-voice',
            'model_id' => 'eleven_turbo_v2',
        ])->create();

        IntegrationCredential::factory()->forUser($this->admin, 'elevenlabs', [
            'api_key' => 'my-eleven-key',
        ])->create();

        Http::fake(['*' => Http::response('audio-bytes', 200)]);

        $this->actingAs($this->admin);

        $response = app(ElevenLabsService::class)->generateAudio('hola mundo');

        $this->assertSame('audio-bytes', $response->body());

        Http::assertSent(fn ($request) => $request->header('xi-api-key')[0] === 'my-eleven-key'
            && str_contains($request->url(), '/company-voice')
            && $request['model_id'] === 'eleven_turbo_v2');
    }

    public function test_elevenlabs_fails_with_an_actionable_message_when_unconfigured(): void
    {
        $this->actingAs($this->admin);

        $this->expectExceptionMessage('Claves de API');

        app(ElevenLabsService::class)->generateAudio('hola');
    }

    public function test_deepl_uses_the_panel_key_and_the_free_endpoint_for_fx_keys(): void
    {
        IntegrationCredential::factory()->forOrganization($this->org, 'deepl', [
            'api_key' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee:fx',
        ])->create();

        Http::fake(['*' => Http::response(['translations' => [['text' => 'hello']]])]);

        $this->actingAs($this->admin);

        $translated = app(DeepLService::class)->translate(['hola'], 'en');

        $this->assertSame(['hello'], $translated);

        Http::assertSent(fn ($request) => $request->header('Authorization')[0] === 'DeepL-Auth-Key aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee:fx'
            && str_contains($request->url(), 'api-free.deepl.com'));
    }

    public function test_the_env_is_still_the_fallback_for_services(): void
    {
        config(['services.deepl.api_key' => 'env-deepl-key']);

        Http::fake(['*' => Http::response(['translations' => [['text' => 'hello']]])]);

        $this->actingAs($this->admin);

        app(DeepLService::class)->translate(['hola'], 'en');

        Http::assertSent(fn ($request) => $request->header('Authorization')[0] === 'DeepL-Auth-Key env-deepl-key');
    }
}
