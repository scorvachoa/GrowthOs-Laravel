<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AiImportEnvKeysTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create();

        config(['ai.max_keys_per_provider' => 5]);
    }

    public function test_it_imports_the_env_keys_as_company_credentials(): void
    {
        $first = 'AIzaSyEnvKeyOne1234567890abcdefghij';
        $second = 'AIzaSyEnvKeyTwo1234567890abcdefghij';

        config(['services.gemini.api_keys' => [$first, $second, '']]);

        $this->artisan('ai:import-env-keys', ['organization' => $this->org->id])
            ->assertSuccessful();

        $credentials = AiCredential::query()->orderBy('slot')->get();

        $this->assertCount(2, $credentials);
        $this->assertSame([1, 2], $credentials->pluck('slot')->map(fn ($slot) => (int) $slot)->all());
        $this->assertSame([$first, $second], $credentials->pluck('key_encrypted')->all());
        $this->assertSame(
            [AiCredential::OWNER_ORGANIZATION, AiCredential::OWNER_ORGANIZATION],
            $credentials->pluck('owner_type')->all()
        );
        $this->assertSame([0, 0], $credentials->pluck('owner_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(AiCredential::hintFor($first), $credentials->first()->key_hint);

        $raw = DB::table('ai_credentials')->where('id', $credentials->first()->id)->value('key_encrypted');
        $this->assertNotSame($first, $raw);
    }

    public function test_it_does_not_overwrite_an_occupied_slot(): void
    {
        AiCredential::factory()->forOrganization($this->org, 1)->create(['key_encrypted' => 'already-there']);

        config(['services.gemini.api_keys' => ['AIzaSyEnvKeyOne1234567890abcdefghij', 'AIzaSyEnvKeyTwo1234567890abcdefghij']]);

        $this->artisan('ai:import-env-keys', ['organization' => $this->org->id])
            ->assertSuccessful();

        $this->assertSame('already-there', AiCredential::query()->where('slot', 1)->first()->key_encrypted);
        $this->assertSame(2, AiCredential::query()->count());

        // Segunda ejecución: todo ocupado, no duplica.
        $this->artisan('ai:import-env-keys', ['organization' => $this->org->id])
            ->assertSuccessful();

        $this->assertSame(2, AiCredential::query()->count());
    }

    public function test_the_dry_run_mode_does_not_save_anything(): void
    {
        config(['services.gemini.api_keys' => ['AIzaSyEnvKeyOne1234567890abcdefghij']]);

        $this->artisan('ai:import-env-keys', [
            'organization' => $this->org->id,
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertSame(0, AiCredential::query()->count());
    }

    public function test_it_stops_at_the_slot_limit(): void
    {
        $keys = array_map(
            fn ($i) => 'AIzaSyEnvKey'.$i.'1234567890abcdefghij',
            range(1, 7)
        );

        config(['services.gemini.api_keys' => $keys]);

        $this->artisan('ai:import-env-keys', ['organization' => $this->org->id])
            ->assertSuccessful();

        $this->assertSame(5, AiCredential::query()->count());
    }

    public function test_it_skips_keys_with_the_wrong_prefix(): void
    {
        config(['services.gemini.api_keys' => ['sk-not-a-gemini-key-1234567890', 'AIzaSyEnvKeyOne1234567890abcdefghij']]);

        $this->artisan('ai:import-env-keys', ['organization' => $this->org->id])
            ->assertSuccessful();

        $credentials = AiCredential::query()->get();

        $this->assertCount(1, $credentials);
        $this->assertSame('AIzaSyEnvKeyOne1234567890abcdefghij', $credentials->first()->key_encrypted);
    }

    public function test_it_imports_the_new_aq_prefixed_keys(): void
    {
        $key = 'AQ.Ab8RN6EnvKey1234567890abcdefghijkl';

        config(['services.gemini.api_keys' => [$key]]);

        $this->artisan('ai:import-env-keys', ['organization' => $this->org->id])
            ->assertSuccessful();

        $this->assertSame($key, AiCredential::query()->firstOrFail()->key_encrypted);
    }

    public function test_it_fails_for_an_unknown_organization(): void
    {
        config(['services.gemini.api_keys' => ['AIzaSyEnvKeyOne1234567890abcdefghij']]);

        $this->artisan('ai:import-env-keys', ['organization' => 999])
            ->assertFailed();

        $this->assertSame(0, AiCredential::query()->count());
    }

    public function test_it_reports_when_there_is_nothing_to_import(): void
    {
        config(['services.gemini.api_keys' => []]);

        $this->artisan('ai:import-env-keys', ['organization' => $this->org->id])
            ->assertSuccessful();

        $this->assertSame(0, AiCredential::query()->count());
    }
}
