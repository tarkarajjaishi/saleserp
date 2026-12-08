<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mpesa_payment_attempts', function (Blueprint $table) {
            $table->unsignedBigInteger('ecommerce_payment_attempt_id')->nullable()->unique()->after('payment_id');
            $table->string('resolution_state', 24)->nullable()->after('provider_result_code');
            $table->text('resolution_note')->nullable()->after('resolution_state');
            $table->string('refund_reference', 191)->nullable()->after('resolution_note');
            $table->unsignedBigInteger('resolved_by')->nullable()->after('refund_reference');
            $table->timestamp('resolved_at')->nullable()->after('resolved_by');
            $table->index(['status', 'resolution_state'], 'mpesa_operator_recovery');
        });
    }

    public function down(): void
    {
        Schema::table('mpesa_payment_attempts', function (Blueprint $table) {
            $table->dropIndex('mpesa_operator_recovery');
            $table->dropUnique(['ecommerce_payment_attempt_id']);
            $table->dropColumn([
                'ecommerce_payment_attempt_id', 'resolution_state', 'resolution_note',
                'refund_reference', 'resolved_by', 'resolved_at',
            ]);
        });
    }
};
