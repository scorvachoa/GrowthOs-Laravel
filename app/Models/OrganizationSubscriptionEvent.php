<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * Historial de cambios de suscripción de una empresa. Cada fila representa un
 * evento (alta, inicio/vencimiento de trial, cambio de plan, suspensión o
 * reactivación) con el estado anterior y el nuevo, para poder reconstruir la
 * evolución comercial de la cuenta.
 */
class OrganizationSubscriptionEvent extends Model
{
    use BelongsToOrganization;

    public const TYPE_CREATED = 'created';

    public const TYPE_TRIAL_STARTED = 'trial_started';

    public const TYPE_TRIAL_EXPIRED = 'trial_expired';

    public const TYPE_PLAN_CHANGED = 'plan_changed';

    public const TYPE_SUSPENDED = 'suspended';

    public const TYPE_REACTIVATED = 'reactivated';

    protected $fillable = [
        'organization_id',
        'caused_by',
        'type',
        'from_plan',
        'to_plan',
        'from_status',
        'to_status',
        'trial_ends_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
        ];
    }

    public static function typeLabels(): array
    {
        return [
            self::TYPE_CREATED => 'Empresa creada',
            self::TYPE_TRIAL_STARTED => 'Trial iniciado',
            self::TYPE_TRIAL_EXPIRED => 'Trial vencido',
            self::TYPE_PLAN_CHANGED => 'Cambio de plan',
            self::TYPE_SUSPENDED => 'Suspendida',
            self::TYPE_REACTIVATED => 'Reactivada',
        ];
    }

    public function typeLabel(): string
    {
        return self::typeLabels()[$this->type] ?? $this->type;
    }

    public function causedBy()
    {
        return $this->belongsTo(User::class, 'caused_by');
    }

    /**
     * Representación lista para la consola de plataforma (tabla e historial).
     * Compartida por el panel de suscripciones y la ficha de empresa.
     */
    public function toPanelArray(): array
    {
        $statusLabels = (new Organization)->statusLabels();

        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->typeLabel(),
            'organization_id' => $this->organization_id,
            'organization' => $this->relationLoaded('organization') ? $this->organization?->name : null,
            'from_plan' => $this->from_plan,
            'to_plan' => $this->to_plan,
            'from_status' => $this->from_status,
            'from_status_label' => $this->from_status ? ($statusLabels[$this->from_status] ?? $this->from_status) : null,
            'to_status' => $this->to_status,
            'to_status_label' => $this->to_status ? ($statusLabels[$this->to_status] ?? $this->to_status) : null,
            'trial_ends_at' => $this->trial_ends_at?->toDateString(),
            'note' => $this->note,
            'causer' => $this->causedBy?->name,
            'created_at' => $this->created_at?->format('d/m/Y H:i'),
            'created_at_human' => $this->created_at?->diffForHumans(),
        ];
    }
}
