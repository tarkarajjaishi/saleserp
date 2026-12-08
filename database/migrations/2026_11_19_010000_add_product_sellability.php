<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'is_sellable')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->boolean('is_sellable')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'is_sellable')) {
            if (DB::table('products')->where('is_sellable', false)->exists()) {
                throw new RuntimeException('Internal-use product classifications must be retained. Restore the application backup to roll back.');
            }
            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('is_sellable');
            });
        }
    }
};
