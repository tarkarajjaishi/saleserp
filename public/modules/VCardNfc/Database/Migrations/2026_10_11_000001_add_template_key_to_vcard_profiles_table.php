<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vcard_profiles', function (Blueprint $table) {
            // Null retains the existing SalePro renderer for all existing profiles.
            $table->string('template_key', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vcard_profiles', function (Blueprint $table) {
            $table->dropColumn('template_key');
        });
    }
};
