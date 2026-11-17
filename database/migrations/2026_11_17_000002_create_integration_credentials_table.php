<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->index();
            // 'organization' (owner_id = 0) o 'user'
            $table->string('owner_type', 20)->default('organization');
            $table->unsignedBigInteger('owner_id')->default(0);
            $table->string('provider', 40);
            // JSON cifrado con los campos del proveedor (api_key, app_id…)
            $table->text('credentials');
            $table->string('last_status', 20)->default('untested');
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(
                ['organization_id', 'owner_type', 'owner_id', 'provider'],
                'integration_credentials_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_credentials');
    }
};
