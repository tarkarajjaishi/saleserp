<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Highest record ID per source table at the moment accounting was activated.
     * Records with a higher ID were entered after activation, whatever date they
     * carry. Existing activations keep a null value and their current rule.
     */
    public function up(): void
    {
        if (Schema::hasTable('accounting_configs') && !Schema::hasColumn('accounting_configs', 'cutover_source_ids')) {
            Schema::table('accounting_configs', function (Blueprint $table) {
                $table->json('cutover_source_ids')->nullable()->after('cutover_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('accounting_configs') && Schema::hasColumn('accounting_configs', 'cutover_source_ids')) {
            Schema::table('accounting_configs', function (Blueprint $table) {
                $table->dropColumn('cutover_source_ids');
            });
        }
    }
};
