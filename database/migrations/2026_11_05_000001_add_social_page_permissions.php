<?php

use App\Services\RoleProvisioningService;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Facebook e Instagram dejan de depender de `view empresa`: cada página
     * (hub, comentarios y mensajes) tiene su propio permiso de lectura. Las
     * acciones de escritura siguen bajo `edit empresa`.
     *
     * Se backfillea a todo rol que ya podía ver la empresa para que nadie
     * pierda el acceso con el cambio. Idempotente.
     */
    public function up(): void
    {
        $service = app(RoleProvisioningService::class);
        $service->syncPermissions();

        $newPermissions = [
            'view facebook',
            'view facebook comments',
            'view facebook messages',
            'view instagram',
            'view instagram comments',
            'view instagram messages',
        ];

        Role::whereHas('permissions', fn ($query) => $query->where('name', 'view empresa'))
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($newPermissions));
    }

    public function down(): void
    {
        // Los permisos nuevos son aditivos: revocarlos podría dejar roles sin
        // acceso a páginas que ya usaban. Sin reversión automática.
    }
};
