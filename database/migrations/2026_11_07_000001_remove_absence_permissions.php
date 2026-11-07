<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * El módulo de Vacaciones y Permisos ya no forma parte de la aplicación.
     * Las tablas `vacations` y `time_off` se conservan con sus datos, pero los
     * permisos dejan de existir en el catálogo (los pivotes de roles y usuarios
     * se limpian por cascadeOnDelete).
     */
    private const PERMISSIONS = [
        'view vacations',
        'create vacations',
        'edit vacations',
        'delete vacations',
        'approve vacations',
        'reject vacations',
        'view time off',
        'create time off',
        'edit time off',
        'delete time off',
        'approve time off',
        'reject time off',
    ];

    public function up(): void
    {
        DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', self::PERMISSIONS)
            ->delete();
    }

    public function down(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            DB::table('permissions')->insert([
                'name' => $permission,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
