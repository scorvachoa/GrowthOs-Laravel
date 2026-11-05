<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresión de Fase 1: el CSP usa un nonce por request para los scripts
 * inline (Ziggy + bootstrap del tema) y ya no depende de 'unsafe-inline'.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function scriptSrc(string $csp): string
    {
        preg_match('/script-src([^;]*)/', $csp, $matches);

        return $matches[1] ?? '';
    }

    private function nonce(string $csp): string
    {
        preg_match("/'nonce-([^']+)'/", $csp, $matches);

        return $matches[1] ?? '';
    }

    public function test_csp_uses_a_nonce_instead_of_unsafe_inline_for_scripts(): void
    {
        $response = $this->get('/login');
        $response->assertOk();

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotEmpty($csp);

        $scriptSrc = $this->scriptSrc($csp);
        $this->assertStringContainsString("'nonce-", $scriptSrc);
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc);
        $this->assertStringContainsString("'self'", $scriptSrc);

        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
    }

    public function test_the_nonce_matches_the_inline_scripts_and_changes_per_request(): void
    {
        $first = $this->get('/login');
        $firstCsp = $first->headers->get('Content-Security-Policy');
        $firstNonce = $this->nonce($firstCsp);

        $this->assertNotEmpty($firstNonce);

        // El nonce del header debe ser el mismo que usan los <script> inline.
        $first->assertSee('nonce="'.$firstNonce.'"', false);

        $second = $this->get('/login');
        $secondNonce = $this->nonce($second->headers->get('Content-Security-Policy'));

        $this->assertNotEmpty($secondNonce);
        $this->assertNotSame($firstNonce, $secondNonce);
    }

    public function test_standard_security_headers_are_present(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
    }
}
