<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('name_2')->nullable()->after('name');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('name_2')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('name_2');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('name_2');
        });
    }
};
