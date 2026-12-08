<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\ProductPurchase;
use App\Models\Purchase;
use App\Models\PurchaseProductReturn;
use App\Models\ReturnPurchase;
use Illuminate\Validation\ValidationException;

class PurchaseIntegrityService
{
    private const EPSILON = 0.000001;

    public function syncPurchaseHeader(Purchase $purchase, bool $invoiceDiscountAlreadyAllocated = false): Purchase
    {
        $lines = ProductPurchase::where('purchase_id', $purchase->id)->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['product_id' => 'A purchase must contain at least one line.']);
        }

        $amounts = app(PurchaseAmountCalculator::class);
        $purchase->item = $lines->count();
        try {
            foreach (['total_qty' => 'qty', 'total_discount' => 'discount', 'total_tax' => 'tax', 'total_cost' => 'total'] as $header => $field) {
                $sum = '0';
                foreach ($lines as $line) {
                    $sum = bcadd($sum, $amounts->number($line->{$field} ?? '0', 'Purchase line '.$field), PurchaseAmountCalculator::WORK_SCALE);
                }
                $purchase->{$header} = $amounts->round($sum, $header === 'total_qty' ? 6 : 4);
            }
            $header = $amounts->header((string) $purchase->total_cost, $purchase->order_tax_rate,
                $purchase->order_discount, $purchase->shipping_cost, PurchaseCalculationService::amountScale(), $invoiceDiscountAlreadyAllocated);
            foreach ($header as $field => $value) $purchase->{$field} = $value;
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['grand_total' => $e->getMessage()]);
        }

        $paid = (float) Payment::where('purchase_id', $purchase->id)
            ->whereNull('return_id')->whereNull('purchase_return_id')->sum('amount');
        if ($paid - (float) $purchase->grand_total > self::EPSILON) {
            throw ValidationException::withMessages([
                'grand_total' => 'The revised purchase total cannot be less than payments already posted.',
            ]);
        }
        $purchase->paid_amount = round($paid, 4);
        $purchase->save();
        app(PaymentService::class)->syncPurchaseState($purchase);

        return $purchase->fresh();
    }

    public function syncReturnHeader(ReturnPurchase $return): ReturnPurchase
    {
        $lines = PurchaseProductReturn::where('return_id', $return->id)->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['product_id' => 'A supplier return must contain at least one line.']);
        }

        $return->item = $lines->count();
        $return->total_qty = round((float) $lines->sum('qty'), 4);
        $return->total_discount = round((float) $lines->sum('discount'), 4);
        $return->total_tax = round((float) $lines->sum('tax'), 4);
        $return->total_cost = round((float) $lines->sum('total'), 4);
        $return->order_tax = round($return->total_cost * (float) $return->order_tax_rate / 100, 4);
        $return->grand_total = round($return->total_cost + $return->order_tax, 4);
        $return->save();

        $refund = (float) Payment::where('purchase_return_id', $return->id)->sum('amount');
        $purchasePaid = (float) Payment::where('purchase_id', $return->purchase_id)
            ->whereNull('return_id')->whereNull('purchase_return_id')->sum('amount');
        if ($refund - min((float) $return->grand_total, $purchasePaid) > self::EPSILON) {
            throw ValidationException::withMessages([
                'refund_amount' => 'Refund cannot exceed the authoritative return credit or supplier payment.',
            ]);
        }

        return $return->fresh();
    }
}
