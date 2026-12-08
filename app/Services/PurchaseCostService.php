<?php

namespace App\Services;

use InvalidArgumentException;

/** Cost conversion only; purchase lines and accounting policy are not rewritten. */
class PurchaseCostService
{
    public function toBaseUnit(float $cost, string $operator, float $factor): float
    {
        if (!is_finite($factor) || $factor <= 0 || !in_array($operator, ['*', '/'], true)) {
            throw new InvalidArgumentException('Purchase unit requires a positive conversion factor and a valid operator.');
        }

        return $operator === '*' ? $cost / $factor : $cost * $factor;
    }

    /**
     * Master: company currency/base unit, after line discount, with the product's
     * configured tax method. Inclusive master costs include tax, as in product
     * opening stock and purchase lookup. Net receipt costs remain tax-exclusive.
     * Variant additional_cost is already a company-currency/base-unit amount;
     * remove it because lookup adds it to the shared product cost again.
     */
    public function masterCost(float $netCost, float $grossCost, int $taxMethod, object $unit,
        float $exchangeRate, float $variantAdditionalCost = 0): float
    {
        if (!is_finite($exchangeRate) || $exchangeRate <= 0) {
            throw new InvalidArgumentException('Purchase exchange rate must be positive.');
        }
        // Use the gross input directly for inclusive products: reconstructing it
        // from a rounded net cost would accumulate fractional-cent drift.
        $cost = $taxMethod === 1 ? $netCost : $grossCost;

        return $this->toBaseUnit($cost, $unit->operator, (float) $unit->operation_value)
            / $exchangeRate - $variantAdditionalCost;
    }

    /**
     * Calculate a product-master selling price from an imported purchase line.
     * Both the cost and a flat margin are normalized from the purchase unit and
     * transaction currency before they are compared with products.price.
     */
    public function masterSellingPrice(float $netCost, float $grossCost, int $taxMethod, object $unit,
        float $exchangeRate, float $margin, string $marginType): float
    {
        if (!in_array($marginType, ['percentage', 'flat'], true)) {
            throw new InvalidArgumentException('Purchase margin type must be percentage or flat.');
        }

        $baseCost = $this->masterCost($netCost, $grossCost, $taxMethod, $unit, $exchangeRate);
        if ($marginType === 'percentage') {
            return $baseCost + ($baseCost * $margin / 100);
        }

        $baseMargin = $this->toBaseUnit($margin, $unit->operator, (float) $unit->operation_value)
            / $exchangeRate;

        return $baseCost + $baseMargin;
    }

    /** Restore the undiscounted form input in transaction currency/base units. */
    public function formCost(object $line, int $taxMethod, string $operator, float $factor): float
    {
        $taxMethod = (int) ($line->tax_method_snapshot ?? $taxMethod);
        $quantity = (float) $line->qty;
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Purchase line quantity must be positive.');
        }
        if (isset($line->raw_unit_cost)) {
            $cost = (float) $line->raw_unit_cost;
        } else {
            // Legacy line unit costs may already have been rounded to 2/3 dp.
            // Reconstruct from the authoritative persisted total so merely
            // opening and saving an invoice does not alter its monetary value.
            $cost = $taxMethod === 1
                ? ((float) $line->total - (float) $line->tax) / $quantity
                : (float) $line->total / $quantity;
            $cost += (float) $line->discount / $quantity;
        }

        return $this->toBaseUnit($cost, $operator, $factor);
    }
}
