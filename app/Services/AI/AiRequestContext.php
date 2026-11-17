<?php

namespace App\Services\AI;

/**
 * Contexto de empresa para procesos sin usuario autenticado.
 *
 * En web la empresa sale del usuario activo; en consola (cron de ideas) no
 * hay usuario, así que el comando declara con qué empresa debe resolverse la
 * clave. Es un singleton para no acoplar el contexto a AIContentService: así
 * el comando puede fijarlo sin tocar la firma de los servicios de contenido.
 */
class AiRequestContext
{
    private ?int $organizationId = null;

    public function set(?int $organizationId): void
    {
        $this->organizationId = $organizationId;
    }

    public function organizationId(): ?int
    {
        return $this->organizationId;
    }

    public function forget(): void
    {
        $this->organizationId = null;
    }
}
