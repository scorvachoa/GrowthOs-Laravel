<?php

namespace App\Policies;

use App\Models\ExtraTask;
use App\Models\User;
use App\Policies\Concerns\ChecksTenant;

/**
 * Mismas reglas que VideoTaskPolicy para tareas extra: manager, dueño, share
 * `reader` (lectura) y share `editor` (edición). Reemplaza el trait
 * TaskAuthorization en ExtraTaskController.
 */
class ExtraTaskPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view planning');
    }

    public function view(User $user, ExtraTask $extraTask): bool
    {
        return $user->can('view planning')
            && $this->inOrg($user, $extraTask)
            && $this->canAccess($user, $extraTask);
    }

    public function create(User $user): bool
    {
        return $user->can('create planning');
    }

    public function update(User $user, ExtraTask $extraTask): bool
    {
        return $user->can('edit planning')
            && $this->inOrg($user, $extraTask)
            && $this->canEdit($user, $extraTask);
    }

    public function delete(User $user, ExtraTask $extraTask): bool
    {
        return $user->can('delete planning')
            && $this->inOrg($user, $extraTask)
            && $this->canDelete($user, $extraTask);
    }

    private function canAccess(User $user, ExtraTask $extraTask): bool
    {
        return $this->isManager($user)
            || $extraTask->created_by === $user->id
            || $extraTask->isSharedWithUser($user->id)
            || $extraTask->isPendingForUser($user->id);
    }

    private function canEdit(User $user, ExtraTask $extraTask): bool
    {
        if ($this->isManager($user) || $extraTask->created_by === $user->id) {
            return true;
        }

        return $extraTask->shareRoleForUser($user->id) === 'editor';
    }

    private function canDelete(User $user, ExtraTask $extraTask): bool
    {
        return $this->isManager($user) || $extraTask->created_by === $user->id;
    }
}
