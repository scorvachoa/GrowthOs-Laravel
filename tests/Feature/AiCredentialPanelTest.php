<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * CRUD del panel de claves de IA (/settings/keys): claves personales y de la
 * empresa, permisos, límite de huecos y que el secreto nunca salga del servidor.
 */
class AiCredentialPanelTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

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

        // Aísla los tests de las claves reales del .env.
        config(['services.gemini.api_keys' => []]);
    }

    public function test_the_page_lists_only_my_keys_and_hides_company_keys_from_employees(): void
    {
        AiCredential::factory()->forUser($this->admin, 1)->create(['label' => 'Mía']);
        AiCredential::factory()->forOrganization($this->org, 1)->create(['label' => 'De la empresa']);

        $this->actingAs($this->admin)
            ->get('/settings/keys')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Keys')
                ->where('ai.can_create_own', true)
                ->where('ai.can_manage_company', true)
                ->has('ai.my_keys', 1)
                ->where('ai.my_keys.0.label', 'Mía')
                ->has('ai.company_keys', 1)
                ->where('ai.company_keys.0.label', 'De la empresa')
                ->has('ai.providers', 3)
                ->where('ai.max_slots', 2));

        $this->actingAs($this->employee)
            ->get('/settings/keys')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Keys')
                ->where('ai.can_create_own', true)
                ->where('ai.can_manage_company', false)
                ->has('ai.my_keys', 0)
                ->has('ai.company_keys', 0));
    }

    public function test_the_legacy_ai_keys_url_redirects_to_the_unified_panel(): void
    {
        $this->actingAs($this->admin)
            ->get('/ai/keys')
            ->assertRedirect('/settings/keys');
    }

    public function test_disabled_providers_do_not_advertise_an_env_fallback(): void
    {
        config([
            'services.gemini.api_keys' => ['AIzaSyEnvFallback1234567890abcdefgh'],
            'services.openai.api_key' => 'sk-env-openai-key-1234567890',
        ]);

        $this->actingAs($this->admin)
            ->get('/settings/keys')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ai.env_fallback.gemini', true)
                ->where('ai.env_fallback.openai', false)
                ->where('ai.env_fallback.anthropic', false));
    }

    public function test_a_user_can_store_their_own_key_encrypted(): void
    {
        $key = 'AIzaSyTestKey1234567890abcdefghijklmn';

        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'user',
                'provider' => 'gemini',
                'slot' => 2,
                'label' => 'Cuenta personal',
                'key' => $key,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential = AiCredential::query()->firstOrFail();

        $this->assertSame(AiCredential::OWNER_USER, $credential->owner_type);
        $this->assertSame($this->employee->id, (int) $credential->owner_id);
        $this->assertSame($this->org->id, (int) $credential->organization_id);
        $this->assertSame(2, (int) $credential->slot);
        $this->assertSame($key, $credential->key_encrypted);
        $this->assertSame(AiCredential::hintFor($key), $credential->key_hint);

        $raw = DB::table('ai_credentials')->where('id', $credential->id)->value('key_encrypted');
        $this->assertNotSame($key, $raw);
        $this->assertStringNotContainsString($key, (string) $raw);
    }

    public function test_the_secret_is_never_returned_nor_written_to_the_activity_log(): void
    {
        $key = 'AIzaSySuperSecret1234567890abcdefghij';

        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'user',
                'provider' => 'gemini',
                'slot' => 1,
                'key' => $key,
            ])
            ->assertRedirect();

        $this->actingAs($this->employee)
            ->get('/settings/keys')
            ->assertOk()
            ->assertDontSee($key);

        $logged = DB::table('activity_log')->pluck('properties')->implode(' ');

        $this->assertStringNotContainsString($key, $logged);
        $this->assertStringContainsString('gemini', $logged);
    }

    public function test_a_slot_above_the_limit_is_rejected(): void
    {
        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'user',
                'provider' => 'gemini',
                'slot' => 3,
                'key' => 'AIzaSyTestKey1234567890abcdefghijklmn',
            ])
            ->assertSessionHasErrors('slot');

        $this->assertSame(0, AiCredential::query()->count());
    }

    public function test_an_occupied_slot_cannot_be_reused(): void
    {
        AiCredential::factory()->forUser($this->employee, 2)->create();

        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'user',
                'provider' => 'gemini',
                'slot' => 2,
                'key' => 'AIzaSyTestKey1234567890abcdefghijklmn',
            ])
            ->assertSessionHasErrors('slot');

        $this->assertSame(1, AiCredential::query()->count());
    }

    public function test_providers_that_are_not_available_yet_cannot_be_saved(): void
    {
        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'user',
                'provider' => 'openai',
                'slot' => 1,
                'key' => 'sk-test-1234567890abcdefghijklmnop',
            ])
            ->assertSessionHasErrors('provider');
    }

    public function test_the_key_prefix_is_validated(): void
    {
        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'user',
                'provider' => 'gemini',
                'slot' => 1,
                'key' => 'sk-wrong-prefix-1234567890abcdef',
            ])
            ->assertSessionHasErrors('key');
    }

    public function test_gemini_accepts_the_new_aq_prefix(): void
    {
        $key = 'AQ.Ab8RN6NewGoogleKey1234567890abcdefghij';

        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'user',
                'provider' => 'gemini',
                'slot' => 1,
                'key' => $key,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($key, AiCredential::query()->firstOrFail()->key_encrypted);
    }

    public function test_gemini_accepts_the_aq_prefix_when_replacing_a_key(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create();
        $key = 'AQ.Ab8RN6ReplacementKey1234567890abcdefg';

        $this->actingAs($this->employee)
            ->put("/ai/keys/{$credential->id}", ['key' => $key])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($key, $credential->fresh()->key_encrypted);
    }

    public function test_a_user_cannot_update_or_delete_someone_elses_key(): void
    {
        $mine = AiCredential::factory()->forUser($this->admin, 1)->create();
        $theirs = AiCredential::factory()->forUser($this->employee, 1)->create();

        $this->actingAs($this->admin)
            ->put("/ai/keys/{$theirs->id}", ['label' => 'Robada'])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->delete("/ai/keys/{$theirs->id}")
            ->assertForbidden();

        $this->actingAs($this->employee)
            ->put("/ai/keys/{$mine->id}", ['label' => 'Robada'])
            ->assertForbidden();

        $this->assertSame(2, AiCredential::query()->count());
        $this->assertNotSame('Robada', $theirs->fresh()->label);
    }

    public function test_company_keys_require_the_company_permission(): void
    {
        $this->actingAs($this->employee)
            ->post('/ai/keys', [
                'scope' => 'company',
                'provider' => 'gemini',
                'slot' => 1,
                'key' => 'AIzaSyCompanyKey1234567890abcdefghij',
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post('/ai/keys', [
                'scope' => 'company',
                'provider' => 'gemini',
                'slot' => 1,
                'key' => 'AIzaSyCompanyKey1234567890abcdefghij',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential = AiCredential::query()->firstOrFail();
        $this->assertSame(AiCredential::OWNER_ORGANIZATION, $credential->owner_type);
        $this->assertSame(0, (int) $credential->owner_id);
    }

    public function test_the_company_key_serves_users_without_their_own(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create([
            'key_encrypted' => 'company-key',
            'created_by' => $this->admin->id,
        ]);

        Http::fake(['*' => Http::response($this->okResponse('desde la empresa'))]);

        $this->actingAs($this->employee);

        $result = $this->resolveGemini()->generateContent('prompt');

        $this->assertSame('desde la empresa', $result);
        Http::assertSent(fn ($request) => $request->header('x-goog-api-key')[0] === 'company-key');
    }

    public function test_updating_a_key_reactivates_and_clears_its_status(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create([
            'key_encrypted' => 'old-key',
            'is_active' => false,
            'last_status' => AiCredential::STATUS_ERROR,
            'last_error' => 'boom',
        ]);

        $this->actingAs($this->employee)
            ->put("/ai/keys/{$credential->id}", [
                'key' => 'AIzaSyNewKey1234567890abcdefghijklmn',
                'is_active' => true,
                'label' => 'Nueva',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential->refresh();

        $this->assertSame('AIzaSyNewKey1234567890abcdefghijklmn', $credential->key_encrypted);
        $this->assertTrue($credential->is_active);
        $this->assertSame('Nueva', $credential->label);
        $this->assertSame(AiCredential::STATUS_UNTESTED, $credential->last_status);
        $this->assertNull($credential->last_error);
    }

    public function test_testing_a_key_stores_the_result(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create([
            'key_encrypted' => 'AIzaSyGoodKey1234567890abcdefghijklm',
        ]);

        Http::fake(['*' => Http::response(['models' => []])]);

        $this->actingAs($this->employee)
            ->post("/ai/keys/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('success');

        $credential->refresh();
        $this->assertSame(AiCredential::STATUS_OK, $credential->last_status);
        $this->assertNull($credential->last_error);
        $this->assertNotNull($credential->last_checked_at);
    }

    public function test_testing_a_broken_key_marks_it_invalid(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create([
            'key_encrypted' => 'AIzaSyBrokenKey1234567890abcdefghijk',
        ]);

        Http::fake(['*' => Http::response(['error' => ['code' => 400]], 400)]);

        $this->actingAs($this->employee)
            ->post("/ai/keys/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('error');

        $credential->refresh();
        $this->assertSame(AiCredential::STATUS_INVALID, $credential->last_status);
        $this->assertNotNull($credential->last_error);
    }

    public function test_testing_a_rate_limited_key_marks_it_as_rate_limit(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create([
            'key_encrypted' => 'AIzaSyRateLimited1234567890abcdefgh',
        ]);

        Http::fake(['*' => Http::response(['error' => ['code' => 429]], 429)]);

        $this->actingAs($this->employee)
            ->post("/ai/keys/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('error');

        $credential->refresh();
        $this->assertSame(AiCredential::STATUS_RATE_LIMIT, $credential->last_status);
    }

    public function test_a_provider_that_is_not_available_yet_cannot_be_tested(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create([
            'provider' => 'openai',
            'key_encrypted' => 'sk-pending-1234567890abcdefghijklmn',
        ]);

        Http::preventStrayRequests();

        $this->actingAs($this->employee)
            ->post("/ai/keys/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(AiCredential::STATUS_UNTESTED, $credential->fresh()->last_status);
    }

    public function test_testing_a_key_does_not_write_to_the_activity_log(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create([
            'key_encrypted' => 'AIzaSyQuietKey1234567890abcdefghij',
        ]);

        Http::fake(['*' => Http::response(['models' => []])]);

        $before = DB::table('activity_log')->count();

        $this->actingAs($this->employee)
            ->post("/ai/keys/{$credential->id}/test")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($before, DB::table('activity_log')->count());
    }

    public function test_keys_from_another_company_are_out_of_reach(): void
    {
        $otherOrg = Organization::factory()->create();
        $stranger = User::factory()->create(['organization_id' => $otherOrg->id]);
        $stranger->assignRole('Admin');

        $foreign = AiCredential::factory()->forOrganization($otherOrg, 1)->create();

        $this->actingAs($this->admin)
            ->put("/ai/keys/{$foreign->id}", ['label' => 'Hackeada'])
            ->assertNotFound();

        $this->assertNull($foreign->fresh()->label);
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
