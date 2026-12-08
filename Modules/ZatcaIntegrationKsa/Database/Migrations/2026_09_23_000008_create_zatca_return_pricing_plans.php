<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('zatca_return_pricing_plans')) { return; }
        Schema::create('zatca_return_pricing_plans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('return_id')->unique();
            $table->unsignedBigInteger('sale_id')->index();
            $table->unsignedBigInteger('original_document_id');
            $table->unsignedSmallInteger('version');
            $table->json('payload');
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_return_pricing_plans');
    }
};
