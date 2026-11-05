<?php

namespace App\Policies;

use App\Models\TimeOff;
use App\Models\User;
use App\Policies\Concerns\ChecksTenant;

/**
 * Permisos puntuales: mismas reglas que VacationPolicy (dueño o manager para
 * editar/borrar; aprobar/rechazar exige permiso, misma empresa y otro usuario).
 */
class TimeOffPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view time off');
    }

    public function viewAll(User $user): bool
    {
        return $user->can('approve time off') || $user->can('reject time off');
    }

    public function view(User $user, TimeOff $timeOff): bool
    {
        return $user->can('view time off')
            && $this->inOrg($user, $timeOff)
            && $this->isOwnerOrManager($user, $timeOff);
    }

    public function create(User $user): bool
    {
        return $user->can('create time off');
    }

    public function update(User $user, TimeOff $timeOff): bool
    {
        return $user->can('edit time off')
            && $this->inOrg($user, $timeOff)
            && $this->isOwnerOrManager($user, $timeOff);
    }

    public function delete(User $user, TimeOff $timeOff): bool
    {
        return $user->can('delete time off')
            && $this->inOrg($user, $timeOff)
            && $this->isOwnerOrManager($user, $timeOff);
    }

    public function approve(User $user, TimeOff $timeOff): bool
    {
        return $user->can('approve time off')
            && $this->inOrg($user, $timeOff)
            && $user->id !== $timeOff->user_id;
    }

    public function reject(User $user, TimeOff $timeOff): bool
    {
        return $user->can('reject time off')
            && $this->inOrg($user, $timeOff)
            && $user->id !== $timeOff->user_id;
    }

    private function isOwnerOrManager(User $user, TimeOff $timeOff): bool
    {
        return $this->isManager($user) || $timeOff->user_id === $user->id;
    }
}
