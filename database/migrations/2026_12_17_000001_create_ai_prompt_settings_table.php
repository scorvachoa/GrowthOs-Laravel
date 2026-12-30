<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configuración de prompts/opciones de IA por empresa y por usuario.
 *
 * Una fila es un alcance (organization = empresa con owner_id 0, user =
 * usuario con owner_id = users.id) en una "acción":
 *  - profile  → perfil transversal (nicho, audiencia, tono, emojis, CTA)
 *  - script   → generación de guion
 *  - copy     → generación de copy
 *  - titles   → sugerencias de títulos
 *  - phrases  → frases en pantalla
 *
 * `options` guarda solo las claves sobreescritas respecto al nivel heredado
 * (almacenamiento disperso). `owner_id = 0` en la empresa evita los duplicados
 * de NULL en el índice único de MySQL (mismo patrón que ai_credentials).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_prompt_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('owner_type', 20)->default('organization');
            $table->unsignedBigInteger('owner_id')->default(0);
            $table->string('action', 32);
            $table->json('options')->nullable();
            $table->text('extra_instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['organization_id', 'owner_type', 'owner_id', 'action'],
                'ai_prompt_settings_owner_action_unique'
            );
            $table->index(['organization_id', 'action'], 'ai_prompt_settings_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prompt_settings');
    }
};
