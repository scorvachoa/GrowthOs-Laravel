<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Configuración global de la plataforma (fila única, `id = 1`).
 *
 * Es deliberadamente plana y tipada: cada columna está cableada a un punto real
 * del sistema (`platform_name` en la navegación, `default_trial_days` en el alta
 * de empresas, `quota_mode`/`safety_ceiling` en `QuotaService`). Los dos ajustes
 * de cuotas son nullable y, cuando están vacíos, heredan `config/quotas.php`
 * (es decir, `QUOTA_MODE` y `QUOTA_SAFETY_CEILING` del `.env`).
 */
class PlatformSettings extends Model
{
    public const QUOTA_MODE_OBSERVE = 'observe';

    public const QUOTA_MODE_ENFORCE = 'enforce';

    public const MAX_TRIAL_DAYS = 365;

    protected $table = 'platform_settings';

    protected $fillable = [
        'platform_name',
        'support_email',
        'default_trial_days',
        'quota_mode',
        'safety_ceiling',
    ];

    protected function casts(): array
    {
        return [
            'default_trial_days' => 'integer',
            'safety_ceiling' => 'integer',
        ];
    }

    /**
     * Devuelve la fila única sin escribir en GET: si la migración todavía no
     * sembró la fila —o no se ha ejecutado (instalación nueva, primer deploy)—
     * se usan los valores por defecto en memoria en lugar de romper la request.
     */
    public static function current(): self
    {
        try {
            $settings = static::query()->find(1);
        } catch (QueryException) {
            // Tabla inexistente antes de `migrate`: preferimos degradar a los
            // valores por defecto antes que tumbar la página pública.
            $settings = null;
        }

        return $settings ?? new static([
            'platform_name' => 'GrowthOS',
            'default_trial_days' => 0,
        ]);
    }

    public static function quotaModes(): array
    {
        return [
            self::QUOTA_MODE_OBSERVE => 'Observar (solo techo de seguridad)',
            self::QUOTA_MODE_ENFORCE => 'Aplicar límites del plan',
        ];
    }

    public static function name(): string
    {
        return static::current()->platform_name ?: 'GrowthOS';
    }

    public static function supportEmail(): ?string
    {
        $email = static::current()->support_email;

        return $email !== null && $email !== '' ? $email : null;
    }

    public static function defaultTrialDays(): int
    {
        return (int) static::current()->default_trial_days;
    }

    public static function quotaMode(): ?string
    {
        $mode = static::current()->quota_mode;

        return in_array($mode, array_keys(self::quotaModes()), true) ? $mode : null;
    }

    public static function safetyCeiling(): ?int
    {
        $ceiling = static::current()->safety_ceiling;

        return $ceiling !== null ? (int) $ceiling : null;
    }
}
