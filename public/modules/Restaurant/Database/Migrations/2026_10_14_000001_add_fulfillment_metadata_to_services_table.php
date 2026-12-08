<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('services')) {
            return;
        }

        Schema::table('services', function (Blueprint $table) {
            if (! Schema::hasColumn('services', 'fulfillment_type')) {
                $table->string('fulfillment_type', 32)->default('other')->after('description');
            }
            if (! Schema::hasColumn('services', 'requires_table')) {
                $table->boolean('requires_table')->default(false)->after('fulfillment_type');
            }
        });

        // One-time compatibility mapping for existing installations. Runtime
        // behavior uses the stored metadata and never assumes numeric IDs or a
        // translated/display label. Restrict the compatibility mapping to the
        // default value so a repeated deployment cannot overwrite a merchant's
        // explicit classification merely because the display name still matches.
        DB::table('services')->where('fulfillment_type', 'other')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['dine in'])->update([
            'fulfillment_type' => 'dine_in',
            'requires_table' => true,
        ]);
        DB::table('services')->where('fulfillment_type', 'other')
            ->whereRaw('LOWER(TRIM(name)) IN (?, ?)', ['take away', 'takeaway'])->update([
            'fulfillment_type' => 'takeaway',
            'requires_table' => false,
        ]);
        DB::table('services')->where('fulfillment_type', 'other')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['delivery'])->update([
            'fulfillment_type' => 'delivery',
            'requires_table' => false,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('services')) {
            return;
        }

        Schema::table('services', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['fulfillment_type', 'requires_table'],
                fn ($column) => Schema::hasColumn('services', $column)
            ));
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
