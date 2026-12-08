<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'zatca_registration_scheme' => fn (Blueprint $table) => $table->string('zatca_registration_scheme', 10)->nullable()->after('tax_no'),
            'zatca_registration_number' => fn (Blueprint $table) => $table->string('zatca_registration_number', 20)->nullable()->after('zatca_registration_scheme'),
            'zatca_building_number' => fn (Blueprint $table) => $table->string('zatca_building_number', 4)->nullable()->after('address'),
            'zatca_additional_number' => fn (Blueprint $table) => $table->string('zatca_additional_number', 4)->nullable()->after('zatca_building_number'),
            'zatca_district' => fn (Blueprint $table) => $table->string('zatca_district')->nullable()->after('zatca_additional_number'),
        ];

        foreach ($columns as $name => $definition) {
            if (! Schema::hasColumn('customers', $name)) {
                Schema::table('customers', $definition);
            }
        }
    }

    public function down(): void
    {
        $columns = collect([
            'zatca_registration_scheme',
            'zatca_registration_number',
            'zatca_building_number',
            'zatca_additional_number',
            'zatca_district',
        ])->filter(fn (string $column): bool => Schema::hasColumn('customers', $column))->all();

        if ($columns !== []) {
            Schema::table('customers', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
