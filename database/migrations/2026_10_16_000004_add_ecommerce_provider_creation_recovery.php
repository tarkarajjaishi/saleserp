<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ecommerce_payment_attempts', function (Blueprint $table) {
            $table->string('creation_state', 24)->default('ready')->after('idempotency_key');
            $table->text('provider_checkout_data')->nullable()->after('creation_state');
            $table->text('creation_recovery_reason')->nullable()->after('provider_checkout_data');
            $table->timestamp('creation_started_at')->nullable()->after('creation_recovery_reason');
            $table->timestamp('creation_completed_at')->nullable()->after('creation_started_at');
            $table->index(['provider', 'creation_state'], 'ecom_attempt_creation_recovery');
        });

        // Older in-flight attempts have no durable checkout response. Never
        // recreate them merely because the new state column defaulted to ready.
        DB::table('ecommerce_payment_attempts')->whereNotNull('provider_reference')->update([
            'creation_state' => 'needs_recovery',
            'creation_recovery_reason' => 'Pre-migration provider checkout requires operator reconciliation.',
        ]);
    }

    public function down(): void
    {
        Schema::table('ecommerce_payment_attempts', function (Blueprint $table) {
            $table->dropIndex('ecom_attempt_creation_recovery');
            $table->dropColumn([
                'creation_state', 'provider_checkout_data', 'creation_recovery_reason',
                'creation_started_at', 'creation_completed_at',
            ]);
        });
    }
};
