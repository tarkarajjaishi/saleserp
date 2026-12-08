<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('zatca_charge_tax_settings', function (Blueprint $table) {
            $table->string('source', 32)->primary();
            $table->unsignedBigInteger('tax_id')->nullable();
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('zatca_charge_tax_settings'); }
};
