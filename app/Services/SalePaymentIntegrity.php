<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Returns;
use App\Models\Sale;
use App\Services\Accounting\CurrencyNormalizationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sale row is the serialization point for receipts and refunds. */
class SalePaymentIntegrity
{
    public function financialChanged(Payment $payment): bool
    {
        foreach (['amount', 'exchange_rate'] as $field) {
            $scale = $field === 'exchange_rate' ? 8 : 4;
            if (bccomp((string) ($payment->getRawOriginal($field) ?? 0), (string) ($payment->$field ?? 0), $scale) !== 0) return true;
        }
        foreach (['paying_method', 'account_id', 'currency_id'] as $field) {
            if ((string) $payment->getRawOriginal($field) !== (string) $payment->$field) return true;
        }
        return $payment->isDirty('payment_at');
    }

    public function money(mixed $value): string
    {
        try {
            return app(CurrencyNormalizationService::class)->normalizeBaseAmount($value);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['amount' => __('integrity.payment_amount')]);
        }
    }

    public function lockSale(int $id): Sale
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Payment validation requires a transaction.');
        }
        $sale = Sale::whereKey($id)->lockForUpdate()->firstOrFail();
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id);
        return $sale;
    }

    public function validate(Payment $payment, Sale $sale): void
    {
        // A single payment cannot be both a sale-side and purchase-side event.
        if ($payment->purchase_id !== null || $payment->purchase_return_id !== null) {
            throw ValidationException::withMessages(['sale_id' => 'A purchase-linked payment cannot be posted against a sale.']);
        }
        if (!$payment->return_id && !app(ReceivableReconciliationService::class)->canCollect($sale)) {
            throw ValidationException::withMessages(['sale_id' => 'This sale cannot receive a collection.']);
        }
        if (!$payment->return_id && str_contains(strtolower((string) $payment->paying_method), 'refund')) {
            throw ValidationException::withMessages(['paying_method' => 'Refunds require an identified sale return.']);
        }
        if (in_array(strtolower(trim((string) $payment->paying_method)),
            ['credit_sale', 'credit sale', 'credit', 'due'], true)) {
            throw ValidationException::withMessages([
                'paying_method' => 'Credit Sale is an outstanding balance, not a received payment.',
            ]);
        }
        $amount = $this->money($payment->amount);
        if (bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['amount' => __('integrity.payment_amount')]);
        }
        $returns = Returns::where('sale_id', $sale->id)->orderBy('id')->lockForUpdate()->get();
        $payments = $this->lockedSalePayments($sale, $returns->pluck('id'));
        $collected = $refunded = $allocated = '0.0000';
        foreach ($payments as $existing) {
            if ($existing->id === $payment->id || in_array($existing->accounting_status, ['reversed', 'voided'], true)) continue;
            // GL failure does not mean cash was not collected. Operational
            // payments remain effective until explicitly reversed or removed.
            $base = $this->base($existing->amount, $existing->currency_id ?? $sale->currency_id, $existing->exchange_rate ?? $sale->exchange_rate);
            if ($existing->return_id || str_contains(strtolower((string) $existing->paying_method), 'refund')) {
                $refunded = bcadd($refunded, $base, 4);
                if ((int) $existing->return_id === (int) $payment->return_id) $allocated = bcadd($allocated, $base, 4);
            } else {
                $collected = bcadd($collected, $base, 4);
            }
        }
        $proposed = $this->base($amount, $payment->currency_id ?? $sale->currency_id, $payment->exchange_rate ?? $sale->exchange_rate);
        $returned = '0.0000';
        foreach ($returns as $return) {
            if (!in_array($return->accounting_status, ['reversed', 'voided'], true)) {
                $returned = bcadd($returned, $this->base($return->grand_total, $return->currency_id, $return->exchange_rate), 4);
            }
        }
        if ($payment->return_id) {
            $current = $returns->firstWhere('id', $payment->return_id);
            if (!$current || in_array($current->accounting_status, ['reversed', 'voided'], true) || strcasecmp((string) $payment->paying_method, 'Deposit') === 0) {
                throw ValidationException::withMessages(['refund_amount' => __('integrity.refund_amount')]);
            }
            $limits = [
                bcsub($this->base($current->grand_total, $current->currency_id, $current->exchange_rate), $allocated, 4),
                bcsub($returned, $refunded, 4),
                bcsub($collected, $refunded, 4),
            ];
            foreach ($limits as $limit) {
                if (bccomp($proposed, $limit, 4) > 0) throw ValidationException::withMessages(['refund_amount' => __('integrity.refund_amount')]);
            }
        } else {
            // Historical refunds may exceed collections. A new receipt can reduce
            // the signed receivable without first covering that entire difference.
            $due = bcadd(bcsub(bcsub($this->base($sale->grand_total, $sale->currency_id, $sale->exchange_rate), $returned, 4), $collected, 4), $refunded, 4);
            if (bccomp($proposed, $due, 4) > 0 || bccomp($this->money($payment->change ?? 0), '0', 4) < 0
                || (strcasecmp((string) $payment->paying_method, 'Cash') !== 0 && bccomp($this->money($payment->change ?? 0), '0', 4) !== 0)) {
                throw ValidationException::withMessages(['amount' => __('integrity.payment_amount')]);
            }
        }
    }

    /**
     * Only customer-side payments can affect a sale's receipts/refunds.
     * Historical purchase returns sometimes wrote their ID to return_id;
     * sale-return IDs may overlap with purchase-return IDs in another table.
     * Locking remains inside the caller's existing sale transaction.
     */
    private function lockedSalePayments(Sale $sale, $returnIds): \Illuminate\Database\Eloquent\Collection
    {
        return Payment::query()
            ->whereNull('purchase_id')
            ->whereNull('purchase_return_id')
            ->where(function ($query) use ($sale, $returnIds) {
                $query->where(function ($receipts) use ($sale) {
                    $receipts->where('sale_id', $sale->id)->whereNull('return_id');
                });
                if ($returnIds->isNotEmpty()) {
                    $query->orWhere(function ($refunds) use ($sale, $returnIds) {
                        $refunds->whereIn('return_id', $returnIds)
                            ->where(function ($linkedSale) use ($sale) {
                                $linkedSale->whereNull('sale_id')->orWhere('sale_id', $sale->id);
                            });
                    });
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function base(mixed $amount, mixed $currency, mixed $rate): string
    {
        $norm = app(CurrencyNormalizationService::class);
        $currencyId = $currency ? (int) $currency : $norm->getBaseCurrencyId();
        $rate = $rate ?? '1.00000000';
        return $norm->normalize($amount, $currencyId, $rate);
    }

    public function refreshTotals(Sale $sale): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Sale payment totals require a transaction.');
        }
        $collected = $refunded = '0.0000';
        $baseCurrencyId = app(CurrencyNormalizationService::class)->getBaseCurrencyId();
        $saleCurrencyId = (int) ($sale->currency_id ?: $baseCurrencyId);
        $invoiceRate = $saleCurrencyId === $baseCurrencyId
            ? '1'
            : app(TransactionExchangeRate::class)->validate($sale->exchange_rate);
        $returns = Returns::where('sale_id', $sale->id)->orderBy('id')->lockForUpdate()->get();
        $payments = $this->lockedSalePayments($sale, $returns->pluck('id'));
        foreach ($payments as $payment) {
            if (in_array($payment->accounting_status, ['reversed', 'voided'], true)) continue;
            // paid_amount is in the invoice currency, not the base currency.
            if ((int) ($payment->currency_id ?? $sale->currency_id) === (int) $sale->currency_id) {
                $invoiceAmount = $this->money($payment->amount);
                if ($payment->return_id || str_contains(strtolower((string) $payment->paying_method), 'refund')) {
                    $refunded = bcadd($refunded, $invoiceAmount, 4);
                } else {
                    $collected = bcadd($collected, $invoiceAmount, 4);
                }
                continue;
            }
            $base = $this->base($payment->amount, $payment->currency_id ?? $sale->currency_id, $payment->exchange_rate ?? $sale->exchange_rate);
            $invoiceAmount = bcmul($base, $invoiceRate, 4);
            if ($payment->return_id || str_contains(strtolower((string) $payment->paying_method), 'refund')) {
                $refunded = bcadd($refunded, $invoiceAmount, 4);
            } else {
                $collected = bcadd($collected, $invoiceAmount, 4);
            }
        }
        $netPaid = bcsub($collected, $refunded, 4);
        $returned = '0.0000';
        foreach ($returns as $return) {
            if (in_array($return->accounting_status, ['reversed', 'voided'], true)) continue;
            $base = $this->base($return->grand_total, $return->currency_id ?? $sale->currency_id, $return->exchange_rate ?? $sale->exchange_rate);
            $returned = bcadd($returned, bcmul($base, $invoiceRate, 4), 4);
        }
        $settlementTotal = bcsub($this->money($sale->grand_total), $returned, 4);
        if (bccomp($settlementTotal, '0', 4) < 0) $settlementTotal = '0.0000';
        $sale->paid_amount = $netPaid;
        $sale->payment_status = app(SalePaymentStatusService::class)->derive(
            (float) $settlementTotal,
            (float) $netPaid,
            (int) $sale->sale_status
        );
        $sale->save();
    }
}
