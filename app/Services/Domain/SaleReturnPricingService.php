<?php

namespace App\Services\Domain;

use App\Models\Product_Sale;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prices a sale return from the original sale lines, never from browser totals.
 *
 * Each returned line is valued as its share of the original product_sales row
 * (qty returned / qty sold). When a return takes the last remaining units of a
 * line, the line value is the original total minus everything already returned,
 * so split returns can never refund more than the line was sold for.
 *
 * The order discount (order + coupon discount) is allocated the same way. The
 * user may deduct more (e.g. a restocking fee), never less, and never below zero.
 */
class SaleReturnPricingService
{
    public function apply(array $data, ?float $requestedDiscount, ?int $excludeReturnId = null): array
    {
        $sale = Sale::whereKey($data['sale_id'] ?? null)->first();
        if (!$sale) {
            throw ValidationException::withMessages(['sale_id' => 'Target sale not found.']);
        }

        $dp = $this->decimals($sale);
        $lineIds = array_values($data['product_sale_id'] ?? []);
        $quantities = array_values($data['qty'] ?? []);

        $lines = Product_Sale::where('sale_id', $sale->id)->whereIn('id', $lineIds)->get()->keyBy('id');
        $returnedByLine = $this->returnedByLine($lineIds, $excludeReturnId);

        foreach ($lineIds as $i => $lineId) {
            $line = $lines->get((int) $lineId);
            if (!$line) {
                throw ValidationException::withMessages(["product_sale_id.$i" => 'The returned item does not belong to this sale.']);
            }

            $soldQty = (float) $line->qty;
            $qty = (float) ($quantities[$i] ?? 0);
            if ($soldQty <= 0 || $qty <= 0) {
                throw ValidationException::withMessages(["qty.$i" => 'Enter a return quantity greater than zero.']);
            }

            $already = $returnedByLine[(int) $lineId] ?? ['qty' => 0.0, 'total' => 0.0, 'tax' => 0.0, 'discount' => 0.0];
            $remainingQty = round($soldQty - $already['qty'], 6);
            if ($qty - $remainingQty > 0.000001) {
                throw ValidationException::withMessages(["qty.$i" => 'Return quantity exceeds remaining original sale quantity.']);
            }

            $takesRest = abs($qty - $remainingQty) <= 0.000001;
            $ratio = $qty / $soldQty;

            $total = $takesRest
                ? round((float) $line->total - $already['total'], $dp)
                : round((float) $line->total * $ratio, $dp);
            $tax = $takesRest
                ? round((float) $line->tax - $already['tax'], $dp)
                : round((float) $line->tax * $ratio, $dp);
            $discount = $takesRest
                ? round((float) $line->discount - $already['discount'], $dp)
                : round((float) $line->discount * $ratio, $dp);

            $data['subtotal'][$i] = max(0, $total);
            $data['tax'][$i] = max(0, $tax);
            $data['discount'][$i] = max(0, $discount);
            $data['tax_rate'][$i] = (float) $line->tax_rate;
            $data['net_unit_price'][$i] = (float) $line->net_unit_price;
        }

        $data['item'] = count($lineIds);
        $data['total_qty'] = array_sum(array_map('floatval', $quantities));
        $data['total_tax'] = round(array_sum(array_map('floatval', $data['tax'] ?? [])), $dp);
        $data['total_price'] = round(array_sum(array_map('floatval', $data['subtotal'] ?? [])), $dp);

        // Order-level tax follows the original sale, not the return form.
        $data['order_tax_rate'] = (float) ($sale->order_tax_rate ?? 0);
        $data['order_tax'] = round($data['total_price'] * ($data['order_tax_rate'] / 100), $dp);

        $gross = $data['total_price'] + $data['order_tax'];
        $minimumDiscount = $this->proportionalOrderDiscount($sale, $data['total_price'], $dp, $excludeReturnId);
        $discount = $requestedDiscount === null ? $minimumDiscount : max($minimumDiscount, $requestedDiscount);
        $data['total_discount'] = round(min(max(0, $discount), $gross), $dp);
        $data['grand_total'] = round($gross - $data['total_discount'], $dp);

        if ((float) $sale->grand_total === 0.0 && (float) $sale->coupon_discount > 0) {
            $data['total_discount'] = $gross;
            $data['grand_total'] = 0;
        }

        return $data;
    }

    /** Order + coupon discount allocated by the share of the sale's item value being returned. */
    private function proportionalOrderDiscount(Sale $sale, float $returnPrice, int $dp, ?int $excludeReturnId): float
    {
        $orderDiscount = (float) ($sale->order_discount ?? 0) + (float) ($sale->coupon_discount ?? 0);
        $saleItems = (float) ($sale->total_price ?? 0);
        if ($orderDiscount <= 0 || $saleItems <= 0) {
            return 0.0;
        }

        $returnedQuery = DB::table('returns')->where('sale_id', $sale->id);
        if ($excludeReturnId) {
            $returnedQuery->where('id', '!=', $excludeReturnId);
        }
        $previousPrice = (float) $returnedQuery->sum('total_price');
        $previousDiscount = (float) $returnedQuery->sum('total_discount');

        if ($previousPrice + $returnPrice >= $saleItems - 0.0001) {
            return round(max(0, $orderDiscount - $previousDiscount), $dp);
        }

        return round($orderDiscount * ($returnPrice / $saleItems), $dp);
    }

    private function returnedByLine(array $lineIds, ?int $excludeReturnId): array
    {
        $query = DB::table('product_returns')
            ->whereIn('product_sale_id', $lineIds)
            ->selectRaw('product_sale_id, SUM(qty) AS qty, SUM(total) AS total, SUM(tax) AS tax, SUM(discount) AS discount')
            ->groupBy('product_sale_id');
        if ($excludeReturnId) {
            $query->where('return_id', '!=', $excludeReturnId);
        }

        return $query->get()->mapWithKeys(fn ($row) => [(int) $row->product_sale_id => [
            'qty' => (float) $row->qty,
            'total' => (float) $row->total,
            'tax' => (float) $row->tax,
            'discount' => (float) $row->discount,
        ]])->all();
    }

    private function decimals(Sale $sale): int
    {
        $digits = DB::table('currencies')->where('id', $sale->currency_id)->value('minor_unit_digits');
        if ($digits !== null) {
            return (int) $digits;
        }

        return (int) (data_get(cache()->get('general_setting'), 'decimal', 2) ?: 2);
    }
}
