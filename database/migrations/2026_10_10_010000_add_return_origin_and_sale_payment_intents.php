<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedTinyInteger('return_origin_status')->nullable();
        });
        Schema::create('sale_payment_intents', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('user_id');
            $table->char('key_hash', 64);
            $table->char('fingerprint', 64);
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('pending_collection_id')->nullable();
            $table->text('result');
            $table->timestamps();
            $table->unique(['sale_id', 'user_id', 'key_hash'], 'sale_payment_intent_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payment_intents');
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('return_origin_status'));
    }
};
