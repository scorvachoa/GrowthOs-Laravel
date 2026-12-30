<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Grupos de trabajo (áreas) de la empresa. Viven dentro de `/company` y
 * reutilizan los permisos `create|edit|delete empresa`, sin permisos nuevos.
 */
class WorkGroupController extends Controller
{
    /**
     * La ficha de empresa del Super Admin puede apuntar a una empresa distinta
     * de la activa; el resto opera siempre sobre su empresa activa.
     */
    private function targetOrganizationId(Request $request): ?int
    {
        $user = $request->user();

        if ($user->hasRole('Super Admin') && $request->filled('organization_id')) {
            $id = $request->integer('organization_id');

            return $id > 0 ? $id : null;
        }

        $orgId = $user->activeOrganizationId();

        return $orgId ? (int) $orgId : null;
    }

    private function organizationIdRules(Request $request): array
    {
        return $request->user()->hasRole('Super Admin')
            ? ['nullable', 'integer', Rule::exists('organizations', 'id')]
            : ['nullable', 'integer'];
    }

    private function resolveGroup(Request $request, int $id): WorkGroup
    {
        $orgId = $this->targetOrganizationId($request);
        abort_if(! $orgId, 403);

        $group = WorkGroup::withoutGlobalScope('organization')
            ->where('organization_id', $orgId)
            ->find($id);

        abort_unless($group, 404);

        return $group;
    }

    public function store(Request $request)
    {
        $this->authorize('create', WorkGroup::class);

        $orgId = $this->targetOrganizationId($request);
        abort_if(! $orgId, 403);

        $data = $request->validate([
            'organization_id' => $this->organizationIdRules($request),
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('work_groups', 'name')
                    ->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'color' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        WorkGroup::create([
            'organization_id' => $orgId,
            'name' => $data['name'],
            'color' => $data['color'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Grupo de trabajo creado');
    }

    public function update(Request $request, int $workGroup)
    {
        $group = $this->resolveGroup($request, $workGroup);

        $this->authorize('update', $group);

        $data = $request->validate([
            'organization_id' => $this->organizationIdRules($request),
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('work_groups', 'name')
                    ->where(fn ($q) => $q->where('organization_id', $group->organization_id))
                    ->ignore($group->id),
            ],
            'color' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $group->update([
            'name' => $data['name'],
            'color' => $data['color'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Grupo de trabajo actualizado');
    }

    public function destroy(Request $request, int $workGroup)
    {
        $group = $this->resolveGroup($request, $workGroup);

        $this->authorize('delete', $group);

        // Sin FK física en las tablas existentes: se limpian las referencias
        // antes de borrar para no dejar tareas/usuarios apuntando a un id muerto.
        DB::transaction(function () use ($group) {
            $group->videoTasks()->update(['work_group_id' => null]);
            $group->extraTasks()->update(['work_group_id' => null]);
            $group->users()->update(['work_group_id' => null]);
            $group->delete();
        });

        return redirect()->back()->with('success', 'Grupo de trabajo eliminado');
    }

    /**
     * Asigna (o quita, con `work_group_id = null`) un usuario de la empresa a
     * un grupo. Un usuario pertenece como máximo a un grupo.
     */
    public function assign(Request $request)
    {
        // Asignar miembros es una edición de la empresa, no de un grupo
        // concreto: se reutiliza el permiso `edit empresa` (defensa en
        // profundidad sobre el `can:edit empresa` de la ruta).
        abort_unless($request->user()->can('edit empresa'), 403);

        $orgId = $this->targetOrganizationId($request);
        abort_if(! $orgId, 403);

        $data = $request->validate([
            'organization_id' => $this->organizationIdRules($request),
            'user_id' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'work_group_id' => [
                'nullable',
                Rule::exists('work_groups', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
        ]);

        $user = User::where('organization_id', $orgId)->findOrFail($data['user_id']);
        $user->update(['work_group_id' => $data['work_group_id'] ?? null]);

        return redirect()->back()->with('success', 'Grupo del usuario actualizado');
    }
}
