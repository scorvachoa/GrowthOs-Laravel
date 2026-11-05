<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vacation;
use App\Policies\Concerns\ChecksTenant;

/**
 * Solicitudes de vacaciones: cada usuario gestiona las suyas; quien puede
 * aprobar/rechazar ve las de toda la empresa. Aprobar/rechazar exige permiso,
 * misma empresa y un usuario distinto del solicitante.
 */
class VacationPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view vacations');
    }

    /**
     * Alcance del listado: los aprobadores ven toda la empresa, el resto sólo
     * sus solicitudes.
     */
    public function viewAll(User $user): bool
    {
        return $user->can('approve vacations') || $user->can('reject vacations');
    }

    public function view(User $user, Vacation $vacation): bool
    {
        return $user->can('view vacations')
            && $this->inOrg($user, $vacation)
            && $this->isOwnerOrManager($user, $vacation);
    }

    public function create(User $user): bool
    {
        return $user->can('create vacations');
    }

    public function update(User $user, Vacation $vacation): bool
    {
        return $user->can('edit vacations')
            && $this->inOrg($user, $vacation)
            && $this->isOwnerOrManager($user, $vacation);
    }

    public function delete(User $user, Vacation $vacation): bool
    {
        return $user->can('delete vacations')
            && $this->inOrg($user, $vacation)
            && $this->isOwnerOrManager($user, $vacation);
    }

    public function approve(User $user, Vacation $vacation): bool
    {
        return $user->can('approve vacations')
            && $this->inOrg($user, $vacation)
            && $user->id !== $vacation->user_id;
    }

    public function reject(User $user, Vacation $vacation): bool
    {
        return $user->can('reject vacations')
            && $this->inOrg($user, $vacation)
            && $user->id !== $vacation->user_id;
    }

    private function isOwnerOrManager(User $user, Vacation $vacation): bool
    {
        return $this->isManager($user) || $vacation->user_id === $user->id;
    }
}
