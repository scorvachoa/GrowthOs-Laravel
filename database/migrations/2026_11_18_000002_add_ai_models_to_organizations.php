<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modelo de IA elegido por cada empresa (`{ proveedor: modelo }`).
 *
 * Se guarda a nivel de empresa porque las claves de IA ya lo son: el modelo
 * acompaña a la clave con la que se factura el uso. Un valor ausente cae al
 * default de `config/ai.php`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->json('ai_models')->nullable()->after('invite_code');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('ai_models');
        });
    }
};
