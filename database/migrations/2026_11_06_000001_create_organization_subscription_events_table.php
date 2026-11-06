<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('caused_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('from_plan', 30)->nullable();
            $table->string('to_plan', 30)->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at'], 'org_subscription_events_org_created_index');
            $table->index(['type', 'created_at'], 'org_subscription_events_type_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_subscription_events');
    }
};
