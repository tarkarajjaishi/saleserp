<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('adjustments')) {
            throw new \RuntimeException('Apply the core adjustments migration before mobile payload binding.');
        }
        if (!Schema::hasColumn('adjustments', 'mobile_payload_hash')) {
            Schema::table('adjustments', function (Blueprint $table) {
                $table->char('mobile_payload_hash', 64)->nullable()->after('idempotency_fingerprint');
            });
        }
    }

    public function down(): void
    {
        // Non-destructive: preserve idempotency evidence.
    }
};
