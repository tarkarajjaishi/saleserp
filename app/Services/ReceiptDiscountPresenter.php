<?php

namespace App\Services;

use App\Services\Accounting\CurrencyNormalizationService;

/**
 * Read-only receipt pricing. Never consult today's product price for a reprint.
 * The sale's saved amounts remain authoritative; savings are informational.
 */
class ReceiptDiscountPresenter
{
    private const SCALE = 18;

    public function line($line, bool $showItemDiscounts = true, int $precision = 2, bool $allowRegularComparison = true): array
    {
        $precision = $this->precision($precision);
        $qty = $this->decimal($this->value($line, 'qty'));
        $total = $this->decimal($this->value($line, 'total'));
        $tax = $this->decimal($this->value($line, 'tax', '0'));
        $discount = $this->decimal($this->value($line, 'discount', '0'));
        $validLine = $qty !== null && bccomp($qty, '0', self::SCALE) > 0 && $total !== null;
        $savings = $validLine && $discount !== null ? $this->round($discount, $precision) : $this->round('0', $precision);

        $result = [
            'unit_price' => $validLine ? bcdiv($total, $qty, self::SCALE) : '0',
            'unit_price_decimals' => $precision,
            'regular_unit_price' => null,
            'regular_price_decimals' => $precision,
            'item_savings' => $savings,
            'has_discount' => bccomp($savings, '0', $precision) > 0,
            'show_details' => false,
            'tax_basis' => null,
            'line_tax' => $this->round($tax ?? '0', $precision),
            'snapshot_valid' => false,
        ];
        $result['show_details'] = $showItemDiscounts && $result['has_discount'];

        if (!$validLine || !$allowRegularComparison) {
            return $result;
        }

        $snapshot = $this->value($line, 'receipt_pricing_snapshot');
        $hasSnapshot = $snapshot !== null && $snapshot !== '';
        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true);
        }
        if (is_array($snapshot) && ($snapshot['version'] ?? null) === 1) {
            $reference = $this->decimal($snapshot['reference_unit_price'] ?? null);
            $entered = $this->decimal($snapshot['entered_unit_price'] ?? null);
            $unitDiscount = $this->decimal($snapshot['unit_discount'] ?? null);
            $taxMethod = $snapshot['tax_method'] ?? null;
            if ($reference !== null && $entered !== null && $unitDiscount !== null && $discount !== null && $tax !== null
                && in_array($taxMethod, [1, 2, '1', '2'], true)
                && bccomp($entered, $unitDiscount, self::SCALE) >= 0) {
                $regular = bccomp($reference, $entered, self::SCALE) > 0 ? $reference : $entered;
                $selling = bcsub($entered, $unitDiscount, self::SCALE);
                $expectedDiscount = bcmul(bcsub($regular, $selling, self::SCALE), $qty, self::SCALE);
                $expectedTotal = bcmul($selling, $qty, self::SCALE);
                if ((int) $taxMethod === 1) {
                    $expectedTotal = bcadd($expectedTotal, $tax, self::SCALE);
                }

                // Reject stale/corrupt snapshots and fiscal recalculations. Do not
                // manufacture a comparison that contradicts the saved sale line.
                if ($this->round($expectedDiscount, $precision) === $savings
                    && $this->round($expectedTotal, $precision) === $this->round($total, $precision)) {
                    $result['unit_price'] = $selling;
                    $result['unit_price_decimals'] = $this->unitPrecision($selling, $precision);
                    $result['regular_unit_price'] = $result['has_discount'] ? $regular : null;
                    $result['regular_price_decimals'] = $this->unitPrecision($regular, $precision);
                    $result['tax_basis'] = bccomp($tax, '0', self::SCALE) > 0
                        ? ((int) $taxMethod === 1 ? 'exclusive' : 'inclusive')
                        : null;
                    $result['snapshot_valid'] = true;

                    return $result;
                }
            }
        }

        // Old untaxed lines can be reconstructed from immutable sale amounts.
        // For taxed legacy lines the original tax basis is unknown, so display
        // only their recorded saving, never a guessed regular unit price.
        if (!$hasSnapshot && $tax !== null && bccomp($tax, '0', self::SCALE) === 0 && $result['has_discount']) {
            $result['regular_unit_price'] = bcdiv(bcadd($total, $discount, self::SCALE), $qty, self::SCALE);
        }

        return $result;
    }

    public function summary(iterable $lines, $sale, int $precision = 2, bool $hasReturns = false): array
    {
        $precision = $this->precision($precision);
        $items = '0';
        foreach ($lines as $line) {
            // Reuse line validation so damaged/zero-quantity records do not
            // advertise savings that cannot be associated with a sold item.
            $presented = $this->line($line, false, $precision, false);
            $items = bcadd($items, $presented['item_savings'], self::SCALE);
        }
        $order = $this->round($this->decimal($this->value($sale, 'order_discount', '0')) ?? '0', $precision);
        $coupon = $this->round($this->decimal($this->value($sale, 'coupon_discount', '0')) ?? '0', $precision);
        $total = $this->round(bcadd(bcadd($items, $order, self::SCALE), $coupon, self::SCALE), $precision);

        return [
            'item_savings' => $this->round($items, $precision),
            'order_savings' => $order,
            'coupon_savings' => $coupon,
            'total_savings' => $total,
            'has_savings' => bccomp($total, '0', $precision) > 0,
            'label_key' => $hasReturns ? 'db.receipt_original_sale_savings' : 'db.receipt_total_savings',
        ];
    }

    /** Informational MRP comparison, independent of financial discounts and coupons. */
    public function mrpLine($line, int $precision = 2): ?array
    {
        $precision = $this->precision($precision);
        $mrp = $this->decimal($this->value($line, 'mrp_unit_price'));
        $selling = $this->decimal($this->value($line, 'mrp_selling_unit_price'));
        $qty = $this->decimal($this->value($line, 'qty'));
        if ($mrp === null || $selling === null || $qty === null
            || bccomp($mrp, '0', self::SCALE) <= 0 || bccomp($qty, '0', self::SCALE) <= 0) {
            return null;
        }

        $difference = bcsub($mrp, $selling, self::SCALE);
        $saving = bccomp($difference, '0', self::SCALE) > 0
            ? bcmul($difference, $qty, self::SCALE) : '0';

        return [
            'mrp_unit_price' => $mrp,
            'selling_unit_price' => $selling,
            'unit_price_decimals' => $this->unitPrecision($selling, $precision),
            'mrp_price_decimals' => $this->unitPrecision($mrp, $precision),
            'item_savings' => $this->round($saving, $precision),
        ];
    }

    public function mrpSummary(iterable $lines, int $precision = 2, bool $hasReturns = false): array
    {
        $precision = $this->precision($precision);
        $total = '0';
        $hasMrp = false;
        foreach ($lines as $line) {
            $item = $this->mrpLine($line, $precision);
            if ($item !== null) {
                $hasMrp = true;
                $total = bcadd($total, $item['item_savings'], self::SCALE);
            }
        }

        return [
            'has_mrp' => $hasMrp,
            'total_savings' => $this->round($total, $precision),
            'label_key' => $hasReturns ? 'db.mrp_original_sale_savings' : 'db.Total Discount',
        ];
    }

    private function value($record, string $key, $default = null)
    {
        return is_array($record) ? ($record[$key] ?? $default) : ($record->{$key} ?? $default);
    }

    private function precision(int $precision): int
    {
        return max(0, min(10, $precision));
    }

    private function unitPrecision(string $amount, int $minimum): int
    {
        $fraction = explode('.', $amount, 2)[1] ?? '';

        return max($minimum, min(10, strlen(rtrim($fraction, '0'))));
    }

    private function round(string $amount, int $precision): string
    {
        return CurrencyNormalizationService::roundHalfUp($amount, $precision);
    }

    private function decimal($value): ?string
    {
        if (is_float($value)) {
            if (!is_finite($value) || $value < 0) {
                return null;
            }
            $value = sprintf('%.10F', $value);
        } elseif (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = trim((string) $value);
        if (!preg_match('/^\d{1,15}(?:\.\d{1,10})?$/D', $value)) {
            return null;
        }

        return $value;
    }
}
