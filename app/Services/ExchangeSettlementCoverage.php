<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\SaleExchange;
use App\Services\Accounting\CurrencyNormalizationService;
use Illuminate\Support\Facades\DB;

/** Read-only proof that an exchange Payment is settled in its parent's journal. */
class ExchangeSettlementCoverage
{
    public function isExchangePayment(Payment $payment): bool
    {
        return in_array($payment->paying_method, ['Exchange Refund', 'Exchange Receipt'], true)
            || $payment->sale_exchange_id !== null;
    }

    public function isCovered(Payment $payment): bool
    {
        if (!$this->isExchangePayment($payment) || $payment->accounting_status !== 'posted'
            || !$payment->sale_exchange_id || !$payment->sale_id || !$payment->account_id
            || $payment->return_id !== null || $payment->purchase_return_id !== null
            || $payment->purchase_id !== null || (float) $payment->amount <= 0) {
            return false;
        }

        $exchange = SaleExchange::withoutGlobalScopes()->find($payment->sale_exchange_id);
        $sale = DB::table('sales')->where('id', $payment->sale_id)->first();
        if (!$exchange || (int) $exchange->sale_id !== (int) $payment->sale_id
            || !$sale || (int) $exchange->warehouse_id !== (int) $sale->warehouse_id
            || bccomp((string) $exchange->amount, (string) $payment->amount, 4) !== 0
            || DB::table('payments')->where('sale_exchange_id', $exchange->id)->count() !== 1
            || DB::table('journal_entries')->where('source_type', Payment::class)->where('source_id', $payment->id)->exists()) {
            return false;
        }

        $direction = $exchange->payment_type;
        if (!in_array($direction, ['pay', 'receive'], true)
            || $payment->paying_method !== ($direction === 'pay' ? 'Exchange Refund' : 'Exchange Receipt')
            || (int) $payment->currency_id !== (int) $sale->currency_id
            || bccomp((string) $payment->exchange_rate, (string) ($sale->exchange_rate ?: 1), 8) !== 0
            || !DB::table('accounts')->where('id', $payment->account_id)->where('is_active', true)->exists()) {
            return false;
        }

        $journals = DB::table('journal_entries')->where('source_type', SaleExchange::class)
            ->where('source_id', $exchange->id)->get();
        $originals = $journals->whereNull('related_journal_entry_id');
        if ($originals->count() !== 1 || $journals->count() !== 1) return false;
        $journal = $originals->first();
        if ($journal->event_type !== 'sale_exchange_created'
            || (int) $journal->warehouse_id !== (int) $exchange->warehouse_id) return false;

        try {
            $amount = app(CurrencyNormalizationService::class)->normalize(
                $payment->amount, (int) $payment->currency_id, $payment->exchange_rate
            );
        } catch (\Throwable) {
            return false;
        }
        $cashDescription = ($direction === 'pay' ? 'Cash refund for Exchange ' : 'Additional payment for Exchange ')
            . $exchange->reference_no;
        $arDescription = $direction === 'pay'
            ? 'Customer refund for Exchange '.$exchange->reference_no
            : 'AR clearance for Exchange additional payment';
        $lines = DB::table('journal_lines')->where('journal_entry_id', $journal->id)
            ->whereIn('description', [$cashDescription, $arDescription])->get();
        if ($lines->count() !== 2) return false;
        $cash = $lines->firstWhere('description', $cashDescription);
        $ar = $lines->firstWhere('description', $arDescription);
        if (!$cash || !$ar) return false;
        $mappedCashId = DB::table('account_mappings')
            ->where('mapped_type', \App\Models\Account::class)
            ->where('mapped_id', $payment->account_id)
            ->value('accounting_account_id');
        if (!$mappedCashId || (int) $cash->accounting_account_id !== (int) $mappedCashId) return false;
        $cashColumn = $direction === 'pay' ? 'credit' : 'debit';
        $arColumn = $direction === 'pay' ? 'debit' : 'credit';
        $oppositeCash = $direction === 'pay' ? 'debit' : 'credit';
        $oppositeAr = $direction === 'pay' ? 'credit' : 'debit';
        return bccomp((string) $cash->$cashColumn, $amount, 4) === 0
            && bccomp((string) $ar->$arColumn, $amount, 4) === 0
            && bccomp((string) $cash->$oppositeCash, '0', 4) === 0
            && bccomp((string) $ar->$oppositeAr, '0', 4) === 0
            && DB::table('accounting_accounts')->where('id', $cash->accounting_account_id)
                ->where('is_cash_account', true)->where('account_type', 'asset')->exists();
    }

    /** @return int[] */
    public function coveredPostedIds(): array
    {
        return Payment::withoutGlobalScopes()->where('accounting_status', 'posted')
            ->where(function ($query) {
                $query->whereIn('paying_method', ['Exchange Refund', 'Exchange Receipt'])
                    ->orWhereNotNull('sale_exchange_id');
            })->get()->filter(fn (Payment $payment) => $this->isCovered($payment))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function uncoveredPostedCount(): int
    {
        $query = Payment::withoutGlobalScopes()->where('accounting_status', 'posted')
            ->where(function ($query) {
                $query->whereIn('paying_method', ['Exchange Refund', 'Exchange Receipt'])
                    ->orWhereNotNull('sale_exchange_id');
            });
        return $query->get()->reject(fn (Payment $payment) => $this->isCovered($payment))->count();
    }
}
