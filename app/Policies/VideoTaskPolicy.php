<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VideoTask;
use App\Policies\Concerns\ChecksTenant;

/**
 * Fuente única de autorización de tareas de video (reemplaza el trait
 * TaskAuthorization que usaban los controladores).
 *
 * - Manager (Super Admin/Admin): toda la empresa.
 * - Dueño (`created_by`): lectura, edición y borrado.
 * - Share aceptado `reader`: sólo lectura.
 * - Share aceptado `editor`: lectura y edición.
 * - Share pendiente: sólo lectura (para poder aceptar/rechazar).
 */
class VideoTaskPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view planning');
    }

    public function view(User $user, VideoTask $videoTask): bool
    {
        return $user->can('view planning')
            && $this->inOrg($user, $videoTask)
            && $this->canAccess($user, $videoTask);
    }

    public function create(User $user): bool
    {
        return $user->can('create planning');
    }

    public function update(User $user, VideoTask $videoTask): bool
    {
        return $user->can('edit planning')
            && $this->inOrg($user, $videoTask)
            && $this->canEdit($user, $videoTask);
    }

    public function delete(User $user, VideoTask $videoTask): bool
    {
        return $user->can('delete planning')
            && $this->inOrg($user, $videoTask)
            && $this->canDelete($user, $videoTask);
    }

    private function canAccess(User $user, VideoTask $videoTask): bool
    {
        return $this->isManager($user)
            || $videoTask->created_by === $user->id
            || $videoTask->isSharedWithUser($user->id)
            || $videoTask->isPendingForUser($user->id);
    }

    private function canEdit(User $user, VideoTask $videoTask): bool
    {
        if ($this->isManager($user) || $videoTask->created_by === $user->id) {
            return true;
        }

        return $videoTask->shareRoleForUser($user->id) === 'editor';
    }

    private function canDelete(User $user, VideoTask $videoTask): bool
    {
        return $this->isManager($user) || $videoTask->created_by === $user->id;
    }
}
