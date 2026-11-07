<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserService
{
    protected function resolveRole(string $roleName): Role
    {
        $authUser = Auth::user();

        if ($roleName === RoleProvisioningService::ROLE_SUPER_ADMIN && ! $authUser->hasRole(RoleProvisioningService::ROLE_SUPER_ADMIN)) {
            throw ValidationException::withMessages(['role' => 'No puedes asignar el rol Super Admin']);
        }

        $organizationId = $authUser->activeOrganizationId();

        $role = Role::where('name', $roleName)
            ->where(function ($q) use ($organizationId) {
                $q->where('organization_id', $organizationId)
                    ->orWhereNull('organization_id');
            })
            ->first();

        if ($role) {
            return $role;
        }

        // Auto-sanación: empresas creadas antes del aprovisionamiento pueden no tener sus roles por defecto.
        if ($organizationId !== null && in_array($roleName, [RoleProvisioningService::ROLE_ADMIN, RoleProvisioningService::ROLE_EMPLOYEE], true)) {
            return app(RoleProvisioningService::class)->ensureRoleFor($organizationId, $roleName);
        }

        throw ValidationException::withMessages(['role' => "El rol \"{$roleName}\" no existe en tu empresa"]);
    }

    public function create(array $data): User
    {
        // El rol se resuelve ANTES de crear: si no existe o no se puede
        // asignar, no debe quedar un usuario a medio crear en la base.
        $role = ! empty($data['role']) ? $this->resolveRole($data['role']) : null;

        $user = User::create([
            'organization_id' => Auth::user()->activeOrganizationId(),
            'work_group_id' => $data['work_group_id'] ?? null,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function update(User $user, array $data): User
    {
        // Igual que en create: validar el rol antes de escribir evita dejar
        // nombre/email actualizados con un rol inválido a medias.
        $role = ! empty($data['role']) ? $this->resolveRole($data['role']) : null;

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        // Sólo se toca el grupo si el formulario lo envía: otros llamadores
        // (tests, flujos internos) no deben borrar la asignación existente.
        if (array_key_exists('work_group_id', $data)) {
            $user->update(['work_group_id' => $data['work_group_id'] ?: null]);
        }

        if (! empty($data['password'])) {
            $user->update([
                'password' => Hash::make($data['password']),
            ]);
        }

        if ($role) {
            $user->syncRoles([$role]);
            // El middleware de Inertia cachea roles/permisos 5 min por usuario.
            Cache::forget("inertia:user:{$user->id}:roles");
            Cache::forget("inertia:user:{$user->id}:permissions");
        }

        return $user;
    }
}
