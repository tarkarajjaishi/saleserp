<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Installment amounts were stored with 2 decimals, so a schedule for a
 * 3-decimal currency (OMR, KWD, BHD) could not add up to the sale total.
 * Widening is lossless for existing rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installment_plans', function (Blueprint $table) {
            $table->decimal('price', 15, 4)->change();
            $table->decimal('additional_amount', 15, 4)->default(0)->change();
            $table->decimal('total_amount', 15, 4)->change();
            $table->decimal('down_payment', 15, 4)->default(0)->change();
        });
        Schema::table('installments', function (Blueprint $table) {
            $table->decimal('amount', 15, 4)->change();
        });
    }

    public function down(): void
    {
        // Narrowing back to 2 decimals could round stored 3-decimal schedules.
    }
};
