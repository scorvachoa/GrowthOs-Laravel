<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\RoleProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $roles = Role::query()
            ->withCount('permissions', 'users')
            ->when(
                ! $user->hasRole('Super Admin'),
                fn ($query) => $query
                    ->where('organization_id', $user->activeOrganizationId())
                    ->where('name', '!=', 'Super Admin')
            )
            ->when(
                $user->hasRole('Super Admin'),
                fn ($query) => $query
                    ->where(function ($q) use ($user) {
                        $orgId = $user->activeOrganizationId();
                        $q->whereNull('organization_id'); // always include global roles (Super Admin)
                        if ($orgId) {
                            $q->orWhere('organization_id', $orgId);
                        }
                    })
            )
            ->when(
                $request->search,
                fn ($query, $search) => $query->where('name', 'like', "%{$search}%")
            )
            ->orderBy('name')
            ->get()
            ->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'organization_id' => $role->organization_id,
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
            ]);

        $companies = $user->hasRole('Super Admin')
            ? Organization::orderBy('name')->get(['id', 'name'])
            : Organization::where('id', $user->activeOrganizationId())->get(['id', 'name']);

        return Inertia::render('Roles/Index', [
            'roles' => $roles,
            'filters' => [
                'search' => $request->search,
                'organization_id' => $request->organization_id,
            ],
            'companies' => $companies,
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Roles/Create', [
            'permissions' => Permission::all(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                $this->reservedNameRule(),
                Rule::unique('roles', 'name')->where(fn ($q) => $q->where('organization_id', $request->user()->activeOrganizationId())),
            ],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        $role = Role::firstOrCreate([
            'name' => $validated['name'],
            'organization_id' => $request->user()->activeOrganizationId(),
        ]);

        $role->syncPermissions($validated['permissions'] ?? []);
        $this->forgetUserAuthorizationCaches($role);

        return redirect()
            ->route('roles.index')
            ->with('success', 'Rol creado correctamente.');
    }

    public function edit(Request $request, Role $role)
    {
        $user = $request->user();
        if (! $user->hasRole('Super Admin') && $role->organization_id !== $user->activeOrganizationId()) {
            abort(403);
        }

        $users = $role->users()->latest()->take(5)->get(['id', 'name', 'email']);

        $organization = $role->organization_id
            ? Organization::find($role->organization_id)?->only(['id', 'name'])
            : null;

        return Inertia::render('Roles/Edit', [
            'role' => array_merge($role->toArray(), [
                'users_count' => $role->users()->count(),
            ]),
            'permissions' => Permission::all(),
            'selectedPermissions' => $role->permissions->pluck('name'),
            'roleUsers' => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email]),
            'organization' => $organization,
        ]);
    }

    public function update(Request $request, Role $role)
    {
        $user = $request->user();
        if (! $user->hasRole('Super Admin') && $role->organization_id !== $user->activeOrganizationId()) {
            abort(403);
        }

        if ($role->organization_id === null && $role->name === RoleProvisioningService::ROLE_SUPER_ADMIN) {
            abort(403, 'El rol Super Admin no se puede modificar.');
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                $this->reservedNameRule(),
                Rule::unique('roles', 'name')
                    ->where(fn ($q) => $q->where('organization_id', $role->organization_id))
                    ->ignore($role->id),
            ],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        $role->update(['name' => $validated['name']]);
        $role->syncPermissions($validated['permissions'] ?? []);
        $this->forgetUserAuthorizationCaches($role);

        return redirect()
            ->route('roles.index')
            ->with('success', 'Rol actualizado correctamente.');
    }

    public function destroy(Request $request, Role $role)
    {
        $user = $request->user();
        if (! $user->hasRole('Super Admin') && $role->organization_id !== $user->activeOrganizationId()) {
            abort(403);
        }

        if ($role->organization_id === null && $role->name === RoleProvisioningService::ROLE_SUPER_ADMIN) {
            abort(403, 'El rol Super Admin no se puede eliminar.');
        }

        $this->forgetUserAuthorizationCaches($role);
        $role->delete();

        return redirect()
            ->back()
            ->with('success', 'Rol eliminado correctamente.');
    }

    /**
     * Un rol de empresa no puede llamarse "Super Admin": el middleware de rol
     * de Spatie compara por nombre, así que heredaría el acceso global.
     */
    protected function reservedNameRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (strcasecmp(trim((string) $value), RoleProvisioningService::ROLE_SUPER_ADMIN) === 0) {
                $fail('El nombre "Super Admin" está reservado.');
            }
        };
    }

    /**
     * La UI cachea roles/permisos por usuario (HandleInertiaRequests): al
     * tocar un rol se invalida la caché de quienes lo tienen asignado.
     */
    protected function forgetUserAuthorizationCaches(Role $role): void
    {
        foreach ($role->users()->pluck('id') as $userId) {
            Cache::forget("inertia:user:{$userId}:roles");
            Cache::forget("inertia:user:{$userId}:permissions");
        }
    }
}
