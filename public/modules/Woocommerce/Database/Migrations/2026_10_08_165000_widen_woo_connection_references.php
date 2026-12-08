<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Legacy signed tinyints rejected real identities above 127. Preserve values/nulls.
        Schema::table('woocommerce_settings',function(Blueprint $table) {
            foreach(['warehouse_id','customer_group_id','biller_id'] as $name) $table->bigInteger($name)->nullable()->change();
        });
    }
    public function down(): void
    {
        throw new RuntimeException('Reference narrowing could lose valid identities; retain widened columns during rollback.');
    }
};
