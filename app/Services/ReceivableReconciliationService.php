<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReceivableReconciliationService
{
    public const DRAFT_STATUS = 3;

    /** Signed invoice-currency balances for display and collection decisions. */
    public function invoiceBalances(array $saleIds): \Illuminate\Support\Collection
    {
        return $this->joinBalanceComponents(DB::table('sales')->whereIn('sales.id', $saleIds))
            ->select('sales.id', 'sales.grand_total')
            ->selectRaw($this->dueExpression().' AS due, '.$this->paidExpression().' AS net_paid')
            ->selectRaw('COALESCE(ar_returns.returned_amount, 0) AS returned, COALESCE(ar_refunds.refunded_amount, 0) AS refunded')
            ->get()->keyBy('id');
    }

    public function invoiceDue(int $saleId): float
    {
        $balance = $this->invoiceBalances([$saleId])->get($saleId);
        if (!$balance) throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Sale unavailable.');
        return (float) $balance->due;
    }

    public function canCollect(\App\Models\Sale $sale): bool
    {
        return !$sale->deleted_at && !$sale->voided_at
            && in_array((int) $sale->sale_status, [1, 2, 4, 5, 6, 7], true)
            && !in_array($sale->accounting_status, ['reversed', 'voided'], true);
    }

    /**
     * Add the canonical return/refund aggregates used by every web A/R view.
     * Per-invoice amounts retain the sale currency; customer-level balances
     * normalize invoice dues to base currency using the stored transaction rate.
     * Optional scopes are for read-only diagnostics after complete child-set
     * preflight. A partial payment ID set must never drive collection decisions.
     */
    public function joinBalanceComponents(Builder $query, string $salesAlias = 'sales', ?array $saleIds = null, ?array $paymentIds = null): Builder
    {
        $returns = DB::table('returns')
            ->selectRaw('sale_id, SUM(grand_total) as returned_amount')
            ->whereNotNull('sale_id')
            ->where(function (Builder $query) {
                $query->whereNull('accounting_status')
                    ->orWhereNotIn('accounting_status', ['reversed', 'voided']);
            })
            ->groupBy('sale_id');

        $refunds = DB::table('payments')
            ->join('returns', 'returns.id', '=', 'payments.return_id')
            ->selectRaw('COALESCE(returns.sale_id, payments.sale_id) as sale_id, SUM(payments.amount) as refunded_amount')
            ->whereNotNull('return_id')
            ->where(function (Builder $query) {
                $query->whereNotNull('returns.sale_id')
                    ->orWhereNotNull('payments.sale_id');
            })
            ->where(function (Builder $query) {
                $query->whereNull('payments.accounting_status')
                    ->orWhereNotIn('payments.accounting_status', ['reversed', 'voided']);
            })
            ->groupByRaw('COALESCE(returns.sale_id, payments.sale_id)');

        // Canonical payment saves keep sales.paid_amount NET of refunds. Prefer
        // the receipt ledger so a refund is not added a second time. Preserve
        // header fallback for legacy sales without collection receipts.
        $isRefund = "(payments.return_id IS NOT NULL OR LOWER(COALESCE(payments.paying_method, '')) LIKE '%refund%')";
        $invoiceAmount = '(CASE WHEN COALESCE(payments.currency_id, receipt_sale.currency_id) = receipt_sale.currency_id'
            .' THEN payments.amount ELSE payments.amount / COALESCE(NULLIF(payments.exchange_rate, 0), 1)'
            .' * COALESCE(NULLIF(receipt_sale.exchange_rate, 0), 1) END)';
        $receipts = DB::table('payments')
            ->leftJoin('returns as receipt_return', 'receipt_return.id', '=', 'payments.return_id')
            ->join('sales as receipt_sale', 'receipt_sale.id', '=', DB::raw('COALESCE(receipt_return.sale_id, payments.sale_id)'))
            ->where(function (Builder $query) {
                $query->whereNull('payments.accounting_status')
                    ->orWhereNotIn('payments.accounting_status', ['reversed', 'voided']);
            })
            ->selectRaw('receipt_sale.id AS sale_id, SUM(CASE WHEN '.$isRefund.' THEN 0 ELSE 1 END) AS collection_count')
            ->selectRaw('SUM(CASE WHEN '.$isRefund.' THEN -'.$invoiceAmount.' ELSE '.$invoiceAmount.' END) AS net_paid')
            ->groupBy('receipt_sale.id');

        // Optional support scope keeps aggregate work inside a preflighted page.
        // Existing callers retain their original behavior.
        if ($saleIds !== null) {
            $returns->whereIn('sale_id', $saleIds);
            $refunds->whereIn(DB::raw('COALESCE(returns.sale_id, payments.sale_id)'), $saleIds);
            $receipts->whereIn('receipt_sale.id', $saleIds);
        }
        if ($paymentIds !== null) {
            $refunds->whereIn('payments.id', $paymentIds);
            $receipts->whereIn('payments.id', $paymentIds);
        }

        return $query
            ->leftJoinSub($receipts, 'ar_receipts', 'ar_receipts.sale_id', '=', "{$salesAlias}.id")
            ->leftJoinSub($returns, 'ar_returns', 'ar_returns.sale_id', '=', "{$salesAlias}.id")
            ->leftJoinSub($refunds, 'ar_refunds', 'ar_refunds.sale_id', '=', "{$salesAlias}.id");
    }

    public function dueExpression(string $salesAlias = 'sales'): string
    {
        return "(COALESCE({$salesAlias}.grand_total, 0) - ".$this->paidExpression($salesAlias)
            .' - COALESCE(ar_returns.returned_amount, 0)'
            .')';
    }

    /** Net collections applied to an invoice, after any return refund. */
    public function paidExpression(string $salesAlias = 'sales'): string
    {
        return "(CASE WHEN COALESCE(ar_receipts.collection_count, 0) > 0"
            ." THEN ar_receipts.net_paid ELSE COALESCE({$salesAlias}.paid_amount, 0) - COALESCE(ar_refunds.refunded_amount, 0) END)";
    }

    public function salesQuery(?int $customerId = null, ?int $excludeSaleId = null, ?array $warehouseIds = null): Builder
    {
        $query = DB::table('sales')
            ->whereNull('sales.deleted_at')
            ->where('sales.sale_status', '!=', self::DRAFT_STATUS)
            ->whereNull('sales.voided_at')
            ->where(function (Builder $query) {
                $query->whereNull('sales.accounting_status')
                    ->orWhereNotIn('sales.accounting_status', ['reversed', 'voided']);
            })
            ->where(function (Builder $query) {
                $query->whereNull('sales.sale_type')
                    ->orWhereRaw('LOWER(sales.sale_type) <> ?', ['opening balance']);
            });

        if ($customerId !== null) {
            $query->where('sales.customer_id', $customerId);
        }
        if ($excludeSaleId !== null) {
            $query->where('sales.id', '!=', $excludeSaleId);
        }
        if ($warehouseIds !== null) {
            if (empty($warehouseIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('sales.warehouse_id', $warehouseIds);
            }
        }

        return $this->joinBalanceComponents($query);
    }

    private function baseAmountExpression(string $amount, string $alias): string
    {
        $baseId = (int) app(\App\Services\Accounting\CurrencyNormalizationService::class)->getBaseCurrencyId();
        return "(CASE WHEN COALESCE({$alias}.currency_id, {$baseId}) = {$baseId} THEN ({$amount})"
            ." ELSE ({$amount}) / NULLIF({$alias}.exchange_rate, 0) END)";
    }

    private function baseDueExpression(): string
    {
        return $this->baseAmountExpression($this->dueExpression(), 'sales');
    }

    private function assertBaseCurrencyRates(Builder $query, string $alias): void
    {
        $baseId = (int) app(\App\Services\Accounting\CurrencyNormalizationService::class)->getBaseCurrencyId();
        $invalid = (clone $query)->where("{$alias}.currency_id", '!=', $baseId)
            ->where(function (Builder $query) use ($alias) {
                $query->whereNull("{$alias}.exchange_rate")->orWhere("{$alias}.exchange_rate", '<=', 0);
            })->exists();
        if ($invalid) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'exchange_rate' => 'A historical foreign-currency balance requires a valid transaction exchange rate. Reconcile its source before continuing.',
            ]);
        }
    }

    /**
     * Receivable-bearing sales, including synthetic customer opening-balance sales.
     * Use this for payment allocation. Reporting salesQuery() intentionally excludes
     * opening balances so they are not presented as normal sales revenue/activity.
     */
    public function receivableSalesQuery(?int $customerId = null, ?array $warehouseIds = null): Builder
    {
        $query = DB::table('sales')
            ->whereNull('sales.deleted_at')
            ->where('sales.sale_status', '!=', self::DRAFT_STATUS)
            ->whereNull('sales.voided_at')
            ->where(function (Builder $query) {
                $query->whereNull('sales.accounting_status')
                    ->orWhereNotIn('sales.accounting_status', ['reversed', 'voided']);
            });

        if ($customerId !== null) {
            $query->where('sales.customer_id', $customerId);
        }
        if ($warehouseIds !== null) {
            if (empty($warehouseIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('sales.warehouse_id', $warehouseIds);
            }
        }

        return $this->joinBalanceComponents($query);
    }

    private function syntheticOpeningBalanceDue(?int $customerId = null, ?array $warehouseIds = null): float
    {
        return (float) $this->receivableSalesQuery($customerId, $warehouseIds)
            ->whereRaw("LOWER(COALESCE(sales.sale_type, '')) = ?", ['opening balance'])
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'sales'))
            ->selectRaw('COALESCE(SUM('.$this->baseDueExpression().'), 0) as balance')
            ->value('balance');
    }

    private function hasSyntheticOpeningBalance(?int $customerId = null, ?array $warehouseIds = null): bool
    {
        return $this->receivableSalesQuery($customerId, $warehouseIds)
            ->whereRaw("LOWER(COALESCE(sales.sale_type, '')) = ?", ['opening balance'])
            ->exists();
    }

    public function operationalBalance(?int $customerId = null, ?int $excludeSaleId = null, ?array $warehouseIds = null): float
    {
        if ($customerId !== null && $excludeSaleId === null) {
            $balances = $this->operationalBalances([$customerId], $warehouseIds);
            return $balances[$customerId] ?? 0.0;
        }

        $sales = (float) $this->salesQuery($customerId, $excludeSaleId, $warehouseIds)
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'sales'))
            ->selectRaw('COALESCE(SUM('.$this->baseDueExpression().'), 0) as balance')
            ->value('balance');

        // Modern SalePro stores customer opening balances both on the customer and as
        // a synthetic `Opening balance` sale. Use the synthetic sale's outstanding
        // amount when it exists so payments can settle it naturally. Fall back to the
        // customer field only for unrestricted legacy rows that have no synthetic sale.
        $hasSyntheticOpening = $this->hasSyntheticOpeningBalance($customerId, $warehouseIds);
        $opening = $hasSyntheticOpening
            ? $this->syntheticOpeningBalanceDue($customerId, $warehouseIds)
            : ($warehouseIds === null
                ? (float) DB::table('customers')
                ->when($customerId !== null, fn (Builder $query) => $query->where('id', $customerId))
                ->sum('opening_balance')
                : 0.0);

        // Older SalePro returns can be customer-linked without a sale_id. They
        // cannot be allocated to an individual sale report, but they remain a
        // real customer receivable adjustment and must not disappear from the
        // customer/credit-limit balance.
        $standaloneReturns = DB::table('returns')
            ->whereNull('sale_id')
            ->where(function (Builder $query) {
                $query->whereNull('accounting_status')
                    ->orWhereNotIn('accounting_status', ['reversed', 'voided']);
            })
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->when($warehouseIds !== null, function (Builder $query) use ($warehouseIds) {
                if (empty($warehouseIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('warehouse_id', $warehouseIds);
                }
            });
        $standaloneReturned = (float) (clone $standaloneReturns)
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'returns'))
            ->selectRaw('SUM('.$this->baseAmountExpression('returns.grand_total', 'returns').') AS total')->value('total');

        $standaloneRefunded = (float) DB::table('payments')
            ->join('returns', 'returns.id', '=', 'payments.return_id')
            ->whereNull('returns.sale_id')
            ->where(function (Builder $query) {
                $query->whereNull('payments.accounting_status')
                    ->orWhereNotIn('payments.accounting_status', ['reversed', 'voided']);
            })
            ->when($customerId !== null, fn (Builder $query) => $query->where('returns.customer_id', $customerId))
            ->when($warehouseIds !== null, function (Builder $query) use ($warehouseIds) {
                if (empty($warehouseIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('returns.warehouse_id', $warehouseIds);
                }
            })
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'payments'))
            ->selectRaw('SUM('.$this->baseAmountExpression('payments.amount', 'payments').') AS total')->value('total');

        return round($sales + $opening - $standaloneReturned + $standaloneRefunded, 4);
    }

    /**
     * Batch calculation of operational due balances for multiple customers.
     * Returns an associative array of [customer_id => due_balance].
     *
     * @param int[] $customerIds
     * @param array<int>|null $warehouseIds
     * @return array<int, float>
     */
    public function operationalBalances(array $customerIds = [], ?array $warehouseIds = null): array
    {
        if (empty($customerIds)) {
            return [];
        }

        // 1. Sales balance per customer
        $salesBalances = $this->salesQuery(null, null, $warehouseIds)
            ->whereIn('sales.customer_id', $customerIds)
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'sales'))
            ->selectRaw('sales.customer_id, COALESCE(SUM('.$this->baseDueExpression().'), 0) as balance')
            ->groupBy('sales.customer_id')
            ->pluck('balance', 'customer_id')
            ->all();

        // 2. Opening balance due per customer. Prefer the synthetic opening-balance
        // sale when present so receipts against it reduce the displayed receivable.
        // Legacy customer-level openings are omitted for warehouse-scoped requests.
        $openingSaleBalances = $this->receivableSalesQuery(null, $warehouseIds)
            ->whereIn('sales.customer_id', $customerIds)
            ->whereRaw("LOWER(COALESCE(sales.sale_type, '')) = ?", ['opening balance'])
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'sales'))
            ->selectRaw('sales.customer_id, COALESCE(SUM('.$this->baseDueExpression().'), 0) as balance')
            ->groupBy('sales.customer_id')
            ->pluck('balance', 'customer_id')
            ->all();

        $openingSaleCustomers = $this->receivableSalesQuery(null, $warehouseIds)
            ->whereIn('sales.customer_id', $customerIds)
            ->whereRaw("LOWER(COALESCE(sales.sale_type, '')) = ?", ['opening balance'])
            ->distinct()
            ->pluck('sales.customer_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        $legacyOpeningBalances = [];
        if ($warehouseIds === null) {
            $legacyOpeningBalances = DB::table('customers')
                ->whereIn('id', $customerIds)
                ->pluck('opening_balance', 'id')
                ->all();
        }

        // 3. Standalone returns per customer
        $standaloneReturns = DB::table('returns')
            ->whereNull('sale_id')
            ->whereIn('customer_id', $customerIds)
            ->where(function (Builder $query) {
                $query->whereNull('accounting_status')
                    ->orWhereNotIn('accounting_status', ['reversed', 'voided']);
            })
            ->when($warehouseIds !== null, function (Builder $query) use ($warehouseIds) {
                if (empty($warehouseIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('warehouse_id', $warehouseIds);
                }
            })
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'returns'))
            ->selectRaw('customer_id, COALESCE(SUM('.$this->baseAmountExpression('returns.grand_total', 'returns').'), 0) as returned')
            ->groupBy('customer_id')
            ->pluck('returned', 'customer_id')
            ->all();

        // 4. Standalone refunds per customer
        $standaloneRefunds = DB::table('payments')
            ->join('returns', 'returns.id', '=', 'payments.return_id')
            ->whereNull('returns.sale_id')
            ->whereIn('returns.customer_id', $customerIds)
            ->where(function (Builder $query) {
                $query->whereNull('payments.accounting_status')
                    ->orWhereNotIn('payments.accounting_status', ['reversed', 'voided']);
            })
            ->when($warehouseIds !== null, function (Builder $query) use ($warehouseIds) {
                if (empty($warehouseIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('returns.warehouse_id', $warehouseIds);
                }
            })
            ->tap(fn (Builder $query) => $this->assertBaseCurrencyRates($query, 'payments'))
            ->selectRaw('returns.customer_id, COALESCE(SUM('.$this->baseAmountExpression('payments.amount', 'payments').'), 0) as refunded')
            ->groupBy('returns.customer_id')
            ->pluck('refunded', 'customer_id')
            ->all();

        $result = [];
        foreach ($customerIds as $id) {
            $s = (float) ($salesBalances[$id] ?? 0.0);
            $o = isset($openingSaleCustomers[(int) $id])
                ? (float) ($openingSaleBalances[$id] ?? 0.0)
                : (float) ($legacyOpeningBalances[$id] ?? 0.0);
            $ret = (float) ($standaloneReturns[$id] ?? 0.0);
            $ref = (float) ($standaloneRefunds[$id] ?? 0.0);

            $result[$id] = round($s + $o - $ret + $ref, 4);
        }

        return $result;
    }
}
