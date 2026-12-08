<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('product_damage_stocks', 'product_batch_id')) {
            Schema::table('product_damage_stocks', function (Blueprint $table) {
                $table->unsignedInteger('product_batch_id')->nullable()->after('variant_id');
            });
        }

        if (!Schema::hasColumn('product_damage_stocks', 'imei_number')) {
            Schema::table('product_damage_stocks', function (Blueprint $table) {
                $table->text('imei_number')->nullable()->after('product_batch_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_damage_stocks', 'imei_number')) {
            Schema::table('product_damage_stocks', function (Blueprint $table) {
                $table->dropColumn('imei_number');
            });
        }

        if (Schema::hasColumn('product_damage_stocks', 'product_batch_id')) {
            Schema::table('product_damage_stocks', function (Blueprint $table) {
                $table->dropColumn('product_batch_id');
            });
        }
    }
};
