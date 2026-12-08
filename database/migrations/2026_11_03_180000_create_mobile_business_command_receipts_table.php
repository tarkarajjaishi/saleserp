<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mobile_business_command_receipts', function (Blueprint $table) {
            $table->char('identity', 64)->primary();
            $table->char('fingerprint', 64);
            $table->string('kind', 64);
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('secondary_warehouse_id')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
            $table->index(['actor_id', 'kind', 'created_at'], 'mobile_command_actor_kind_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_business_command_receipts');
    }
};
