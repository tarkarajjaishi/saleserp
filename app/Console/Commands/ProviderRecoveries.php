<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProviderRecoveries extends Command
{
    protected $signature = 'payments:recoveries';
    protected $description = 'List unresolved provider refunds for manual provider-dashboard reconciliation (read only)';

    public function handle(): int
    {
        $rows = DB::table('provider_payment_recoveries')->where('status', 'pending_review')->orderBy('id')
            ->get(['id', 'provider', 'charge_id', 'sale_id', 'created_at']);
        $this->table(['ID', 'Provider', 'Charge', 'Sale reference ID', 'Created'], $rows->map(fn ($row) => (array) $row)->all());
        $this->line('Pending provider recoveries: '.$rows->count());
        return $rows->isEmpty() ? self::SUCCESS : self::FAILURE;
    }
}
