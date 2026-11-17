<?php

namespace App\Services\AI;

/**
 * Clave resuelta lista para usarse.
 *
 * `credentialId` es null cuando la clave viene del .env (modo legado); en ese
 * caso no hay fila que actualizar cuando falla o se usa.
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
