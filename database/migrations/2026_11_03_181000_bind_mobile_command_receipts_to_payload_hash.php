<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('mobile_business_command_receipts') ||
            Schema::hasColumn('mobile_business_command_receipts', 'payload_hash')) return;
        Schema::table('mobile_business_command_receipts', function (Blueprint $table) {
            $table->char('payload_hash', 64)->nullable()->after('fingerprint');
        });
    }

    public function down(): void
    {
        // Never drop the original payload binding for posted financial commands.
        // This evidence is needed to prevent cross-payload replay after rollback.
    }
};
