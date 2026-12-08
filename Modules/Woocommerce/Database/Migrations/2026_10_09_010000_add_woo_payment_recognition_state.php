<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('woo_p0_orders',function(Blueprint $t) {
            $t->char('business_hash',64)->nullable();
            $t->char('payment_hash',64)->nullable();
            $t->string('payment_state')->default('unknown');
            $t->string('settlement_state')->default('unverified');
            $t->json('payment_result')->nullable();
            $t->longText('payment_intent')->nullable();
            $t->longText('latest_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Woo payment identity/evidence must be retained; disable ingestion and roll back code only.');
    }
};
