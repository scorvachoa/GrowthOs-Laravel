<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\User;
use App\Policies\Concerns\ChecksTenant;

/**
 * Los canales se administran desde la empresa (`create/edit/delete empresa`).
 * El binding de ruta ya está acotado por el global scope de organización; la
 * policy añade el chequeo explícito de permiso + empresa.
 */
class ChannelPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view empresa');
    }

    public function view(User $user, Channel $channel): bool
    {
        return $user->can('view empresa')
            && $this->inOrg($user, $channel);
    }

    public function create(User $user): bool
    {
        return $user->can('create empresa');
    }

    public function update(User $user, Channel $channel): bool
    {
        return $user->can('edit empresa')
            && $this->inOrg($user, $channel);
    }

    public function delete(User $user, Channel $channel): bool
    {
        return $user->can('delete empresa')
            && $this->inOrg($user, $channel);
    }
}
