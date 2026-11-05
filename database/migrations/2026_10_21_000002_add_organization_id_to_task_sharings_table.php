<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_sharings', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('shareable_id');
        });

        // Backfill: la org del share es la del usuario que lo creó. Se usa una
        // subconsulta correlacionada (no un JOIN) porque el UPDATE con JOIN de
        // Eloquent no resuelve correctamente la referencia a la tabla unida en
        // SQLite; patrón ya usado en 2026_06_30_000001.
        DB::table('task_sharings')
            ->whereNull('organization_id')
            ->update([
                'organization_id' => DB::raw('(SELECT users.organization_id FROM users WHERE users.id = task_sharings.shared_by_user_id)'),
            ]);

        // Registros huérfanos sin org en el sharer: se eliminan para poder
        // imponer la restricción NOT NULL (no hay forma segura de atribuirlos).
        DB::table('task_sharings')->whereNull('organization_id')->delete();

        Schema::table('task_sharings', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable(false)->change();
            $table->index(['organization_id', 'shared_with_user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('task_sharings', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'shared_with_user_id']);
            // La columna se agregó con foreignId() sin constrained(), así que no
            // hay FK que soltar: dropConstrainedForeignId fallaría.
            $table->dropColumn('organization_id');
        });
    }
};
