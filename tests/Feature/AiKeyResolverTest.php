<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\Organization;
use App\Models\User;
use App\Services\AI\AiKeyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AiKeyResolverTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->employee = User::factory()->create(['organization_id' => $this->org->id]);

        // Aísla los tests de las claves reales del .env.
        config(['services.gemini.api_keys' => []]);
    }

    public function test_user_keys_take_precedence_over_company_and_env(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'company-key']);
        AiCredential::factory()->forUser($this->employee, 1)->create(['key_encrypted' => 'user-key']);
        config(['services.gemini.api_keys' => ['env-key']]);

        $keys = app(AiKeyResolver::class)->keysFor('gemini', $this->employee);

        $this->assertSame(['user-key', 'company-key', 'env-key'], array_map(fn ($k) => $k->key, $keys));
        $this->assertSame(['user', 'organization', 'env'], array_map(fn ($k) => $k->source, $keys));
        $this->assertNull($keys[2]->credentialId);
        $this->assertFalse($keys[2]->isFromPanel());
    }

    public function test_it_falls_back_to_company_keys_when_the_user_has_none(): void
    {
        AiCredential::factory()->forOrganization($this->org, 2)->create(['key_encrypted' => 'company-2']);
        AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'company-1']);

        $keys = app(AiKeyResolver::class)->keysFor('gemini', $this->employee);

        $this->assertSame(['company-1', 'company-2'], array_map(fn ($k) => $k->key, $keys));
    }

    public function test_it_falls_back_to_env_keys(): void
    {
        config(['services.gemini.api_keys' => ['env-key-1', 'env-key-2']]);

        $keys = app(AiKeyResolver::class)->keysFor('gemini', $this->employee);

        $this->assertSame(['env-key-1', 'env-key-2'], array_map(fn ($k) => $k->key, $keys));
        $this->assertSame(['env', 'env'], array_map(fn ($k) => $k->source, $keys));
    }

    public function test_inactive_and_foreign_credentials_are_ignored(): void
    {
        $otherOrg = Organization::factory()->create();
        $stranger = User::factory()->create(['organization_id' => $this->org->id]);

        AiCredential::factory()->forUser($stranger, 1)->create(['key_encrypted' => 'stranger-key']);
        AiCredential::factory()->forOrganization($otherOrg, 1)->create(['key_encrypted' => 'other-org-key']);
        AiCredential::factory()->forUser($this->employee, 1)->create([
            'key_encrypted' => 'inactive-key',
            'is_active' => false,
        ]);
        AiCredential::factory()->forUser($this->employee, 2)->create(['key_encrypted' => 'mine']);

        $keys = app(AiKeyResolver::class)->keysFor('gemini', $this->employee);

        $this->assertSame(['mine'], array_map(fn ($k) => $k->key, $keys));
    }

    public function test_slots_above_the_limit_are_ignored(): void
    {
        AiCredential::factory()->forUser($this->employee, 1)->create(['key_encrypted' => 'principal']);
        AiCredential::factory()->forUser($this->employee, 2)->create(['key_encrypted' => 'respaldo']);
        // Residuo del panel anterior (5 huecos): sigue activo en la tabla pero
        // queda fuera de la rotación.
        AiCredential::factory()->forUser($this->employee, 3)->create(['key_encrypted' => 'vieja']);

        $keys = app(AiKeyResolver::class)->keysFor('gemini', $this->employee);

        $this->assertSame(['principal', 'respaldo'], array_map(fn ($k) => $k->key, $keys));
    }

    public function test_credentials_with_undecryptable_key_are_skipped_and_flagged(): void
    {
        $credential = AiCredential::factory()->forUser($this->employee, 1)->create();
        AiCredential::factory()->forUser($this->employee, 2)->create(['key_encrypted' => 'healthy']);

        // Simula una APP_KEY distinta: el valor ya no se puede descifrar.
        DB::table('ai_credentials')->where('id', $credential->id)->update(['key_encrypted' => 'not-decryptable']);

        $keys = app(AiKeyResolver::class)->keysFor('gemini', $this->employee);

        $this->assertSame(['healthy'], array_map(fn ($k) => $k->key, $keys));

        $credential->refresh();
        $this->assertSame(AiCredential::STATUS_INVALID, $credential->last_status);
        $this->assertStringContainsString('APP_KEY', (string) $credential->last_error);
    }

    public function test_secret_is_encrypted_hidden_and_masked(): void
    {
        $plain = 'AIzaSyD-1234567890abcdefghijklmnopqrstuv';

        $credential = AiCredential::factory()->forUser($this->employee, 1)->create([
            'key_encrypted' => $plain,
            'key_hint' => AiCredential::hintFor($plain),
        ]);

        $this->assertSame($plain, $credential->fresh()->key_encrypted);

        $raw = DB::table('ai_credentials')->where('id', $credential->id)->value('key_encrypted');
        $this->assertNotSame($plain, $raw);
        $this->assertStringNotContainsString($plain, (string) $raw);

        $array = $credential->fresh()->toArray();
        $this->assertArrayNotHasKey('key_encrypted', $array);
        $this->assertArrayNotHasKey('key_encrypted', $credential->fresh()->toPanelArray());

        $this->assertSame('AIza…stuv', AiCredential::hintFor($plain));
        $this->assertSame('••••', AiCredential::hintFor('short'));
    }

    public function test_memoized_keys_are_flushed(): void
    {
        $resolver = app(AiKeyResolver::class);

        AiCredential::factory()->forUser($this->employee, 1)->create(['key_encrypted' => 'first']);

        $this->assertSame(['first'], array_map(fn ($k) => $k->key, $resolver->keysFor('gemini', $this->employee)));

        AiCredential::factory()->forUser($this->employee, 2)->create(['key_encrypted' => 'second']);
        $this->assertSame(['first'], array_map(fn ($k) => $k->key, $resolver->keysFor('gemini', $this->employee)));

        $resolver->flush();
        $this->assertSame(['first', 'second'], array_map(fn ($k) => $k->key, $resolver->keysFor('gemini', $this->employee)));
    }
}
