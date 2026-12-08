<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional per-sale inventory posting. `periodic` (the default) keeps every
     * journal unchanged; `per_sale` also posts Cost of Goods Sold for each
     * completed sale. The line columns hold the cost each journal used.
     *
     * Every column is guarded: some installations already added these columns
     * from an earlier hotfix build of this same migration.
     */
    public function up(): void
    {
        if (Schema::hasTable('accounting_configs') && !Schema::hasColumn('accounting_configs', 'inventory_posting_mode')) {
            Schema::table('accounting_configs', function (Blueprint $table) {
                $column = $table->string('inventory_posting_mode', 16)->default('periodic');
                if (Schema::hasColumn('accounting_configs', 'sales_tax_policy_effective_at')) {
                    $column->after('sales_tax_policy_effective_at');
                }
            });
        }

        foreach (['product_sales', 'product_returns'] as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'accounting_cogs')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $column = $table->decimal('accounting_cogs', 20, 4)->nullable();
                    if (Schema::hasColumn($tableName, 'total')) {
                        $column->after('total');
                    }
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['product_returns', 'product_sales'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'accounting_cogs')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('accounting_cogs');
                });
            }
        }

        if (Schema::hasTable('accounting_configs') && Schema::hasColumn('accounting_configs', 'inventory_posting_mode')) {
            Schema::table('accounting_configs', function (Blueprint $table) {
                $table->dropColumn('inventory_posting_mode');
            });
        }
    }
};
