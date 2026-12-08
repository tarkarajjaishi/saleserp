<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('external_collection_receipts', function (Blueprint $table) {
            $table->id();
            $table->char('identity', 64)->unique();
            $table->char('order_identity', 64)->unique();
            $table->char('fingerprint', 64);
            $table->string('source', 191);
            $table->string('provider', 100);
            $table->string('order_reference', 191);
            $table->string('payment_reference', 191);
            $table->char('evidence_sha256', 64);
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('accounting_account_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('amount', 20, 4);
            $table->unsignedBigInteger('sale_id')->nullable()->index();
            $table->unsignedBigInteger('payment_id')->nullable()->unique();
            $table->json('result')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('External collection identities must be retained. Disable ingestion and roll back code only.');
    }
};
