<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Modelo de IA por empresa (/settings/keys → tarjeta de Gemini): catálogo,
 * guardado, permisos y uso del modelo en la llamada real a Gemini.
 */
class AiModelSelectionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        config([
            'services.gemini.api_keys' => [],
            'ai.providers.gemini.model' => 'gemini-2.5-flash',
        ]);

        $this->org = Organization::factory()->create();

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');

        $this->employee = User::factory()->create(['organization_id' => $this->org->id]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo('generate ai');
    }

    public function test_the_panel_exposes_the_model_catalog_and_the_company_model(): void
    {
        $this->org->update(['ai_models' => ['gemini' => 'gemini-2.5-pro']]);

        $this->actingAs($this->admin)
            ->get('/settings/keys')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Keys')
                ->where('ai.providers.0.id', 'gemini')
                ->where('ai.providers.0.model', 'gemini-2.5-pro')
                ->where('ai.providers.0.can_edit_model', true)
                ->where('ai.providers.0.models.0.value', 'gemini-3.8-flash')
                ->where('ai.providers.0.models.1.value', 'gemini-flash-latest')
                ->where('ai.providers.0.models.3.value', 'gemini-3.1-pro-preview')
                ->where('ai.providers.0.models.5.value', 'gemini-2.5-flash'));
    }

    public function test_an_employee_sees_the_company_model_but_cannot_edit_it(): void
    {
        $this->org->update(['ai_models' => ['gemini' => 'gemini-2.5-pro']]);

        $this->actingAs($this->employee)
            ->get('/settings/keys')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ai.providers.0.model', 'gemini-2.5-pro')
                ->where('ai.providers.0.company_model', 'gemini-2.5-pro')
                ->where('ai.providers.0.personal_model', null)
                ->where('ai.providers.0.can_edit_model', false)
                ->where('ai.providers.0.can_edit_personal_model', true));
    }

    public function test_an_employee_with_generate_ai_can_save_a_personal_model(): void
    {
        $this->org->update(['ai_models' => ['gemini' => 'gemini-2.5-pro']]);

        $this->actingAs($this->employee)
            ->put('/settings/keys/ai-model', [
                'provider' => 'gemini',
                'model' => 'gemini-2.5-flash-lite',
                'scope' => 'user',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('gemini-2.5-flash-lite', $this->employee->fresh()->settings['ai_models']['gemini']);

        // El modelo de la empresa no cambia.
        $this->assertSame('gemini-2.5-pro', $this->org->fresh()->ai_models['gemini']);

        $this->actingAs($this->employee->fresh())
            ->get('/settings/keys')
            ->assertInertia(fn (Assert $page) => $page
                ->where('ai.providers.0.model', 'gemini-2.5-flash-lite')
                ->where('ai.providers.0.personal_model', 'gemini-2.5-flash-lite')
                ->where('ai.providers.0.company_model', 'gemini-2.5-pro'));
    }

    public function test_a_personal_model_can_be_cleared_to_inherit_the_company_one(): void
    {
        $this->employee->settings = ['ai_models' => ['gemini' => 'gemini-2.5-pro']];
        $this->employee->save();

        $this->actingAs($this->employee)
            ->put('/settings/keys/ai-model', [
                'provider' => 'gemini',
                'model' => '',
                'scope' => 'user',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertArrayNotHasKey('ai_models', $this->employee->fresh()->settings ?? []);
    }

    public function test_a_personal_model_outside_the_catalog_is_rejected(): void
    {
        $this->actingAs($this->employee)
            ->put('/settings/keys/ai-model', [
                'provider' => 'gemini',
                'model' => 'gpt-4o',
                'scope' => 'user',
            ])
            ->assertSessionHasErrors('model');

        $this->assertArrayNotHasKey('ai_models', $this->employee->fresh()->settings ?? []);
    }

    public function test_an_employee_cannot_save_the_company_model_even_with_the_user_scope(): void
    {
        $this->actingAs($this->employee)
            ->put('/settings/keys/ai-model', [
                'provider' => 'gemini',
                'model' => 'gemini-2.5-pro',
                'scope' => 'company',
            ])
            ->assertForbidden();
    }

    public function test_an_admin_can_save_the_company_model(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/keys/ai-model', [
                'provider' => 'gemini',
                'model' => 'gemini-2.5-pro',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('gemini-2.5-pro', $this->org->fresh()->ai_models['gemini']);
    }

    public function test_a_model_outside_the_catalog_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/keys/ai-model', [
                'provider' => 'gemini',
                'model' => 'gpt-4o',
            ])
            ->assertSessionHasErrors('model');

        $this->assertNull($this->org->fresh()->ai_models);
    }

    public function test_a_provider_without_catalog_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->put('/settings/keys/ai-model', [
                'provider' => 'openai',
                'model' => 'gpt-4o-mini',
            ])
            ->assertSessionHasErrors('provider');

        $this->assertNull($this->org->fresh()->ai_models);
    }

    public function test_a_user_without_the_company_permission_cannot_change_the_model(): void
    {
        $this->actingAs($this->employee)
            ->put('/settings/keys/ai-model', [
                'provider' => 'gemini',
                'model' => 'gemini-2.5-pro',
            ])
            ->assertForbidden();

        $this->assertNull($this->org->fresh()->ai_models);
    }

    public function test_generation_uses_the_company_model_and_falls_back_to_the_default(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create([
            'key_encrypted' => 'company-key',
            'created_by' => $this->admin->id,
        ]);

        Http::fake(['*' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => 'ok']]]],
            ],
        ])]);

        $this->actingAs($this->admin);

        app(GeminiService::class)->generateContent('prompt');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/models/gemini-2.5-flash:generateContent'));

        $this->org->update(['ai_models' => ['gemini' => 'gemini-2.5-pro']]);

        app(GeminiService::class)->generateContent('prompt');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/models/gemini-2.5-pro:generateContent'));
    }

    public function test_generation_prefers_the_personal_model_over_the_company_one(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create([
            'key_encrypted' => 'company-key',
            'created_by' => $this->admin->id,
        ]);

        $this->org->update(['ai_models' => ['gemini' => 'gemini-2.5-pro']]);
        $this->employee->settings = ['ai_models' => ['gemini' => 'gemini-2.5-flash-lite']];
        $this->employee->save();

        Http::fake(['*' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => 'ok']]]],
            ],
        ])]);

        $this->actingAs($this->employee->fresh());

        app(GeminiService::class)->generateContent('prompt');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/models/gemini-2.5-flash-lite:generateContent'));
    }

    public function test_generation_ignores_the_personal_model_in_console_context(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create([
            'key_encrypted' => 'company-key',
            'created_by' => $this->admin->id,
        ]);

        $this->org->update(['ai_models' => ['gemini' => 'gemini-2.5-pro']]);
        $this->employee->settings = ['ai_models' => ['gemini' => 'gemini-2.5-flash-lite']];
        $this->employee->save();

        Http::fake(['*' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => 'ok']]]],
            ],
        ])]);

        $this->actingAs($this->employee->fresh());

        app(GeminiService::class)->forOrganization($this->org->id)->generateContent('prompt');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/models/gemini-2.5-pro:generateContent'));
    }
}
