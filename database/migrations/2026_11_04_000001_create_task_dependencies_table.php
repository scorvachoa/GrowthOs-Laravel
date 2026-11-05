<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dependencias entre tareas de video (backlog: dependencias/bloqueos).
 *
 * La tabla es un pivote puro entre dos `video_tasks`: no lleva
 * `organization_id` porque ambas puntas ya están acotadas por el global scope
 * de empresa y el servicio valida que pertenezcan a la misma.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('video_tasks')->cascadeOnDelete();
            $table->foreignId('depends_on_task_id')->constrained('video_tasks')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'depends_on_task_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_dependencies');
    }
};
