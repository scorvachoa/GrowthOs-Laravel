<?php

namespace App\Services\AI;

/**
 * Clasifica los errores de los proveedores de IA sin mirar el cuerpo de la
 * respuesta (que nunca se propaga): sólo el mensaje saneado del proveedor.
 */
final class AiErrorClassifier
{
    private const RATE_LIMIT_MARKERS = ['429', 'rate', 'quota', 'resource_exhausted', 'too many requests'];

    public static function isRateLimit(\Throwable $e): bool
    {
        $message = mb_strtolower($e->getMessage());

        foreach (self::RATE_LIMIT_MARKERS as $marker) {
            if (str_contains($message, $marker)) {
                return true;
            }
        }

        return false;
    }
}
