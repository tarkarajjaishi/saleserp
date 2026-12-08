<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Sale;
use App\Services\AccountingService;
use App\Services\Domain\SaleDomainService;
use App\Services\ExchangeSettlementMutationGuard;
use App\Services\PaymentService;
use App\Services\SalePaymentIntegrity;
use App\Services\SupplierDuePaymentService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpeningBalancePaymentController extends Controller
{
    private const MANUAL_METHODS = ['Cash', 'Bank', 'Cheque'];

    public function updateSupplier(Request $request, int $supplier, int $payment): RedirectResponse
    {
        $data = $this->validatedCorrection($request);

        DB::transaction(function () use ($supplier, $payment, $data) {
            [, $paymentRow] = $this->supplierPayment($supplier, $payment);
            app(PaymentService::class)->updatePurchasePayment($paymentRow->id, [
                'amount' => $data['amount'],
                'paying_amount' => $data['amount'],
                'payment_at' => $this->paymentAt($paymentRow, $data['payment_date']),
                'payment_note' => $data['payment_note'] ?? '',
            ]);
        });

        return redirect()->route('supplier.show', $supplier)->withFragment('payment-latest')
            ->with('message', __('db.Payment updated successfully'));
    }

    public function reverseSupplier(int $supplier, int $payment): RedirectResponse
    {
        DB::transaction(function () use ($supplier, $payment) {
            [, $paymentRow] = $this->supplierPayment($supplier, $payment);
            app(SupplierDuePaymentService::class)->reversePayment($paymentRow);
        });

        return redirect()->route('supplier.show', $supplier)->withFragment('payment-latest')
            ->with('message', __('db.Payment deleted successfully'));
    }

    public function updateCustomer(Request $request, int $customer, int $payment): RedirectResponse
    {
        $data = $this->validatedCorrection($request);

        DB::transaction(function () use ($customer, $payment, $data) {
            $saleId = Payment::whereKey($payment)->value('sale_id');
            $integrity = app(SalePaymentIntegrity::class);
            $sale = $integrity->lockSale((int) $saleId);
            $paymentRow = $this->customerPayment($sale, $customer, $payment);
            $candidate = clone $paymentRow;
            $candidate->amount = $data['amount'];
            $candidate->payment_at = $this->paymentAt($paymentRow, $data['payment_date']);
            $integrity->validate($candidate, $sale);

            $paymentRow->amount = $data['amount'];
            $paymentRow->payment_at = $candidate->payment_at;
            $paymentRow->payment_note = $data['payment_note'] ?? null;
            $financialChanged = $integrity->financialChanged($paymentRow);
            if ($financialChanged) {
                $reversal = app(AccountingService::class)->reverseTransaction(Payment::class, $paymentRow->id, '_reversed');
                if (!$reversal->success) {
                    throw ValidationException::withMessages(['amount' => $reversal->error ?: __('integrity.payment_failed')]);
                }
            }
            $paymentRow->save();
            if ($financialChanged) {
                $posting = app(AccountingService::class)->recordPayment($paymentRow, 'payment_updated');
                if (!$posting->success) {
                    throw ValidationException::withMessages(['amount' => $posting->error ?: __('integrity.payment_failed')]);
                }
            }
            $integrity->refreshTotals($sale->fresh());
        });

        return redirect()->route('customer.show', $customer)->withFragment('sales-payment-latest')
            ->with('message', __('db.Payment updated successfully'));
    }

    public function reverseCustomer(int $customer, int $payment): RedirectResponse
    {
        DB::transaction(function () use ($customer, $payment) {
            $saleId = Payment::whereKey($payment)->value('sale_id');
            $sale = app(SalePaymentIntegrity::class)->lockSale((int) $saleId);
            $this->customerPayment($sale, $customer, $payment);
            app(SaleDomainService::class)->deleteSalePayment($payment, auth()->user());
        });

        return redirect()->route('customer.show', $customer)->withFragment('sales-payment-latest')
            ->with('message', __('db.Payment deleted successfully'));
    }

    private function supplierPayment(int $supplier, int $payment): array
    {
        $purchaseId = Payment::whereKey($payment)->value('purchase_id');
        $purchase = Purchase::whereKey($purchaseId)->where('supplier_id', $supplier)->whereNull('deleted_at')
            ->whereRaw('LOWER(purchase_type) = ?', ['opening balance'])
            ->lockForUpdate()->firstOrFail();
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $purchase->warehouse_id);
        $paymentRow = Payment::whereKey($payment)->where('purchase_id', $purchase->id)
            ->whereNull('return_id')->whereNull('purchase_return_id')->lockForUpdate()->firstOrFail();
        $this->assertCorrectable($paymentRow);
        return [$purchase, $paymentRow];
    }

    private function customerPayment(Sale $sale, int $customer, int $payment): Payment
    {
        abort_unless((int) $sale->customer_id === $customer && !$sale->deleted_at
            && strtolower((string) $sale->sale_type) === 'opening balance', 404);
        $paymentRow = Payment::whereKey($payment)->where('sale_id', $sale->id)
            ->whereNull('purchase_id')->whereNull('return_id')->whereNull('purchase_return_id')
            ->lockForUpdate()->firstOrFail();
        $this->assertCorrectable($paymentRow);
        return $paymentRow;
    }

    private function assertCorrectable(Payment $payment): void
    {
        abort_unless(in_array($payment->paying_method, self::MANUAL_METHODS, true)
            && !$payment->pending_collection_id
            && !in_array($payment->accounting_status, ['reversed', 'voided'], true), 404);
        app(ExchangeSettlementMutationGuard::class)->assertIndependentPaymentMutationAllowed($payment);
    }

    private function validatedCorrection(Request $request): array
    {
        return $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'payment_note' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function paymentAt(Payment $payment, string $date): string
    {
        $time = ($payment->payment_at ?: $payment->created_at)->format('H:i:s');
        return $date . ' ' . $time;
    }
}
