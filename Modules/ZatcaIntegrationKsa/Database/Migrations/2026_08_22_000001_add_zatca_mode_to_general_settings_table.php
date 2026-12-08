<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('general_settings', 'zatca_mode')) {
            Schema::table('general_settings', function (Blueprint $table): void {
                $table->string('zatca_mode', 20)->default('disabled')->after('is_zatca');
            });

            DB::table('general_settings')
                ->where('is_zatca', true)
                ->update(['zatca_mode' => 'phase1']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('general_settings', 'zatca_mode')) {
            Schema::table('general_settings', function (Blueprint $table): void {
                $table->dropColumn('zatca_mode');
            });
        }
    }
};
