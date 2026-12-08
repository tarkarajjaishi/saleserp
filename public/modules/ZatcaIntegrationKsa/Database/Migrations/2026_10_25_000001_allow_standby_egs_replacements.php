<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('zatca_egs_units')) { return; }
        if (! Schema::hasColumn('zatca_egs_units', 'replaces_egs_unit_id')) {
            Schema::table('zatca_egs_units', function (Blueprint $table): void {
                // One successor per generation; nullable for pre-existing units.
                $table->unsignedBigInteger('replaces_egs_unit_id')->nullable()->unique('zatca_egs_replacement_unique');
            });
        }
        if (Schema::hasIndex('zatca_egs_units', 'zatca_egs_warehouse_environment_unique')) {
            Schema::table('zatca_egs_units', fn (Blueprint $table) => $table->dropUnique('zatca_egs_warehouse_environment_unique'));
        }
        // No credentials, active flags, counters or historical document links change.
    }

    public function down(): void
    {
        if (! Schema::hasTable('zatca_egs_units')) { return; }
        if (DB::table('zatca_egs_units')->select('warehouse_id', 'environment')
            ->groupBy('warehouse_id', 'environment')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot remove EGS history support while replacement generations exist. No rows were deleted.');
        }
        if (! Schema::hasIndex('zatca_egs_units', 'zatca_egs_warehouse_environment_unique')) {
            Schema::table('zatca_egs_units', fn (Blueprint $table) => $table->unique(['warehouse_id', 'environment'], 'zatca_egs_warehouse_environment_unique'));
        }
        if (Schema::hasColumn('zatca_egs_units', 'replaces_egs_unit_id')) {
            Schema::table('zatca_egs_units', function (Blueprint $table): void {
                $table->dropUnique('zatca_egs_replacement_unique');
                $table->dropColumn('replaces_egs_unit_id');
            });
        }
    }
};
