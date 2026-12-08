<?php

namespace App\Services\Payment;

use App\Models\Account;
use App\Models\Payment;
use App\Models\Sale;
use App\Services\AccountingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MpesaOperatorRecoveryService
{
    public function __construct(private AccountingService $accounting)
    {
    }

    public function attach(string $checkoutId, int $saleId, int $operatorId, string $note): object
    {
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['note' => 'An operator recovery note is required.']);
        }
        return DB::transaction(function () use ($checkoutId, $saleId, $operatorId, $note) {
            if (!DB::table('users')->where('id', $operatorId)->where('is_active', 1)->where('is_deleted', 0)->exists()) {
                throw ValidationException::withMessages(['operator' => 'An active operator is required.']);
            }
            $attempt = DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)
                ->lockForUpdate()->first();
            if (!$attempt || $attempt->status !== 'confirmed' || !$attempt->receipt_number) {
                throw ValidationException::withMessages(['checkout' => 'Only receipt-confirmed, unused M-Pesa funds can be attached.']);
            }
            if ($attempt->ecommerce_payment_attempt_id) {
                throw ValidationException::withMessages(['checkout' => 'Linked ecommerce funds must be finalized through the ecommerce recovery path.']);
            }
            $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
            if ((int) $sale->sale_status === 3 || (int) $sale->payment_status === 4
                || bccomp((string) $sale->grand_total, (string) $sale->paid_amount, 2) <= 0) {
                throw ValidationException::withMessages(['sale' => 'The target sale is cancelled, paid, or has no outstanding balance.']);
            }
            $currency = strtoupper((string) DB::table('currencies')->where('id', $sale->currency_id)->value('code'));
            $balance = bcsub((string) $sale->grand_total, (string) $sale->paid_amount, 2);
            if ($currency !== 'KES' || bccomp($balance, (string) $attempt->expected_amount, 2) !== 0) {
                throw ValidationException::withMessages(['sale' => 'The sale currency or exact outstanding balance does not match the confirmed funds.']);
            }

            $accountId = Account::where('is_default', 1)->value('id') ?? Account::value('id');
            if (!$accountId) {
                throw ValidationException::withMessages(['account' => 'A payment account is required before funds can be attached.']);
            }
            $payment = Payment::create([
                'payment_reference' => 'mpesa-recovery-' . $attempt->receipt_number,
                'user_id' => $operatorId,
                'sale_id' => $sale->id,
                'account_id' => $accountId,
                'amount' => $attempt->expected_amount,
                'currency_id' => $sale->currency_id,
                'exchange_rate' => $sale->exchange_rate ?: 1,
                'change' => 0,
                'paying_method' => 'M-Pesa',
                'payment_note' => substr('Operator recovery: ' . $note, 0, 1000),
            ]);
            $accounting = $this->accounting->recordPayment($payment, 'mpesa_recovery_payment_created');
            if (!$accounting->success) {
                throw ValidationException::withMessages(['accounting' => $accounting->error ?: 'Accounting posting failed.']);
            }

            $sale->paid_amount = bcadd((string) $sale->paid_amount, (string) $attempt->expected_amount, 2);
            $sale->payment_status = app(\App\Services\SalePaymentStatusService::class)->derive(
                (float) $sale->grand_total,
                (float) $sale->paid_amount,
                (int) $sale->sale_status
            );
            $sale->save();
            DB::table('mpesa_payment_attempts')->where('id', $attempt->id)->update([
                'status' => 'finalized',
                'sale_id' => $sale->id,
                'payment_id' => $payment->id,
                'finalized_at' => now(),
                'resolution_state' => 'attached',
                'resolution_note' => substr($note, 0, 1000),
                'resolved_by' => $operatorId,
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
            return DB::table('mpesa_payment_attempts')->where('id', $attempt->id)->first();
        }, 3);
    }

    public function requireRefund(string $checkoutId, int $operatorId, string $note): object
    {
        return $this->markRefundState($checkoutId, $operatorId, 'refund_required', trim($note), null);
    }

    public function recordRefund(string $checkoutId, int $operatorId, string $note, string $refundReference): object
    {
        $refundReference = trim($refundReference);
        if ($refundReference === '') {
            throw ValidationException::withMessages(['refund_reference' => 'A provider refund reference is required.']);
        }
        return $this->markRefundState($checkoutId, $operatorId, 'refunded', trim($note), $refundReference);
    }

    private function markRefundState(
        string $checkoutId,
        int $operatorId,
        string $resolution,
        string $note,
        ?string $refundReference
    ): object {
        if ($note === '') {
            throw ValidationException::withMessages(['note' => 'An operator recovery note is required.']);
        }
        return DB::transaction(function () use ($checkoutId, $operatorId, $resolution, $note, $refundReference) {
            if (!DB::table('users')->where('id', $operatorId)->where('is_active', 1)->where('is_deleted', 0)->exists()) {
                throw ValidationException::withMessages(['operator' => 'An active operator is required.']);
            }
            $attempt = DB::table('mpesa_payment_attempts')->where('checkout_request_id', $checkoutId)
                ->lockForUpdate()->first();
            if (!$attempt || !in_array($attempt->status, ['confirmed', 'needs_review'], true)
                || $attempt->sale_id || $attempt->payment_id) {
                throw ValidationException::withMessages(['checkout' => 'Only unresolved M-Pesa funds can enter refund recovery.']);
            }
            DB::table('mpesa_payment_attempts')->where('id', $attempt->id)->update([
                'status' => $resolution === 'refunded' ? 'refunded' : $attempt->status,
                'resolution_state' => $resolution,
                'resolution_note' => substr($note, 0, 1000),
                'refund_reference' => $refundReference === null ? null : substr($refundReference, 0, 191),
                'resolved_by' => $operatorId,
                'resolved_at' => $resolution === 'refunded' ? now() : null,
                'updated_at' => now(),
            ]);
            return DB::table('mpesa_payment_attempts')->where('id', $attempt->id)->first();
        }, 3);
    }
}
