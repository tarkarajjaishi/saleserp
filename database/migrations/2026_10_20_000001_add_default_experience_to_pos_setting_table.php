<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_setting', function (Blueprint $table) {
            $table->string('default_experience', 20)->default('classic')->after('warehouse_id');
        });
    }

    public function down(): void
    {
        Schema::table('pos_setting', function (Blueprint $table) {
            $table->dropColumn('default_experience');
        });
    }
};
