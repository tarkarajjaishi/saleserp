<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    // PayDunya is a POS gateway (hosted checkout, FCFA). Added inactive and off
    // for POS; the merchant enters keys and turns it on in Payment Gateways.
    public function up(): void
    {
        if (!Schema::hasTable('external_services')
            || DB::table('external_services')->where('type', 'payment')->where('name', 'PayDunya')->exists()) {
            return;
        }
        DB::table('external_services')->insert([
            'name' => 'PayDunya',
            'type' => 'payment',
            'details' => 'Mode,Master_Key,Public_Key,Private_Key,Token;sandbox,,,,',
            'module_status' => json_encode(['pos' => false, 'ecommerce' => false]),
            'active' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('external_services')->where('type', 'payment')->where('name', 'PayDunya')->delete();
    }
};
