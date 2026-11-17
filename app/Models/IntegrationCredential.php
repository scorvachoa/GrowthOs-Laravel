<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Credenciales de una integración externa (YouTube, Facebook, ElevenLabs…).
 *
 * Los campos viven en `credentials` con cast `encrypted:array` (depende de
 * APP_KEY) y nunca se exponen completos: el panel sólo recibe los valores no
 * secretos y una pista de los secretos.
 */
class IntegrationCredential extends Model
{
    use BelongsToOrganization, HasFactory, LogsActivity;

    public const OWNER_ORGANIZATION = 'organization';

    public const OWNER_USER = 'user';

    public const STATUS_UNTESTED = 'untested';

    public const STATUS_OK = 'ok';

    public const STATUS_INVALID = 'invalid';

    public const STATUS_RATE_LIMIT = 'rate_limit';

    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'organization_id',
        'owner_type',
        'owner_id',
        'provider',
        'credentials',
        'created_by',
    ];

    protected $hidden = [
        'credentials',
    ];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'last_checked_at' => 'datetime',
    ];

    public static function fieldsFor(string $provider): array
    {
        return (array) config("integrations.providers.{$provider}.fields", []);
    }

    public function getActivitylogOptions(): LogOptions
    {
        // El JSON cifrado nunca entra en la auditoría: sólo quién y qué proveedor.
        return LogOptions::defaults()
            ->logOnly(['provider', 'owner_type', 'owner_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForProvider($query, string $provider)
    {
        return $query->where('provider', $provider);
    }

    public function isOrganizationWide(): bool
    {
        return $this->owner_type === self::OWNER_ORGANIZATION;
    }

    /**
     * Valor plano de un campo (o null si no está guardado).
     */
    public function value(string $field): ?string
    {
        $value = $this->credentials[$field] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Pista mostrada en el panel: "AIza…F3k2". Nunca el secreto completo.
     */
    public static function hintFor(string $value): string
    {
        $value = trim($value);

        if (mb_strlen($value) <= 8) {
            return '••••';
        }

        return mb_substr($value, 0, 4).'…'.mb_substr($value, -4);
    }

    /**
     * Representación segura para el panel: valores no secretos completos,
     * secretos sólo como pista.
     */
    public function toPanelArray(): array
    {
        $fields = [];

        foreach (self::fieldsFor($this->provider) as $name => $meta) {
            $value = $this->value($name);
            $isSecret = (bool) ($meta['secret'] ?? false);

            $fields[$name] = [
                'is_set' => $value !== null,
                'value' => $isSecret ? null : $value,
                'hint' => $isSecret && $value !== null ? self::hintFor($value) : null,
            ];
        }

        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'owner_type' => $this->owner_type,
            'fields' => $fields,
            'last_status' => $this->last_status,
            'last_error' => $this->last_error,
            'last_checked_at' => optional($this->last_checked_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
