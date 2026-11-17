<?php

namespace App\Policies;

use App\Models\AiCredential;
use App\Models\User;
use App\Policies\Concerns\ChecksTenant;

/**
 * Claves de IA: cada usuario administra las suyas; las de la empresa sólo
 * pueden tocarlas quienes tengan `edit empresa` (Admin / Super Admin).
 */
class AiCredentialPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('generate ai') || $user->can('edit empresa');
    }

    public function view(User $user, AiCredential $credential): bool
    {
        return $this->canTouch($user, $credential);
    }

    public function createOwn(User $user): bool
    {
        return $user->can('generate ai');
    }

    public function createCompany(User $user): bool
    {
        return $user->can('edit empresa');
    }

    public function update(User $user, AiCredential $credential): bool
    {
        return $this->canTouch($user, $credential);
    }

    public function delete(User $user, AiCredential $credential): bool
    {
        return $this->canTouch($user, $credential);
    }

    private function canTouch(User $user, AiCredential $credential): bool
    {
        if (! $this->inOrg($user, $credential)) {
            return false;
        }

        if ($credential->isOwnedByUser()) {
            return $user->can('generate ai')
                && (int) $credential->owner_id === (int) $user->getKey();
        }

        return $user->can('edit empresa');
    }
}
