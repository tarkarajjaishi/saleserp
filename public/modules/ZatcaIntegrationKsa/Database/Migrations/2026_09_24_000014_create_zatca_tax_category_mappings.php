<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('zatca_tax_category_mappings')) { return; }
        Schema::create('zatca_tax_category_mappings', function (Blueprint $table): void {
            $table->unsignedBigInteger('tax_id')->primary();
            $table->string('category', 1);
            $table->string('reason_code', 32)->nullable();
            $table->string('reason_text', 500)->nullable();
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('zatca_tax_category_mappings'); }
};
