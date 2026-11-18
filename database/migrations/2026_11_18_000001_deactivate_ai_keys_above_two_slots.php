<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El panel de IA pasa de 5 huecos por proveedor a 2 (principal y respaldo).
 *
 * Las claves que quedaron en los huecos 3..5 no se borran: se desactivan para
 * que dejen de entrar en la rotación sin perder el secreto guardado.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_credentials')
            ->where('slot', '>', 2)
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // No se reactivan automáticamente: el estado anterior no es recuperable.
    }
};
