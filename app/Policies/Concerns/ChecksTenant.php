<?php

namespace App\Policies\Concerns;

use App\Models\User;

/**
 * Reglas de tenancy compartidas por las policies.
 *
 * Un Admin/Employee sólo opera sobre datos de su empresa activa. Un Super
 * Admin sin empresa activa conserva el acceso global que ya aplica el scope
 * `BelongsToOrganization` (con empresa activa, se ciñe a ella).
 */
trait ChecksTenant
{
    protected function inOrg(User $user, object $model): bool
    {
        if ($this->isSuperAdminWithoutActiveOrg($user)) {
            return true;
        }

        return (int) $model->organization_id === (int) $user->activeOrganizationId();
    }

    protected function isManager(User $user): bool
    {
        return $user->hasRole(['Super Admin', 'Admin']);
    }

    protected function isSuperAdminWithoutActiveOrg(User $user): bool
    {
        return $user->hasRole('Super Admin') && ! $user->activeOrganizationId();
    }
}
