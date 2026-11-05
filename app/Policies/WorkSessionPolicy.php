<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VideoTask;
use App\Models\WorkSession;
use App\Policies\Concerns\ChecksTenant;

/**
 * Las sesiones heredan la autorización de su tarea padre: quien puede editar
 * la tarea puede crear/editar/borrar sus sesiones (el controlador además
 * valida que la sesión pertenezca a la tarea de la URL).
 */
class WorkSessionPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view planning');
    }

    public function view(User $user, WorkSession $workSession): bool
    {
        return $this->inOrg($user, $workSession)
            && $workSession->videoTask !== null
            && $user->can('view', $workSession->videoTask);
    }

    public function create(User $user, VideoTask $videoTask): bool
    {
        return $user->can('update', $videoTask);
    }

    public function update(User $user, WorkSession $workSession): bool
    {
        return $this->inOrg($user, $workSession)
            && $workSession->videoTask !== null
            && $user->can('update', $workSession->videoTask);
    }

    public function delete(User $user, WorkSession $workSession): bool
    {
        return $this->inOrg($user, $workSession)
            && $workSession->videoTask !== null
            && $user->can('update', $workSession->videoTask);
    }
}
