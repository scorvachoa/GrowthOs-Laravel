<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\AiProviderRegistry;
use App\Services\AI\AiRequestContext;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiKeyRotationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);

        // Aísla los tests de las claves reales del .env.
        config(['services.gemini.api_keys' => []]);
    }

    public function test_it_uses_the_user_key_and_marks_it_as_used(): void
    {
        $credential = AiCredential::factory()->forUser($this->admin, 1)->create(['key_encrypted' => 'user-key']);

        Http::fake([
            '*' => Http::response($this->okResponse('guion generado')),
        ]);

        $result = $this->actingAs($this->admin)->resolveGemini()->generateContent('prompt');

        $this->assertSame('guion generado', $result);

        Http::assertSent(fn ($request) => $request->header('x-goog-api-key')[0] === 'user-key');

        $credential->refresh();
        $this->assertSame(AiCredential::STATUS_OK, $credential->last_status);
        $this->assertNotNull($credential->last_used_at);
        $this->assertNull($credential->last_error);
    }

    public function test_it_rotates_to_the_next_key_when_one_hits_the_rate_limit(): void
    {
        $first = AiCredential::factory()->forUser($this->admin, 1)->create(['key_encrypted' => 'rate-limited']);
        $second = AiCredential::factory()->forUser($this->admin, 2)->create(['key_encrypted' => 'healthy']);

        Http::fake(function ($request) {
            return $request->header('x-goog-api-key')[0] === 'rate-limited'
                ? Http::response(['error' => ['code' => 429]], 429)
                : Http::response($this->okResponse('desde la segunda'));
        });

        $result = $this->actingAs($this->admin)->resolveGemini()->generateContent('prompt');

        $this->assertSame('desde la segunda', $result);
        $this->assertSame(AiCredential::STATUS_RATE_LIMIT, $first->fresh()->last_status);
        $this->assertSame(AiCredential::STATUS_OK, $second->fresh()->last_status);
    }

    public function test_it_falls_back_to_the_company_key_when_the_user_key_fails(): void
    {
        $userCredential = AiCredential::factory()->forUser($this->admin, 1)->create(['key_encrypted' => 'user-broken']);
        $company = AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'company-key']);

        Http::fake(function ($request) {
            return $request->header('x-goog-api-key')[0] === 'user-broken'
                ? Http::response(['error' => ['code' => 500]], 500)
                : Http::response($this->okResponse('empresa'));
        });

        $result = $this->actingAs($this->admin)->resolveGemini()->generateContent('prompt');

        $this->assertSame('empresa', $result);
        $this->assertSame(AiCredential::STATUS_ERROR, $userCredential->fresh()->last_status);
        $this->assertSame(AiCredential::STATUS_OK, $company->fresh()->last_status);
    }

    public function test_it_uses_the_backup_model_when_the_chosen_one_is_retired(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'company-key']);

        config(['ai.providers.gemini.model' => 'gemini-2.5-flash']);

        Http::fake(function ($request) {
            if (str_contains($request->url(), '/models/gemini-2.5-flash:generateContent')) {
                return Http::response(['error' => ['code' => 404, 'message' => 'no longer available']], 404);
            }

            return Http::response($this->okResponse('desde el respaldo'));
        });

        $result = $this->actingAs($this->admin)->resolveGemini()->generateContent('prompt');

        $this->assertSame('desde el respaldo', $result);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/models/gemini-flash-lite-latest:generateContent'));
    }

    public function test_env_keys_are_ignored(): void
    {
        config(['services.gemini.api_keys' => ['legacy-env-key']]);

        Http::preventStrayRequests();

        $this->actingAs($this->admin);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No hay claves de Gemini configuradas');

        $this->resolveGemini()->generateContent('prompt');
    }

    public function test_it_ignores_keys_from_other_users(): void
    {
        $stranger = User::factory()->create(['organization_id' => $this->org->id]);
        AiCredential::factory()->forUser($stranger, 1)->create(['key_encrypted' => 'stranger-key']);

        Http::fake(['*' => Http::response($this->okResponse('x'))]);

        $this->actingAs($this->admin);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No hay claves de Gemini configuradas');

        Http::preventStrayRequests();
        $this->resolveGemini()->generateContent('prompt');
    }

    public function test_it_throws_a_clear_message_when_there_are_no_keys(): void
    {
        $this->actingAs($this->admin);

        try {
            $this->resolveGemini()->generateContent('prompt');
            $this->fail('Se esperaba RuntimeException por falta de claves.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('No hay claves de Gemini configuradas', $e->getMessage());
            $this->assertStringContainsString('Generador IA → Claves', $e->getMessage());
        }
    }

    public function test_the_organization_context_is_used_without_an_authenticated_user(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'cron-key']);

        Http::fake(['*' => Http::response($this->okResponse('cron'))]);

        $service = app(GeminiService::class)->forOrganization($this->org->id);

        $this->assertSame('cron', $service->generateContent('prompt'));
        Http::assertSent(fn ($request) => $request->header('x-goog-api-key')[0] === 'cron-key');
    }

    public function test_the_command_context_selects_the_company_key_without_touching_the_content_service(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'context-key']);

        Http::fake(['*' => Http::response($this->okResponse('contexto'))]);

        app(AiRequestContext::class)->set($this->org->id);

        $this->assertSame('contexto', app(GeminiService::class)->generateContent('prompt'));
        Http::assertSent(fn ($request) => $request->header('x-goog-api-key')[0] === 'context-key');
    }

    public function test_registry_exposes_future_providers_as_disabled(): void
    {
        $catalog = app(AiProviderRegistry::class)->catalog();

        $ids = array_column($catalog, 'id');
        $this->assertContains('gemini', $ids);
        $this->assertContains('openai', $ids);
        $this->assertContains('anthropic', $ids);

        $byId = array_column($catalog, null, 'id');
        $this->assertTrue($byId['gemini']['enabled']);
        $this->assertFalse($byId['openai']['enabled']);
        $this->assertFalse($byId['anthropic']['enabled']);

        $this->expectException(\InvalidArgumentException::class);
        app(AiProviderRegistry::class)->forProvider('unknown');
    }

    private function resolveGemini(): GeminiService
    {
        return app(GeminiService::class);
    }

    private function okResponse(string $text): array
    {
        return [
            'candidates' => [
                ['content' => ['parts' => [['text' => $text]]]],
            ],
        ];
    }
}
