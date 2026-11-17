<?php

namespace App\Policies;

use App\Models\IntegrationCredential;
use App\Models\User;
use App\Policies\Concerns\ChecksTenant;

/**
 * Credenciales de integraciones externas (YouTube, Facebook, ElevenLabs, DeepL).
 *
 * - Las de la empresa exigen `edit empresa`; YouTube acepta además
 *   `configure youtube`.
 * - Las personales sólo existen en los proveedores con scope `both` y exigen
 *   `generate ai`; nadie ve las de otro usuario.
 */
class IntegrationCredentialPolicy
{
    use ChecksTenant;

    public function viewAny(User $user): bool
    {
        return $user->can('generate ai')
            || $user->can('edit empresa')
            || $user->can('configure youtube');
    }

    public function manageCompany(User $user, string $provider): bool
    {
        if ($user->can('edit empresa')) {
            return true;
        }

        return $provider === 'youtube' && $user->can('configure youtube');
    }

    public function manageOwn(User $user, string $provider): bool
    {
        return $this->isPersonalProvider($provider) && $user->can('generate ai');
    }

    public function view(User $user, IntegrationCredential $credential): bool
    {
        return $this->canTouch($user, $credential);
    }

    public function update(User $user, IntegrationCredential $credential): bool
    {
        return $this->canTouch($user, $credential);
    }

    public function delete(User $user, IntegrationCredential $credential): bool
    {
        return $this->canTouch($user, $credential);
    }

    private function canTouch(User $user, IntegrationCredential $credential): bool
    {
        if (! $this->inOrg($user, $credential)) {
            return false;
        }

        if ($credential->isOrganizationWide()) {
            return $this->manageCompany($user, $credential->provider);
        }

        return $this->manageOwn($user, $credential->provider)
            && (int) $credential->owner_id === (int) $user->getKey();
    }

    private function isPersonalProvider(string $provider): bool
    {
        return (string) config("integrations.providers.{$provider}.scope") === 'both';
    }
}
