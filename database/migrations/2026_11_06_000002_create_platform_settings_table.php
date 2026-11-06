<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('platform_name', 80)->default('GrowthOS');
            $table->string('support_email', 120)->nullable();
            $table->unsignedSmallInteger('default_trial_days')->default(0);
            // null = heredar de config/quotas.php (QUOTA_MODE / QUOTA_SAFETY_CEILING).
            $table->string('quota_mode', 10)->nullable();
            $table->unsignedInteger('safety_ceiling')->nullable();
            $table->timestamps();
        });

        // Fila única: la configuración de plataforma es global.
        DB::table('platform_settings')->insert([
            'platform_name' => 'GrowthOS',
            'default_trial_days' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
