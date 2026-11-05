<?php

namespace App\Policies;

use App\Models\GeneratedVideo;
use App\Models\User;
use App\Policies\Concerns\ChecksTenant;

/**
 * Los videos generados son privados por usuario (scope `OwnedByUser`):
 * un Admin sólo ve/borra los suyos; un Super Admin conserva acceso global.
 * El controlador mantiene `baseQuery()` para devolver 404 (no 403) cuando el
 * registro ni siquiera entra en el scope del usuario.
 */
class GeneratedVideoPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view ai history');
    }

    public function view(User $user, GeneratedVideo $generatedVideo): bool
    {
        return $user->can('view ai history')
            && $this->inOrg($user, $generatedVideo)
            && $this->canAccess($user, $generatedVideo);
    }

    public function create(User $user): bool
    {
        return $user->can('generate ai');
    }

    public function delete(User $user, GeneratedVideo $generatedVideo): bool
    {
        return $user->can('view ai history')
            && $this->inOrg($user, $generatedVideo)
            && $this->canAccess($user, $generatedVideo);
    }

    public function download(User $user, GeneratedVideo $generatedVideo): bool
    {
        return $user->can('download ai')
            && $this->inOrg($user, $generatedVideo)
            && $this->canAccess($user, $generatedVideo);
    }

    private function canAccess(User $user, GeneratedVideo $generatedVideo): bool
    {
        return $user->hasRole('Super Admin') || $this->ownedBy($user, $generatedVideo);
    }

    private function ownedBy(User $user, GeneratedVideo $generatedVideo): bool
    {
        return $generatedVideo->user_id === $user->id;
    }
}
