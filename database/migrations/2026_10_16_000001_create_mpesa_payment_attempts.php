<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mpesa_payment_attempts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('checkout_request_id', 191)->unique();
            $table->string('merchant_request_id', 191)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('expected_amount', 20, 2);
            $table->string('currency', 3)->default('KES');
            $table->string('phone', 20);
            $table->string('status', 20)->default('pending');
            $table->string('result_code', 12)->nullable();
            $table->string('result_desc')->nullable();
            $table->string('receipt_number', 80)->nullable()->unique();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('mpesa_payment_attempts'); }
};
