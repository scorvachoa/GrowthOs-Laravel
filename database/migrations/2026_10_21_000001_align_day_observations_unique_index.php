<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('day_observations', function (Blueprint $table) {
            // The controller keys observations by (organization_id, task_date, created_by)
            // (one private note per user per day), but the original unique index only
            // covered (organization_id, task_date), so a second user saving the same
            // date triggered a duplicate-key 500. Align the index with the code.
            //
            // Order matters on MySQL: the FK on organization_id relies on the old
            // unique index, so the new one must exist first (it also starts with
            // organization_id) before the old one can be dropped.
            $table->unique(['organization_id', 'task_date', 'created_by']);
            $table->dropUnique(['organization_id', 'task_date']);
        });
    }

    public function down(): void
    {
        Schema::table('day_observations', function (Blueprint $table) {
            $table->unique(['organization_id', 'task_date']);
            $table->dropUnique(['organization_id', 'task_date', 'created_by']);
        });
    }
};
