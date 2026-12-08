<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_payment_recoveries', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30);
            $table->string('charge_id')->unique();
            // Deliberately no FK: the source transaction may have rolled back.
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->string('status', 30)->default('pending_review')->index();
            $table->string('refund_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('provider_payment_recoveries') &&
            \Illuminate\Support\Facades\DB::table('provider_payment_recoveries')->where('status', 'pending_review')->exists()) {
            throw new RuntimeException('Resolve and archive pending provider recoveries before rollback.');
        }
        Schema::dropIfExists('provider_payment_recoveries');
    }
};
