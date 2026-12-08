<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/**
 * Exact monetary allocation primitive. Does not choose a VAT category, decide
 * whether shipping is refundable, or authorize a refund. Callers supply only
 * eligible lines from one tax group and persist the resulting allocation.
 */
class ZatcaAmountAllocator
{
    /** Largest-remainder split with stable source-line ID tie breaking. */
    public function split(string $amount, array $weights): array
    {
        $cents = $this->cents($amount);
        if ($weights === []) {
            throw new InvalidArgumentException('Allocation requires eligible source lines.');
        }
        $totalWeight = '0';
        $integerWeights = [];
        foreach ($weights as $id => $weight) {
            if (! is_string($weight)) {
                throw new InvalidArgumentException('Allocation weights must be decimal strings.');
            }
            $integerWeights[$id] = $this->cents($weight);
            $totalWeight = bcadd($totalWeight, $integerWeights[$id], 0);
        }
        ksort($integerWeights, SORT_STRING);
        if (bccomp($totalWeight, '0', 0) === 0) {
            if (bccomp($cents, '0', 0) !== 0) {
                throw new InvalidArgumentException('A positive amount cannot be allocated to zero-weight lines.');
            }
            return array_fill_keys(array_keys($integerWeights), '0.00');
        }
        $allocated = '0';
        $parts = $remainders = [];
        foreach ($integerWeights as $id => $weight) {
            $numerator = bcmul($cents, $weight, 0);
            $parts[$id] = bcdiv($numerator, $totalWeight, 0);
            $remainders[$id] = bcmod($numerator, $totalWeight, 0);
            $allocated = bcadd($allocated, $parts[$id], 0);
        }
        $rankedIds = array_keys($parts);
        usort($rankedIds, static function ($a, $b) use ($remainders): int {
            $comparison = bccomp($remainders[$b], $remainders[$a], 0);
            return $comparison !== 0 ? $comparison : strcmp((string) $a, (string) $b);
        });
        // The unallocated remainder is strictly smaller than the line count,
        // even for very large amounts. Never cast the amount itself to an int.
        $remaining = (int) bcsub($cents, $allocated, 0);
        for ($index = 0; $index < $remaining; $index++) {
            $id = $rankedIds[$index];
            $parts[$id] = bcadd($parts[$id], '1', 0);
        }

        return array_map(static fn (string $part): string => bcdiv($part, '100', 2), $parts);
    }

    /**
     * Cumulative apportionment, not independent rounding on each return.
     * Previously credited amount must come from locked stored records, never
     * from the request. A final complete return receives the exact remainder.
     */
    public function returnShare(
        string $originalAmount,
        string $originalQuantity,
        string $previousQuantity,
        string $quantity,
        string $previousAmount
    ): string {
        $originalCents = $this->cents($originalAmount);
        $previousCents = $this->cents($previousAmount);
        $originalUnits = $this->units($originalQuantity);
        $previousUnits = $this->units($previousQuantity);
        $units = $this->units($quantity);
        $cumulativeUnits = bcadd($previousUnits, $units, 0);
        if (bccomp($originalUnits, '0', 0) <= 0 || bccomp($units, '0', 0) <= 0
            || bccomp($cumulativeUnits, $originalUnits, 0) > 0
            || bccomp($previousCents, $originalCents, 0) > 0
            || (bccomp($previousUnits, '0', 0) === 0 && bccomp($previousCents, '0', 0) !== 0)) {
            throw new InvalidArgumentException('Invalid original or previously returned quantity/amount.');
        }
        // Exact rational half-up rounding to cents without decimal truncation.
        $numerator = bcmul($originalCents, $cumulativeUnits, 0);
        $target = bcdiv($numerator, $originalUnits, 0);
        if (bccomp(bcmul(bcmod($numerator, $originalUnits, 0), '2', 0), $originalUnits, 0) >= 0) {
            $target = bcadd($target, '1', 0);
        }
        if (bccomp($target, $previousCents, 0) < 0) {
            throw new InvalidArgumentException('Stored credits exceed the cumulative entitlement; review the history.');
        }

        return bcdiv(bcsub($target, $previousCents, 0), '100', 2);
    }

    private function cents(string $value): string
    {
        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Amounts must be non-negative decimal strings with at most two decimal places.');
        }
        return bcmul($value, '100', 0);
    }

    private function units(string $value): string
    {
        if (! preg_match('/^\d{1,12}(?:\.\d{1,6})?$/D', $value)) {
            throw new InvalidArgumentException('Quantities must be non-negative decimal strings with at most six decimal places.');
        }
        return bcmul($value, '1000000', 0);
    }
}
