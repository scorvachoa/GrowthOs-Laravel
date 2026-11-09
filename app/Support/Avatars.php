<?php

namespace App\Support;

/**
 * Reglas de las claves de avatar.
 *
 * El catálogo real vive en el frontend
 * (`resources/js/config/avatars.js`), que lo deriva de los SVG presentes en
 * `resources/js/assets/avatars/`. Aquí sólo se valida el formato de la clave:
 * un slug en minúsculas separado por guiones, por ejemplo
 * `actor-chaplin-comedy`.
 */
final class Avatars
{
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const MAX_LENGTH = 120;

    public static function isValid(?string $key): bool
    {
        return $key !== null
            && strlen($key) <= self::MAX_LENGTH
            && preg_match(self::PATTERN, $key) === 1;
    }
}
