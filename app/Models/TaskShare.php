<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskShare extends Model
{
    protected $table = 'task_sharings';

    protected $fillable = [
        'shareable_type',
        'shareable_id',
        'organization_id',
        'shared_with_user_id',
        'shared_by_user_id',
        'accepted_at',
        'role',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        // Los shares se crean siempre en el contexto del usuario autenticado
        // (TaskShareService::sync). Estampamos la org para mantener el tenancy
        // sin depender de que cada punto de creación la recuerde.
        static::creating(function ($model) {
            if (! $model->organization_id && auth()->check()) {
                $model->organization_id = auth()->user()->activeOrganizationId();
            }
        });
    }

    public function shareable()
    {
        return $this->morphTo();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function sharedWithUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_with_user_id');
    }

    public function sharedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by_user_id');
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }
}
