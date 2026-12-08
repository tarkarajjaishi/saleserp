<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Must run after 2026_10_08_160000_create_sale_command_receipts_table.
        if (!Schema::hasTable('sale_command_receipts')) {
            throw new \RuntimeException('The sale-command receipt table must exist before payload binding.');
        }
        if (!Schema::hasColumn('sale_command_receipts', 'payload_hash')) {
            Schema::table('sale_command_receipts', function (Blueprint $table) {
                $table->char('payload_hash', 64)->nullable()->after('fingerprint');
            });
        }
    }

    public function down(): void
    {
        // Keep the idempotency evidence on rollback. No destructive drop.
    }
};
