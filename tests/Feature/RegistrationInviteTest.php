<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Regresión de Fase 1: los códigos de invitación usan un alfabeto legible con
 * ~40 bits de entropía (antes eran 5 dígitos), se rotan al usarse y la IP se
 * bloquea tras demasiados intentos fallidos.
 */
class RegistrationInviteTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create(['name' => 'Mi Empresa']);
    }

    /**
     * @return array<string, string>
     */
    private function payload(string $inviteCode, string $email = 'nuevo@example.com'): array
    {
        return [
            'invite_code' => $inviteCode,
            'name' => 'Nuevo Usuario',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
    }

    private function attemptKey(string $ip): string
    {
        return 'register:invite_attempts:'.sha1($ip);
    }

    public function test_invite_code_is_long_random_and_readable(): void
    {
        $code = Organization::generateInviteCode('Mi Empresa');

        $this->assertMatchesRegularExpression('/^MIEMP-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{7}$/', $code);
        $this->assertNotSame($code, Organization::generateInviteCode('Mi Empresa'));
    }

    public function test_old_weak_format_is_no_longer_generated(): void
    {
        $code = Organization::generateInviteCode('GrowthOS');

        // El formato anterior era PREFIJO-12345 (5 dígitos) — sólo 4-5 dígitos.
        $this->assertDoesNotMatchRegularExpression('/^\w{0,5}-\d{4,5}$/', $code);
    }

    public function test_invite_code_is_rotated_after_being_used(): void
    {
        $this->org->update(['invite_code' => 'MIEMP-AAAAAAA']);

        $this->post('/register', $this->payload('MIEMP-AAAAAAA'))
            ->assertRedirect(route('dashboard', absolute: false));

        $newCode = $this->org->fresh()->invite_code;

        $this->assertNotSame('MIEMP-AAAAAAA', $newCode);
        $this->assertMatchesRegularExpression('/^MIEMP-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{7}$/', $newCode);

        // El código usado ya no sirve para un segundo registro.
        $this->post('/logout');

        $this->post('/register', $this->payload('MIEMP-AAAAAAA', 'otro@example.com'))
            ->assertSessionHasErrors('invite_code');

        $this->assertDatabaseMissing('users', ['email' => 'otro@example.com']);
    }

    public function test_failed_attempt_increments_the_ip_counter(): void
    {
        $ip = '203.0.113.8';

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/register', $this->payload('NOPE-0000'))
            ->assertSessionHasErrors('invite_code');

        $this->assertSame(1, Cache::get($this->attemptKey($ip)));
    }

    public function test_ip_is_locked_out_after_too_many_failed_attempts(): void
    {
        $ip = '203.0.113.7';

        Cache::put($this->attemptKey($ip), 15, 1800);

        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/register', $this->payload('MIEMP-AAAAAAA', 'bloqueado@example.com'));

        $response->assertSessionHasErrors('invite_code');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'bloqueado@example.com']);
        $this->assertStringContainsString(
            'Demasiados intentos',
            (string) session('errors')->first('invite_code')
        );
    }

    public function test_lockout_is_per_ip_and_does_not_block_other_clients(): void
    {
        Cache::put($this->attemptKey('203.0.113.7'), 15, 1800);

        $this->org->update(['invite_code' => 'MIEMP-BBBBBBB']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
            ->post('/register', $this->payload('MIEMP-BBBBBBB', 'sano@example.com'))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('users', ['email' => 'sano@example.com']);
        $this->assertNotNull(User::where('email', 'sano@example.com')->first());
    }
}
