<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pending_collections') || Schema::hasColumn('pending_collections', 'service_job_id')) {
            return;
        }

        Schema::table('pending_collections', function (Blueprint $table) {
            $table->unsignedInteger('service_job_id')->nullable()->after('sale_id')->index();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('pending_collections') || !Schema::hasColumn('pending_collections', 'service_job_id')) {
            return;
        }

        Schema::table('pending_collections', function (Blueprint $table) {
            $table->dropColumn('service_job_id');
        });
    }
};
