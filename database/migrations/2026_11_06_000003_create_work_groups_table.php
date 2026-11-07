<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('color', 20)->default('#4f46e5');
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        // Sin FK en las tablas existentes (SQLite no admite añadir constraints a
        // una tabla creada); la integridad se mantiene desde la aplicación y al
        // borrar un grupo se limpian las referencias antes.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('work_group_id')->nullable()->after('organization_id')->index();
        });

        Schema::table('video_tasks', function (Blueprint $table) {
            $table->foreignId('work_group_id')->nullable()->index();
        });

        Schema::table('extra_tasks', function (Blueprint $table) {
            $table->foreignId('work_group_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('extra_tasks', function (Blueprint $table) {
            $table->dropColumn('work_group_id');
        });

        Schema::table('video_tasks', function (Blueprint $table) {
            $table->dropColumn('work_group_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('work_group_id');
        });

        Schema::dropIfExists('work_groups');
    }
};
