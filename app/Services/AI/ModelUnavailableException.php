<?php

namespace App\Services\AI;

use RuntimeException;

/**
 * El modelo solicitado no puede usarse con esta clave (404: retirado para
 * claves nuevas) o está temporalmente saturado (503).
 *
 * El mensaje es seguro: nunca incluye el cuerpo de la respuesta de Google.
 * `GeminiService` la usa para reintentar con el modelo de respaldo.
 */
class ModelUnavailableException extends RuntimeException
{
    public function __construct(
        public readonly string $model,
        string $message,
    ) {
        parent::__construct($message);
    }
}
