<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('restaurant_table_transfers')) return;
        Schema::create('restaurant_table_transfers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('sale_id')->index();
            $table->unsignedBigInteger('from_table_id');
            $table->unsignedBigInteger('to_table_id');
            $table->unsignedInteger('transferred_by');
            $table->timestamp('transferred_at');
            $table->timestamps();
            $table->foreign('sale_id')->references('id')->on('sales')->cascadeOnDelete();
            $table->foreign('from_table_id')->references('id')->on('tables');
            $table->foreign('to_table_id')->references('id')->on('tables');
            $table->foreign('transferred_by')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_table_transfers');
    }
};
