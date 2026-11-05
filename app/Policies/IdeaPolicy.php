<?php

namespace App\Policies;

use App\Models\Idea;
use App\Models\User;
use App\Policies\Concerns\ChecksTenant;

/**
 * Cada usuario gestiona sus ideas; los managers (Super Admin/Admin) todas las
 * de su empresa. Reemplaza los chequeos de rol inline de IdeaController.
 */
class IdeaPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view ideas');
    }

    /**
     * Alcance del listado/bulk: los managers operan sobre todas las ideas de la
     * empresa; el resto sólo sobre las suyas.
     */
    public function viewAll(User $user): bool
    {
        return $this->isManager($user);
    }

    public function view(User $user, Idea $idea): bool
    {
        return $user->can('view ideas')
            && $this->inOrg($user, $idea)
            && $this->isOwnerOrManager($user, $idea);
    }

    public function create(User $user): bool
    {
        return $user->can('create ideas');
    }

    public function update(User $user, Idea $idea): bool
    {
        return $user->can('edit ideas')
            && $this->inOrg($user, $idea)
            && $this->isOwnerOrManager($user, $idea);
    }

    public function delete(User $user, Idea $idea): bool
    {
        return $user->can('delete ideas')
            && $this->inOrg($user, $idea)
            && $this->isOwnerOrManager($user, $idea);
    }

    private function isOwnerOrManager(User $user, Idea $idea): bool
    {
        return $this->isManager($user) || $idea->created_by === $user->id;
    }
}
