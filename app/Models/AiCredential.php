<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Clave de API de un proveedor de IA.
 *
 * El secreto vive cifrado en `key_encrypted` (cast `encrypted`, depende de
 * APP_KEY) y nunca se expone: la UI sólo ve `key_hint` ("AIza…F3k2").
 */
class AiCredential extends Model
{
    use BelongsToOrganization, HasFactory, LogsActivity;

    public const OWNER_ORGANIZATION = 'organization';

    public const OWNER_USER = 'user';

    public const STATUS_UNTESTED = 'untested';

    public const STATUS_OK = 'ok';

    public const STATUS_INVALID = 'invalid';

    public const STATUS_RATE_LIMIT = 'rate_limit';

    public const STATUS_ERROR = 'error';

    public const SOURCE_ENV = 'env';

    protected $fillable = [
        'organization_id',
        'owner_type',
        'owner_id',
        'provider',
        'slot',
        'label',
        'key_encrypted',
        'key_hint',
        'is_active',
        'created_by',
    ];

    protected $hidden = [
        'key_encrypted',
    ];

    protected $casts = [
        'key_encrypted' => 'encrypted',
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
        'last_checked_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['provider', 'owner_type', 'slot', 'label', 'is_active'])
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

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForProvider($query, string $provider)
    {
        return $query->where('provider', $provider);
    }

    public function isOwnedByUser(): bool
    {
        return $this->owner_type === self::OWNER_USER;
    }

    public function isOrganizationWide(): bool
    {
        return $this->owner_type === self::OWNER_ORGANIZATION;
    }

    /**
     * Pista mostrada en el panel: "AIza…F3k2". Nunca el secreto completo.
     */
    public static function hintFor(string $key): string
    {
        $key = trim($key);

        if (mb_strlen($key) <= 8) {
            return '••••';
        }

        return mb_substr($key, 0, 4).'…'.mb_substr($key, -4);
    }

    public function toPanelArray(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'owner_type' => $this->owner_type,
            'slot' => (int) $this->slot,
            'label' => $this->label,
            'key_hint' => $this->key_hint,
            'is_active' => (bool) $this->is_active,
            'last_used_at' => optional($this->last_used_at)->toIso8601String(),
            'last_status' => $this->last_status,
            'last_error' => $this->last_error,
            'last_checked_at' => optional($this->last_checked_at)->toIso8601String(),
        ];
    }
}
