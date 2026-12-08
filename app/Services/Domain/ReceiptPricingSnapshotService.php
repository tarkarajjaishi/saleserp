<?php

namespace App\Services\Domain;

use App\Exceptions\SaleValidationException;

/**
 * Versioned POS price intent, retained with the sale rather than read from today's
 * catalog when an old receipt is printed. All prices use the selected sale unit
 * and the product's input tax basis (1 = exclusive, 2 = inclusive).
 */
class ReceiptPricingSnapshotService
{
    private const FIELDS = [
        'version', 'reference_unit_price', 'entered_unit_price', 'unit_discount', 'tax_method',
    ];

    /** Validate optional parallel price intent and derive its one line discount. */
    public function normalizeData(array $data, int $decimalPlaces = 2): array
    {
        if (!array_key_exists('receipt_pricing_snapshot', $data)
            || $data['receipt_pricing_snapshot'] === null) {
            return $data;
        }

        $snapshots = $data['receipt_pricing_snapshot'];
        $productIds = $data['product_id'] ?? [];
        if (!is_array($snapshots) || !is_array($productIds)
            || array_keys($snapshots) !== array_keys($productIds)) {
            $this->invalid('Receipt prices must match the product rows.');
        }

        foreach ($snapshots as $index => $rawSnapshot) {
            $snapshot = $this->normalizeSnapshot($rawSnapshot, $index);
            $data['receipt_pricing_snapshot'][$index] = $snapshot;
            if ($snapshot === null) {
                continue;
            }

            $qty = $this->decimal($data['qty'][$index] ?? null, $index);
            if (bccomp($qty, '0', 10) <= 0) {
                $this->invalid('Receipt prices require a positive quantity.', $index);
            }
            $amounts = $this->amounts($snapshot, $qty, $decimalPlaces);
            if (isset($data['discount'][$index])
                && !$this->moneyMatches($data['discount'][$index], $amounts['discount'], $decimalPlaces)) {
                $this->invalid('The product discount does not match the entered prices. Refresh the item and try again.', $index);
            }
            $data['discount'][$index] = $amounts['discount'];
        }

        return $data;
    }

    /** Decode browser JSON and canonicalize it for storage and request replay. */
    public function normalizeSnapshot(mixed $value, int|string $index = 0): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            if (strlen($value) > 2048) {
                $this->invalid('Receipt price data is too long.', $index);
            }
            try {
                $value = json_decode($value, true, 8, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $this->invalid('Receipt price data is invalid.', $index);
            }
        }
        if (!is_array($value) || array_is_list($value)
            || count($value) !== count(self::FIELDS)
            || array_diff(self::FIELDS, array_keys($value))
            || ($value['version'] ?? null) !== 1
            || !in_array($value['tax_method'] ?? null, [1, 2, '1', '2'], true)) {
            $this->invalid('Receipt price data is invalid.', $index);
        }

        $reference = $this->decimal($value['reference_unit_price'], $index);
        $entered = $this->decimal($value['entered_unit_price'], $index);
        $discount = $this->decimal($value['unit_discount'], $index);
        if (bccomp($discount, $entered, 10) > 0) {
            $this->invalid('A product discount cannot exceed its entered unit price.', $index);
        }

        return [
            'version' => 1,
            'reference_unit_price' => $reference,
            'entered_unit_price' => $entered,
            'unit_discount' => $discount,
            'tax_method' => (int) $value['tax_method'],
        ];
    }

    /** @return array{original_unit_price:string, effective_unit_price:string, discount:string} */
    public function amounts(array $snapshot, string|int|float $qty, int $decimalPlaces = 2): array
    {
        $qty = $this->decimal($qty, 0);
        $original = bccomp($snapshot['reference_unit_price'], $snapshot['entered_unit_price'], 10) >= 0
            ? $snapshot['reference_unit_price'] : $snapshot['entered_unit_price'];
        $effective = bcsub($snapshot['entered_unit_price'], $snapshot['unit_discount'], 10);
        $discount = bcmul(bcsub($original, $effective, 10), $qty, 12);

        return [
            'original_unit_price' => $original,
            'effective_unit_price' => $this->trimDecimal($effective),
            'discount' => number_format(round((float) $discount, $decimalPlaces), $decimalPlaces, '.', ''),
        ];
    }

    /** Check submitted totals against the authoritative tax result before payment. */
    public function assertSubmittedAmounts(array $data, int|string $index, array $expected, int $decimalPlaces = 2): void
    {
        foreach (['net_unit_price' => 'net_unit_price', 'tax' => 'tax', 'subtotal' => 'total'] as $field => $resultField) {
            if (isset($data[$field][$index]) && $data[$field][$index] !== ''
                && !$this->moneyMatches($data[$field][$index], $expected[$resultField], $decimalPlaces)) {
                $this->invalid('The item prices or taxes changed. Refresh the item and try again.', $index);
            }
        }
    }

    /**
     * India GST's calculator accepts a before-discount, tax-exclusive price.
     * POS submits the after-discount net price even for inclusive products.
     * Rebuild that calculator input locally; never replace the submitted/stored
     * net price, and never interpret an inclusive reference price as exclusive.
     */
    public function fiscalNetUnitPrices(array $data, int $decimalPlaces = 2): array
    {
        $data = $this->normalizeData($data, $decimalPlaces);
        $prices = $data['net_unit_price'] ?? [];
        foreach ($data['receipt_pricing_snapshot'] ?? [] as $index => $snapshot) {
            if ($snapshot === null) {
                continue;
            }
            $net = $this->decimal($prices[$index] ?? null, $index);
            $qty = $this->decimal($data['qty'][$index] ?? null, $index);
            $prices[$index] = $this->trimDecimal(bcadd(
                $net, bcdiv((string) $data['discount'][$index], $qty, 10), 10
            ));
        }

        return $prices;
    }

    /**
     * Build a receipt comparison only when it agrees with the values actually
     * being saved. Fiscal modules may allocate invoice discounts or replace tax
     * results; omit a comparison in that case rather than change their amounts.
     * The caller supplies the authoritative historical tax method in $data.
     */
    public function persistenceSnapshot(array $data, int|string $index, array $persistedLine, int $decimalPlaces = 2): ?array
    {
        $snapshot = $this->normalizeSnapshot($data['receipt_pricing_snapshot'][$index] ?? null, $index);
        if ($snapshot === null || !isset($data['tax_method'][$index])
            || (int) $data['tax_method'][$index] !== $snapshot['tax_method']) {
            return null;
        }
        $qty = $persistedLine['qty'] ?? 0;
        if (!is_numeric($qty) || !is_finite((float) $qty) || (float) $qty <= 0) {
            return null;
        }
        $amounts = $this->amounts($snapshot, $qty, $decimalPlaces);
        $expected = (new TaxCalculationService())->calculateLineTax(
            (float) $amounts['effective_unit_price'], (float) $qty,
            (float) ($persistedLine['tax_rate'] ?? 0), $snapshot['tax_method'],
            $decimalPlaces, 0.0
        );
        if (!$this->moneyMatches($persistedLine['discount'] ?? null, $amounts['discount'], $decimalPlaces)) {
            return null;
        }
        foreach (['net_unit_price', 'tax', 'total'] as $field) {
            if (!$this->moneyMatches($persistedLine[$field] ?? null, $expected[$field], $decimalPlaces)) {
                return null;
            }
        }

        return $snapshot;
    }

    public function moneyMatches(mixed $actual, mixed $expected, int $decimalPlaces = 2): bool
    {
        if (!is_numeric($actual) || !is_numeric($expected)
            || !is_finite((float) $actual) || !is_finite((float) $expected)
            || (float) $actual < 0 || (float) $expected < 0) {
            return false;
        }
        // A rounded unit amount can differ by half a minor currency unit. A
        // complete extra minor unit is a genuine mismatch, not float noise.
        return abs((float) $actual - (float) $expected) <= (0.5 * (10 ** -$decimalPlaces)) + 1.0e-8;
    }

    private function decimal(mixed $value, int|string $index): string
    {
        if (is_float($value)) {
            if (!is_finite($value) || $value < 0 || $value >= 1000000000000) {
                $this->invalid('Receipt prices must be finite, nonnegative decimal values.', $index);
            }
            $value = number_format($value, 10, '.', '');
        }
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/^\d{1,12}(?:\.\d{1,10})?$/D', trim((string) $value))) {
            $this->invalid('Receipt prices must have at most 12 integer and 10 decimal digits.', $index);
        }
        return $this->trimDecimal(bcadd(trim((string) $value), '0', 10));
    }

    private function trimDecimal(string $value): string
    {
        return str_contains($value, '.') ? (rtrim(rtrim($value, '0'), '.') ?: '0') : $value;
    }

    private function invalid(string $message, int|string|null $index = null): never
    {
        throw new SaleValidationException($message, 'receipt_pricing_snapshot'.($index === null ? '' : '.'.$index));
    }
}
