<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkGroup;
use App\Policies\Concerns\ChecksTenant;

/**
 * Los grupos de trabajo se administran desde la empresa (`view|create|edit|delete
 * empresa`), igual que los canales. Un Super Admin mantiene acceso global aunque
 * tenga una empresa activa: la consola de plataforma abre la ficha de cualquier
 * empresa.
 */
class WorkGroupPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('view empresa');
    }

    public function view(User $user, WorkGroup $group): bool
    {
        return $user->can('view empresa') && $this->sameOrg($user, $group);
    }

    public function create(User $user): bool
    {
        return $user->can('create empresa');
    }

    public function update(User $user, WorkGroup $group): bool
    {
        return $user->can('edit empresa') && $this->sameOrg($user, $group);
    }

    public function delete(User $user, WorkGroup $group): bool
    {
        return $user->can('delete empresa') && $this->sameOrg($user, $group);
    }

    private function sameOrg(User $user, WorkGroup $group): bool
    {
        return $user->hasRole('Super Admin')
            || (int) $group->organization_id === (int) $user->activeOrganizationId();
    }
}
