<?php

namespace App\Services\AI\Contracts;

/**
 * Contrato de un proveedor de IA de texto.
 *
 * Gemini es la primera implementación. Para sumar ChatGPT o Claude basta con
 * implementar esta interfaz, registrarla en AiProviderRegistry y marcar el
 * proveedor como `enabled` en config/ai.php.
 */
interface AiProvider
{
    /** Identificador estable (gemini, openai, anthropic). */
    public function id(): string;

    /** Nombre visible en el panel. */
    public function label(): string;

    /** Modelo por defecto del proveedor. */
    public function model(): string;

    /**
     * Genera texto y devuelve la respuesta ya limpia.
     *
     * @throws \RuntimeException sin datos sensibles en el mensaje
     */
    public function generate(string $prompt, string $apiKey, int $timeout): string;

    /**
     * Comprueba que la clave sirve. Lanza excepción si no.
     */
    public function validateKey(string $apiKey): void;
}
