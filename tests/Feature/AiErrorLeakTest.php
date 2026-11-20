<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\GeneratedVideo;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\AIContentService;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regresión de Fase 1: los errores del proveedor de IA se loguean completos
 * pero NUNCA llegan al cliente (antes el body de Gemini viajaba en el mensaje
 * de la excepción y acababa en la respuesta HTTP).
 */
class AiErrorLeakTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');
    }

    public function test_gemini_exception_does_not_include_the_api_response_body(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'test-key']);

        Http::fake([
            '*' => Http::response([
                'error' => [
                    'code' => 500,
                    'message' => 'SECRET_BODY sk-live-abc123 project-42',
                ],
            ], 500),
        ]);

        try {
            app(GeminiService::class)->generateContent('prompt de prueba');
            $this->fail('Se esperaba una RuntimeException del servicio de Gemini.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('SECRET_BODY', $e->getMessage());
            $this->assertStringNotContainsString('sk-live-abc123', $e->getMessage());
            $this->assertStringNotContainsString('project-42', $e->getMessage());
        }
    }

    public function test_generate_endpoint_returns_a_generic_message_when_the_service_fails(): void
    {
        $this->mock(AIContentService::class, function ($mock) {
            $mock->shouldReceive('generateScript')
                ->andThrow(new \RuntimeException('Gemini API error (500): SECRET_BODY sk-live-abc123'));
        });

        $response = $this->actingAs($this->admin)
            ->postJson('/ai/generate', ['idea' => 'Una idea de prueba']);

        $response->assertStatus(500)
            ->assertJson(['message' => 'Error al generar el guion. Verifica la conexion con Gemini.']);

        $this->assertStringNotContainsString('SECRET_BODY', $response->getContent());
        $this->assertStringNotContainsString('sk-live-abc123', $response->getContent());

        $this->assertDatabaseHas('generated_videos', [
            'user_id' => $this->admin->id,
            'status' => GeneratedVideo::STATUS_FAILED,
        ]);
    }
}
