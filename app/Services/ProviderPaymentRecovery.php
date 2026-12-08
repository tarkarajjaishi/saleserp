<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

class ProviderPaymentRecovery
{
    private function connection(): Connection
    {
        // A caller can own an outer transaction. Recovery must survive its rollback.
        $name = 'provider_recovery';
        // Resolve the active tenant connection, including runtime database switches.
        $configuration = DB::connection()->getConfig();
        DB::purge($name);
        config(['database.connections.'.$name => $configuration]);
        return DB::connection($name);
    }

    public function pending(string $chargeId, ?int $saleId): void
    {
        $this->connection()->table('provider_payment_recoveries')->insertOrIgnore([
            'provider' => 'stripe', 'charge_id' => $chargeId, 'sale_id' => $saleId,
            'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function refunded(string $chargeId, ?string $refundId): void
    {
        $this->connection()->table('provider_payment_recoveries')->where('charge_id', $chargeId)->update([
            'status' => 'refunded', 'refund_id' => $refundId, 'updated_at' => now(),
        ]);
    }
}
