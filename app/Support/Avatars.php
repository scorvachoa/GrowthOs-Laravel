<?php

namespace App\Support;

/**
 * Catálogo de avatares disponibles en el perfil.
 *
 * Las claves deben coincidir con `resources/js/config/avatars.js`; aquí sólo
 * viven los identificadores que valida el backend (la representación visual
 * —emoji, etiqueta y degradado— es responsabilidad del frontend).
 */
final class Avatars
{
    public const KEYS = [
        // Masculinos
        'lion',
        'fox',
        'wolf',
        'tiger',
        'eagle',
        // Femeninos
        'butterfly',
        'rabbit',
        'cat',
        'unicorn',
        'swan',
    ];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return self::KEYS;
    }

    public static function isValid(?string $key): bool
    {
        return $key !== null && in_array($key, self::KEYS, true);
    }
}
