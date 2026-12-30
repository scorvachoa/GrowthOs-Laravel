<?php

namespace App\Policies;

use App\Models\User;

/**
 * Configuración de prompts de IA: la de empresa la administra quien puede
 * editar la empresa; la personal, quien puede generar con IA.
 */
class AiPromptSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('generate ai') || $user->can('edit empresa');
    }

    public function manageCompany(User $user): bool
    {
        return $user->can('edit empresa');
    }

    public function manageOwn(User $user): bool
    {
        return $user->can('generate ai');
    }
}
