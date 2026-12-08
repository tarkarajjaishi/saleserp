<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Illuminate\Validation\ValidationException;

/** Pre-save monetary check against the accepted, immutable original invoice. */
class ZatcaReturnAmounts
{
    public function prepare(array $data, array $snapshot, array $creditedByLine = [], bool $preview = false): array
    {
        if (! empty($snapshot['document_adjustments'])) {
            $this->invalid('sale_id', 'Returns with document adjustments require the adjustment allocation workflow. No return has been saved.');
        }
        foreach (['order_discount', 'coupon_discount', 'shipping_cost', 'service_charge'] as $field) {
            if ((float) ($snapshot['totals'][$field] ?? 0) != 0.0) {
                $this->invalid('sale_id', 'The original invoice contains an order adjustment that needs a return allocation. No return has been saved.');
            }
        }
        foreach (['order_tax', 'order_tax_rate', 'total_discount'] as $field) {
            if ((float) ($data[$field] ?? 0) != 0.0) {
                $this->invalid($field, 'Additional order tax/discount cannot be applied to this Phase 2 return. Use the original fiscal amounts.');
            }
        }
        $originals = [];
        foreach ($snapshot['lines'] ?? [] as $line) {
            $originals[(int) $line['source_line_id']] = $line;
        }
        $ids = $data['product_sale_id'] ?? [];
        if (! is_array($ids) || $ids === [] || count($ids) !== count(array_unique($ids))
            || ! is_array($data['qty'] ?? null) || ! is_array($data['product_id'] ?? null)
            || array_keys($ids) !== array_keys($data['qty'])
            || array_keys($ids) !== array_keys($data['product_id'])) {
            $this->invalid('product_sale_id', 'Each return item must identify a distinct original fiscal invoice line.');
        }
        $total = $taxTotal = '0.00';
        $seenQuantities = [];
        $fiscalLines = [];
        $previewLines = [];
        foreach ($ids as $index => $id) {
            $line = $originals[(int) $id] ?? null;
            if (! $line) {
                $this->invalid('product_sale_id', 'This item is not present in the accepted original fiscal invoice.');
            }
            $quantity = $this->quantity($data['qty'][$index] ?? null);
            $originalQty = $this->quantity($line['quantity']);
            if (bccomp($quantity, $originalQty, 6) > 0) {
                $this->invalid('qty', 'The return quantity exceeds the original fiscal invoice quantity.');
            }
            $base = $this->round(bcdiv(bcmul(number_format((float) $line['taxable_amount'], 2, '.', ''), $quantity, 8), $originalQty, 8));
            $rate = number_format((float) $line['vat_rate'], 2, '.', '');
            if (bccomp($rate, '0', 2) <= 0) {
                $this->invalid('tax_rate', 'This original line requires a zero/exempt tax-category mapping before returning.');
            }
            $tax = $this->round(bcdiv(bcmul($base, $rate, 8), '100', 8));
            $gross = bcadd($base, $tax, 2);
            $credited = $creditedByLine[(int) $id] ?? ['qty' => '0', 'total' => '0.00', 'tax' => '0.00'];
            $newQty = bcadd((string) $credited['qty'], $quantity, 6);
            $newGross = bcadd((string) $credited['total'], $gross, 2);
            $newTax = bcadd((string) $credited['tax'], $tax, 2);
            $originalGross = number_format((float) $line['line_total'], 2, '.', '');
            $originalTax = number_format((float) $line['vat_amount'], 2, '.', '');
            $originalBase = number_format((float) $line['taxable_amount'], 2, '.', '');
            if (bccomp($newQty, $originalQty, 6) > 0 || bccomp($newGross, $originalGross, 2) > 0
                || bccomp($newTax, $originalTax, 2) > 0 || bccomp(bcsub($newGross, $newTax, 2), $originalBase, 2) > 0
                || (bccomp($newQty, $originalQty, 6) === 0
                    && (bccomp($newGross, $originalGross, 2) !== 0 || bccomp($newTax, $originalTax, 2) !== 0))) {
                $this->invalid('subtotal.'.$index, 'This return would exceed the remaining fiscal amount or leave an unallocated rounding balance. No return has been saved.');
            }
            $fiscalLines[] = ['quantity' => $quantity, 'taxable_amount' => $base, 'vat_rate' => $rate,
                'vat_amount' => $tax, 'line_total' => $gross];
            foreach (['tax_rate' => $rate, 'tax' => $tax, 'subtotal' => $gross] as $field => $expected) {
                $actual = $data[$field][$index] ?? null;
                if (! $preview && (! is_numeric($actual) || ! is_finite((float) $actual)
                    || bccomp(number_format((float) $actual, 2, '.', ''), $expected, 2) !== 0)) {
                    $this->invalid($field.'.'.$index, 'Return amounts do not match the accepted original invoice. Reload the return form and use its original price and VAT.');
                }
                $data[$field][$index] = $expected;
            }
            $data['net_unit_price'][$index] = bcdiv($base, $quantity, 6);
            $previewLines[] = ['source_line_id' => (string) $id, 'quantity' => $quantity,
                'unit_price' => $data['net_unit_price'][$index], 'vat_rate' => $rate,
                'vat_amount' => $tax, 'line_total' => $gross];
            $data['discount'][$index] = $this->round(bcdiv(bcmul(number_format((float) ($line['salepro_discount'] ?? 0), 2, '.', ''), $quantity, 8), $originalQty, 8));
            $total = bcadd($total, $gross, 2);
            $taxTotal = bcadd($taxTotal, $tax, 2);
            $seenQuantities[] = $quantity;
        }
        $data['item'] = count($ids);
        $data['total_qty'] = array_reduce($seenQuantities, fn ($sum, $qty) => bcadd($sum, $qty, 6), '0');
        $data['total_price'] = $data['grand_total'] = $total;
        $data['total_tax'] = $taxTotal;
        try {
            (new ZatcaInvoiceArithmetic)->assertUnadjusted($fiscalLines, $total, $taxTotal);
        } catch (\InvalidArgumentException $exception) {
            $this->invalid('tax', $exception->getMessage().' No return has been saved.');
        }
        $data['order_tax'] = $data['order_tax_rate'] = $data['total_discount'] = 0;
        if ($preview) {
            // Display-only payload. It is never saved as an adjusted pricing plan.
            $data['_zatca_return_preview'] = ['lines' => $previewLines,
                'totals' => ['grand_total' => $total, 'vat_total' => $taxTotal]];
        }
        if (! empty($data['refund']) && (! is_numeric($data['refund_amount'] ?? null)
            || ! is_finite((float) $data['refund_amount']) || (float) $data['refund_amount'] <= 0
            || (float) $data['refund_amount'] > (float) $total)) {
            $this->invalid('refund_amount', 'Refund cannot exceed this fiscal credit note. No return or refund has been saved.');
        }

        return $data;
    }

    private function quantity(mixed $value): string
    {
        if (! is_scalar($value) || ! preg_match('/^\d+(?:\.\d{1,6})?$/D', (string) $value) || bccomp((string) $value, '0', 6) <= 0) {
            $this->invalid('qty', 'A positive return quantity with at most six decimal places is required.');
        }
        return (string) $value;
    }

    private function round(string $amount): string { return bcadd($amount, '0.005', 2); }
    private function invalid(string $field, string $message): never { throw ValidationException::withMessages([$field => $message]); }
}
