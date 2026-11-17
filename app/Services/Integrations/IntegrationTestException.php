<?php

namespace App\Services\Integrations;

use RuntimeException;

/**
 * Fallo de una prueba de credenciales contra el proveedor.
 *
 * El status HTTP permite distinguir un límite de uso (429) de una clave
 * inválida sin tener que interpretar el mensaje.
 */
class IntegrationTestException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
