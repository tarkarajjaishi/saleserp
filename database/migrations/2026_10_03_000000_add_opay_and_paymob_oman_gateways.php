<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $now = now();
        $gateways = [
            'OPay' => 'Mode,Merchant_ID,Public_Key,Secret_Key,Country;test,,,,NG',
            'Paymob Oman' => 'Mode,Secret_Key,Public_Key,Integration_IDs,HMAC_Secret;test,,,,',
        ];
        foreach ($gateways as $name => $details) {
            if (!DB::table('external_services')->where('type', 'payment')->where('name', $name)->exists()) {
                DB::table('external_services')->insert([
                    'name' => $name, 'type' => 'payment', 'details' => $details,
                    'module_status' => json_encode(['ecommerce' => true, 'pos' => false]),
                    'active' => 0, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
    public function down(): void
    {
        DB::table('external_services')->whereIn('name', ['OPay', 'Paymob Oman'])->delete();
    }
};
