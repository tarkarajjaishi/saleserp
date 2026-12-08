<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table) {
            $table->unsignedTinyInteger('minor_unit_digits')->nullable()->after('symbol');
            $table->string('minor_unit_singular', 50)->nullable()->after('minor_unit_digits');
            $table->string('minor_unit_plural', 50)->nullable()->after('minor_unit_singular');
        });
    }

    public function down(): void
    {
        Schema::table('currencies', function (Blueprint $table) {
            $table->dropColumn(['minor_unit_digits', 'minor_unit_singular', 'minor_unit_plural']);
        });
    }
};
