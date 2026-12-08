<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('zatca_sale_coupon_redemptions', function (Blueprint $table) {
            $table->unsignedBigInteger('sale_id')->primary();
            $table->unsignedBigInteger('coupon_id')->index();
            $table->text('payload');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_sale_coupon_redemptions');
    }
};
