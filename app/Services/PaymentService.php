<?php

namespace App\Services;

use Stripe\Stripe;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Currency;
use App\Models\PosSetting;
use App\Payment\SslCommerz;
use App\Payment\BkashPayment;
use App\Payment\PaypalPayment;
use App\Payment\StripePayment;
use App\Payment\JazzCashPayment;
use App\Payment\PaydunyaPayment;
use App\Payment\PaystackPayment;
use App\Payment\RazorpayPayment;
use App\Models\PaymentWithCheque;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\PaymentWithCreditCard;
use App\Services\InvoiceService;

class PaymentService
{
    public function __construct(
        private InvoiceService $invoiceService,
        private PosPaymentMethodService $posPaymentMethods,
    ) {}

    public function initialize($payment_type)
    {
        switch ($payment_type) {
            case 'stripe':
                return new StripePayment();
            case 'paypal':
                return new PaypalPayment();
            case 'jazzcash':
                return new JazzCashPayment();
            case 'razorpay':
                return new RazorpayPayment();
            case 'paystack':
                return new PaystackPayment();
            case 'paydunya':
                return new PaydunyaPayment();
            case 'bkash':
                return new BkashPayment();
            case 'ssl_commerz':
                return new SslCommerz();
            default:
                break;
        }
    }

    public function payForPurchase(array $data)
    {
        return DB::transaction(function () use ($data) {
        if (!empty($data['return_id']) || !empty($data['purchase_return_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'purchase_id' => 'Supplier refund payments cannot be mutated as purchase payments.',
            ]);
        }

        $lims_purchase_data = Purchase::whereKey($data['purchase_id'])->lockForUpdate()->firstOrFail();
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $lims_purchase_data->warehouse_id);
        $amount = round((float) ($data['amount'] ?? 0), 4);
        if ($amount <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
        }
        app(PaymentAccountService::class)->assertValidSupplierPaymentSourceId((int) ($data['account_id'] ?? 0));
        if ($amount - $this->remainingPayable($lims_purchase_data) > 0.000001) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'Payment exceeds the authoritative supplier payable.']);
        }

        $paying_method = $this->posPaymentMethods->resolvePurchase($data['paid_by_id'] ?? null);

        $lims_payment_data = new Payment();
        $lims_payment_data->user_id = Auth::id();
        $lims_payment_data->purchase_id = $lims_purchase_data->id;
        $lims_payment_data->account_id = $data['account_id'];
        $lims_payment_data->payment_reference = $this->invoiceService->generateInvoiceName('ppr-', false, true); // 'ppr-' . date("Ymd") . '-'. date("his");
        $lims_payment_data->amount = $amount;
        $lims_payment_data->currency_id = $lims_purchase_data->currency_id;
        $lims_payment_data->exchange_rate = $lims_purchase_data->exchange_rate ?? 1;
        if (isset($data['document'])) {
            $lims_payment_data->document = $data['document'];
        }
        $lims_payment_data->change = max(0, (float) ($data['paying_amount'] ?? $amount) - $amount);
        $lims_payment_data->paying_method = $paying_method;
        $lims_payment_data->payment_note = $data['payment_note'] ?? null;
        $lims_payment_data->payment_at = $data['payment_at'] ?? now();
        $lims_payment_data->save();

        $lims_pos_setting_data = PosSetting::latest()->first();
        if ($paying_method == 'Credit Card' && $lims_pos_setting_data && $lims_pos_setting_data->stripe_secret_key) {

            Stripe::setApiKey($lims_pos_setting_data->stripe_secret_key);
            $token = $data['stripeToken'];
            $amount = $lims_payment_data->amount;
            $currencyCode = strtolower((string) Currency::whereKey($lims_purchase_data->currency_id)->value('code'));
            if (!preg_match('/^[a-z]{3}$/', $currencyCode)) {
                throw new \RuntimeException('The purchase currency is not supported by the card processor.');
            }

            // Charge the Customer
            $charge = \Stripe\Charge::create([
                'amount' => $amount * 100,
                'currency' => $currencyCode,
                'source' => $token,
            ]);

            PaymentWithCreditCard::create([
                'payment_id' => $lims_payment_data->id,
                'charge_id' => $charge->id,
            ]);
        } elseif ($paying_method == 'Cheque') {
            PaymentWithCheque::create([
                'payment_id' => $lims_payment_data->id,
                'cheque_no' => $data['cheque_no'] ?? '',
                'due_date' => $data['cheque_due_date'] ?? null,
            ]);
        }

        // === ACCOUNTING ENGINE PHASE 2E: PAYMENT ===
        $accountingService = app(\App\Services\AccountingService::class);
        $result = $accountingService->recordPayment($lims_payment_data);
        if (!$result->success) {
            \Log::error('Accounting failed for Purchase Payment', ['payment_id' => $lims_payment_data->id, 'error' => $result->error]);
            throw new \RuntimeException($result->error ?: 'Purchase payment accounting posting failed.');
        }
        $this->syncPurchaseState($lims_purchase_data);
        // ===========================================

        return [
            'status' => true,
            'message' => 'Payment created successfully',
            'data' => $lims_payment_data,
        ];
        });
    }

    public function updatePurchasePayment(int $paymentId, array $data, ?Auth $user = null): Payment
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($paymentId, $data, $user) {
            $purchaseId = Payment::whereKey($paymentId)->value('purchase_id');
            $purchase = Purchase::whereKey($purchaseId)->lockForUpdate()->firstOrFail();
            app(WarehouseAccessService::class)->authorizeWarehouse((int) $purchase->warehouse_id);
            Payment::whereKey($paymentId)->lockForUpdate()->firstOrFail();
            return $this->updateLockedPurchasePayment($paymentId, $data, $user);
        });
    }

    private function updateLockedPurchasePayment(int $paymentId, array $data, ?Auth $user = null): Payment
    {
        $lims_payment_data = Payment::findOrFail($paymentId);
        $this->assertOutgoingPurchasePayment($lims_payment_data);
        if ($lims_payment_data->cheque()->whereIn('status', ['bounced', 'cancelled'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment' => 'A reversed cheque payment cannot be edited. Record a new payment instead.']);
        }
        $lims_purchase_data = Purchase::findOrFail($lims_payment_data->purchase_id);

        $oldAmount = (float) $lims_payment_data->amount;
        $newAmount = (float) ($data['amount'] ?? $data['edit_amount'] ?? $oldAmount);
        if ($newAmount <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
        }
        $available = $this->remainingPayable($lims_purchase_data) + $oldAmount;
        if ($newAmount - $available > 0.000001) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'Payment exceeds the authoritative supplier payable.']);
        }

        if (isset($data['account_id'])) {
            $lims_payment_data->account_id = app(PaymentAccountService::class)
                ->assertValidSupplierPaymentSourceId((int) $data['account_id']);
        }
        $lims_payment_data->amount = $newAmount;
        if (isset($data['payment_note']) || isset($data['edit_payment_note'])) {
            $lims_payment_data->payment_note = $data['payment_note'] ?? $data['edit_payment_note'];
        }
        if (isset($data['paying_method'])) {
            $lims_payment_data->paying_method = $data['paying_method'];
        }
        if (array_key_exists('payment_at', $data) && $data['payment_at']) {
            $lims_payment_data->payment_at = $data['payment_at'];
        }
        if (array_key_exists('paying_amount', $data)) {
            $lims_payment_data->change = max(0, (float) $data['paying_amount'] - $newAmount);
        }
        $changed = app(SalePaymentIntegrity::class)->financialChanged($lims_payment_data);
        $lims_payment_data->save();

        if ($lims_payment_data->paying_method === 'Cheque') {
            PaymentWithCheque::updateOrCreate(
                ['payment_id' => $lims_payment_data->id],
                ['cheque_no' => $data['cheque_no'] ?? '']
            );
        } else {
            PaymentWithCheque::where('payment_id', $lims_payment_data->id)->delete();
        }

        $accountingService = app(\App\Services\AccountingService::class);
        if ($changed && !$accountingService->reverseTransaction(get_class($lims_payment_data), $lims_payment_data->id, '_reversed')->success) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => __('integrity.payment_failed')]);
        }
        if ($changed && !$accountingService->recordPayment($lims_payment_data, 'payment_updated')->success) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => __('integrity.payment_failed')]);
        }

        $this->syncPurchaseState($lims_purchase_data);

        return $lims_payment_data;
    }

    public function deletePurchasePayment(int $paymentId): bool
    {
        return DB::transaction(function () use ($paymentId) {
        $purchaseId = Payment::whereKey($paymentId)->value('purchase_id');
        $lims_purchase_data = Purchase::whereKey($purchaseId)->lockForUpdate()->firstOrFail();
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $lims_purchase_data->warehouse_id);
        $lims_payment_data = Payment::whereKey($paymentId)->lockForUpdate()->firstOrFail();
        $this->assertOutgoingPurchasePayment($lims_payment_data);
        if ($lims_payment_data->cheque()->whereIn('status', ['bounced', 'cancelled'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment' => 'A reversed cheque payment must remain in the audit history.']);
        }
        $card = PaymentWithCreditCard::where('payment_id', $paymentId)->first();

        $accountingService = app(\App\Services\AccountingService::class);
        $original = \App\Models\JournalEntry::where('source_type', get_class($lims_payment_data))
            ->where('source_id', $lims_payment_data->id)->whereNull('related_journal_entry_id')->latest('id')->first();
        $result = $accountingService->reverseTransaction(get_class($lims_payment_data), $lims_payment_data->id, '_deleted');
        if (!$result->success) throw \Illuminate\Validation\ValidationException::withMessages(['payment' => __('integrity.payment_failed')]);
        if ($original && $result->journalEntry) {
            app(\App\Services\AccountingSourceLifecycleService::class)->record(get_class($lims_payment_data),
                (int) $lims_payment_data->id, 'supported_delete', 'completed', $original, $result->journalEntry,
                \App\Models\Purchase::class, (int) $lims_payment_data->purchase_id, auth()->id());
        }

        if ($lims_payment_data->paying_method === 'Credit Card') {
            $settings = PosSetting::latest()->first();
            if ($card && $settings?->stripe_secret_key) {
                Stripe::setApiKey($settings->stripe_secret_key);
                \Stripe\Refund::create(['charge' => $card->charge_id]);
            }
        }

        PaymentWithCheque::where('payment_id', $paymentId)->delete();
        PaymentWithCreditCard::where('payment_id', $paymentId)->delete();
        $deleted = (bool) $lims_payment_data->delete();
        $this->syncPurchaseState($lims_purchase_data);

        return $deleted;
        });
    }

    private function assertOutgoingPurchasePayment(Payment $payment): void
    {
        if (!$payment->purchase_id || $payment->return_id || $payment->purchase_return_id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment' => 'Only an ordinary outgoing purchase payment may be changed here.',
            ]);
        }
    }

    private function outgoingPaid(int $purchaseId, ?int $exceptPaymentId = null): float
    {
        return (float) Payment::query()
            ->where('purchase_id', $purchaseId)
            ->whereNull('return_id')
            ->whereNull('purchase_return_id')
            ->when($exceptPaymentId, fn ($query) => $query->whereKeyNot($exceptPaymentId))
            ->sum('amount');
    }

    private function returnCredit(Purchase $purchase): float
    {
        $summary = app(ReturnFinancialSummaryService::class)->forPurchase($purchase);
        return max(0.0, (float) $summary['return_due_offset']);
    }

    private function remainingPayable(Purchase $purchase): float
    {
        return max(0.0, round(
            (float) $purchase->grand_total - $this->returnCredit($purchase) - $this->outgoingPaid((int) $purchase->id),
            4
        ));
    }

    public function syncPurchaseState(Purchase $purchase): void
    {
        $purchase->paid_amount = round($this->outgoingPaid((int) $purchase->id), 4);
        $remaining = max(0.0, (float) $purchase->grand_total - $this->returnCredit($purchase) - (float) $purchase->paid_amount);
        $purchase->payment_status = $remaining > 0.000001 ? 1 : 2;
        $purchase->save();
    }
}

