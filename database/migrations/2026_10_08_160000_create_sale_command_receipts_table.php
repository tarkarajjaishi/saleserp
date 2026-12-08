<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sale_command_receipts', function (Blueprint $table) {
            $table->id();
            $table->char('identity', 64)->unique();
            $table->char('fingerprint', 64);
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('sale_id')->nullable()->index();
            $table->json('result')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_command_receipts');
    }
};
