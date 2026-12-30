<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Configuración de prompts de IA por empresa o por usuario.
 *
 * `options` guarda solo lo que el dueño sobreescribió (sparse); las claves
 * ausentes heredan del nivel siguiente (usuario → empresa → defaults de
 * config/ai_prompts.php).
 */
class AiPromptSetting extends Model
{
    use BelongsToOrganization, LogsActivity;

    public const ACTION_PROFILE = 'profile';

    public const ACTION_SCRIPT = 'script';

    public const ACTION_COPY = 'copy';

    public const ACTION_TITLES = 'titles';

    public const ACTION_PHRASES = 'phrases';

    public const OWNER_ORGANIZATION = 'organization';

    public const OWNER_USER = 'user';

    protected $fillable = [
        'organization_id',
        'owner_type',
        'owner_id',
        'action',
        'options',
        'extra_instructions',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'options' => 'array',
        'is_active' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['action', 'owner_type', 'owner_id', 'options', 'extra_instructions', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    public function isOwnedByUser(): bool
    {
        return $this->owner_type === self::OWNER_USER;
    }

    public function isOrganizationWide(): bool
    {
        return $this->owner_type === self::OWNER_ORGANIZATION;
    }
}
