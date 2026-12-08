<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\ReceivableReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Read-only candidate detector. It never repairs or exports customer identity. */
final class AuditSaleCheckoutPayments extends Command
{
    protected $signature = 'sales:audit-checkout-payments
        {--expect-database= : Exact database name already selected by this process}
        {--expect-tenant-id= : Required in an active SaaS tenant context}
        {--sale-id= : Restrict the scan to one sale ID}
        {--max-findings=1000 : Maximum finding rows printed}';

    protected $description = 'Read-only review of possible Credit Sale receipts and sale/payment mismatches';

    public function handle(ReceivableReconciliationService $receivables): int
    {
        $expected = trim((string) $this->option('expect-database'));
        $actual = DB::connection()->getDatabaseName();
        if ($expected === '' || $expected !== $actual) {
            $this->error('Refusing audit: --expect-database must exactly match the active connection.');
            return self::FAILURE;
        }
        if (config('database.connections.saleprosaas_landlord')) {
            $tenantId = function_exists('tenant') ? tenant('id') : null;
            if (!$tenantId || (string) $tenantId !== (string) $this->option('expect-tenant-id')) {
                $this->error('Refusing SaaS audit without an initialized, matching tenant context.');
                return self::FAILURE;
            }
        }

        $saleId = $this->option('sale-id');
        if ($saleId !== null && (!ctype_digit((string) $saleId) || (int) $saleId < 1)) {
            $this->error('--sale-id must be a positive integer.');
            return self::FAILURE;
        }
        $max = (int) $this->option('max-findings');
        if ($max < 1 || $max > 10000) {
            $this->error('--max-findings must be between 1 and 10000.');
            return self::FAILURE;
        }
        $reported = $candidates = $scanned = 0;
        $query = DB::table('sales')->select('id', 'grand_total', 'paid_amount', 'payment_status')
            ->whereNull('deleted_at');
        if ($saleId !== null) $query->where('id', (int) $saleId);

        $query->chunkById(250, function ($sales) use ($receivables, $max, &$reported, &$candidates, &$scanned) {
            $ids = $sales->pluck('id')->all();
            $payments = DB::table('payments')
                ->whereIn('sale_id', $ids)
                ->whereNull('purchase_id')->whereNull('purchase_return_id')->whereNull('return_id')
                ->where(function ($q) {
                    $q->whereNull('accounting_status')
                        ->orWhereNotIn('accounting_status', ['reversed', 'voided']);
                })
                ->get(['id', 'sale_id', 'amount', 'paying_method'])
                ->groupBy('sale_id');
            $balances = $receivables->invoiceBalances($ids);

            foreach ($sales as $sale) {
                $scanned++;
                $receipts = $payments->get($sale->id, collect());
                $receiptTotal = '0.0000';
                foreach ($receipts as $payment) {
                    $receiptTotal = bcadd($receiptTotal, (string) $payment->amount, 4);
                    if (strtolower(trim((string) $payment->paying_method)) !== 'credit_sale') continue;
                    $this->emitFinding('credit_sale_recorded_as_receipt', $sale->id, $payment->id,
                        (string) $payment->amount, $max, $reported, $candidates);

                    $journal = DB::table('journal_entries as j')
                        ->where('j.source_type', Payment::class)->where('j.source_id', $payment->id)
                        ->whereNull('j.related_journal_entry_id')
                        ->whereNotExists(function ($q) {
                            $q->selectRaw('1')->from('journal_entries as reversal')
                                ->whereColumn('reversal.related_journal_entry_id', 'j.id');
                        })->first(['j.id']);
                    if ($journal) {
                        $debit = (string) DB::table('journal_lines')
                            ->where('journal_entry_id', $journal->id)->sum('debit');
                        $this->emitFinding('false_cash_journal_candidate', $sale->id, $payment->id,
                            $debit, $max, $reported, $candidates);
                    }
                }
                if (bccomp($receiptTotal, (string) $sale->grand_total, 4) > 0) {
                    $this->emitFinding('receipts_exceed_invoice', $sale->id, null,
                        bcsub($receiptTotal, (string) $sale->grand_total, 4), $max, $reported, $candidates);
                }
                $balance = $balances->get($sale->id);
                if ((int) $sale->payment_status === 4 && $balance && (float) $balance->due > 0.0001) {
                    $this->emitFinding('paid_status_with_outstanding_due', $sale->id, null,
                        (string) $balance->due, $max, $reported, $candidates);
                }
                if ($receipts->isNotEmpty()
                    && bccomp((string) $sale->paid_amount, $receiptTotal, 4) !== 0) {
                    $this->emitFinding('sale_header_receipt_mismatch', $sale->id, null,
                        bcsub((string) $sale->paid_amount, $receiptTotal, 4), $max, $reported, $candidates);
                }
            }
        });
        $this->line(json_encode([
            'type' => 'summary', 'database' => $actual, 'sales_scanned' => $scanned,
            'candidate_findings' => $candidates, 'findings_printed' => $reported,
            'truncated' => $candidates > $reported,
        ], JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }

    private function emitFinding(string $type, int $saleId, ?int $paymentId, string $amount,
        int $max, int &$reported, int &$candidates): void
    {
        $candidates++;
        if ($reported >= $max) return;
        $this->line(json_encode([
            'type' => $type, 'sale_id' => $saleId, 'payment_id' => $paymentId,
            'amount' => $amount, 'action' => 'Review source receipts, returns and journal reversals; do not auto-repair.',
        ], JSON_THROW_ON_ERROR));
        $reported++;
    }
}
