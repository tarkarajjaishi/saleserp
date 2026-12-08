<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['assets', 'asset_allocations', 'asset_revocations', 'asset_maintenances'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->uuid('request_key')->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['asset_maintenances', 'asset_revocations', 'asset_allocations', 'assets'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('request_key');
            });
        }
    }
};
