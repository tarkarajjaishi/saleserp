<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('zatca_sale_pricing_plans')) { return; }
        Schema::create('zatca_sale_pricing_plans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_id')->unique();
            $table->unsignedSmallInteger('version');
            $table->json('payload');
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_sale_pricing_plans');
    }
};
