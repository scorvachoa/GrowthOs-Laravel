<?php

namespace App\Traits;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Precarga `work_group_id` con el grupo del creador cuando la tarea no trae uno.
 * Así crear una tarea desde el calendario la deja en el área correcta sin que
 * el usuario tenga que elegirla, y el admin puede reasignarla explícitamente.
 */
trait InheritsCreatorWorkGroup
{
    protected static function bootInheritsCreatorWorkGroup(): void
    {
        static::creating(function ($model) {
            if ($model->work_group_id !== null) {
                return;
            }

            $creatorId = $model->created_by ?? Auth::id();

            if (! $creatorId) {
                return;
            }

            $model->work_group_id = static::workGroupIdForCreator($creatorId);
        });
    }

    /**
     * Grupo del creador, para reutilizarlo al crear o al dejar la tarea
     * explícitamente "sin grupo" en una edición.
     */
    public static function workGroupIdForCreator(?int $creatorId): ?int
    {
        if (! $creatorId) {
            return null;
        }

        return $creatorId === Auth::id()
            ? Auth::user()?->work_group_id
            : User::whereKey($creatorId)->value('work_group_id');
    }
}
