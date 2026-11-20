<?php

namespace App\Services\AI;

/**
 * Clave resuelta lista para usarse.
 *
 * Toda clave proviene de una fila de `ai_credentials`; `credentialId` queda
 * nullable sólo como salvaguarda para futuros orígenes sin fila.
 */
final class KeyRef
{
    public function __construct(
        public readonly string $key,
        public readonly string $source,
        public readonly ?int $credentialId = null,
    ) {}

    public function isFromPanel(): bool
    {
        return $this->credentialId !== null;
    }
}
