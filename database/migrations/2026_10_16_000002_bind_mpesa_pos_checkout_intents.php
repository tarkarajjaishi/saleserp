<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mpesa_payment_attempts', function (Blueprint $table) {
            $table->char('checkout_fingerprint', 64)->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->timestamp('checkout_expires_at')->nullable();
            $table->unsignedSmallInteger('query_attempts')->default(0);
            $table->timestamp('last_queried_at')->nullable();
            $table->string('provider_result_code', 12)->nullable();
            $table->index(['status', 'last_queried_at'], 'mpesa_reconcile_candidates');
        });
    }
    public function down(): void
    {
        Schema::table('mpesa_payment_attempts', function (Blueprint $table) {
            $table->dropIndex('mpesa_reconcile_candidates');
            $table->dropColumn(['checkout_fingerprint','customer_id','warehouse_id','currency_id',
                'checkout_expires_at','query_attempts','last_queried_at','provider_result_code']);
        });
    }
};
