<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claves de API de los proveedores de IA, administrables desde el panel.
 *
 * Una fila es una clave de un proveedor en un "hueco" (slot 1..N):
 *  - owner_type = user          → clave personal (owner_id = users.id)
 *  - owner_type = organization  → clave global de la empresa (owner_id = 0)
 *
 * Se usa owner_id = 0 en vez de NULL para la clave de empresa porque MySQL
 * permite duplicados en un índice único cuando alguna columna es NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('owner_type', 20)->default('organization');
            $table->unsignedBigInteger('owner_id')->default(0);
            $table->string('provider', 32);
            $table->unsignedTinyInteger('slot');
            $table->string('label', 60)->nullable();
            $table->text('key_encrypted');
            $table->string('key_hint', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_status', 20)->default('untested');
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['organization_id', 'owner_type', 'owner_id', 'provider', 'slot'],
                'ai_credentials_owner_slot_unique'
            );
            $table->index(['organization_id', 'provider', 'is_active'], 'ai_credentials_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_credentials');
    }
};
