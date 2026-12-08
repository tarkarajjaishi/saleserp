<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/**
 * Decimal-only document allowance/charge arithmetic for standard-rated groups.
 * All supplied amounts are NET of VAT. Never reinterpret existing SalePro
 * discounts as net amounts: the checkout/UI integration must establish that.
 * Not wired into live pricing until XML, returns and checkout agree.
 */
class ZatcaAdjustmentCalculator
{
    public function calculate(array $lines, array $adjustments = []): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('At least one taxable line is required.');
        }
        $groups = [];
        $lineTotal = $allowances = $charges = '0.00';
        foreach ($lines as $line) {
            $amount = $this->decimal($line['taxable_amount'] ?? null);
            $rate = $this->rate($line['vat_rate'] ?? null);
            $groups[$rate] = bcadd($groups[$rate] ?? '0.00', $amount, 2);
            $lineTotal = bcadd($lineTotal, $amount, 2);
        }
        foreach ($adjustments as $adjustment) {
            $kind = $adjustment['kind'] ?? null;
            if (! in_array($kind, ['allowance', 'charge'], true) || trim((string) ($adjustment['reason'] ?? '')) === '') {
                throw new InvalidArgumentException('Every adjustment needs a charge/allowance type and reason.');
            }
            $amount = $this->decimal($adjustment['amount'] ?? null);
            $rate = $this->rate($adjustment['vat_rate'] ?? null);
            if ($kind === 'allowance' && ! array_key_exists($rate, $groups)) {
                throw new InvalidArgumentException('An allowance must reference an existing taxable VAT group.');
            }
            $groups[$rate] = $kind === 'charge'
                ? bcadd($groups[$rate] ?? '0.00', $amount, 2)
                : bcsub($groups[$rate], $amount, 2);
            if ($kind === 'charge') {
                $charges = bcadd($charges, $amount, 2);
            } else {
                $allowances = bcadd($allowances, $amount, 2);
            }
        }
        ksort($groups, SORT_NUMERIC);
        $vatTotal = '0.00';
        $breakdown = [];
        foreach ($groups as $rate => $amount) {
            if (bccomp($amount, '0', 2) < 0) {
                throw new InvalidArgumentException('Allowances exceed the taxable amount of their VAT group.');
            }
            $vat = bcadd(bcdiv(bcmul($amount, (string) $rate, 4), '100', 6), '0.005', 2);
            $vatTotal = bcadd($vatTotal, $vat, 2);
            $breakdown[] = ['vat_category' => 'S', 'vat_rate' => (string) $rate, 'taxable_amount' => $amount, 'vat_amount' => $vat];
        }
        $taxExclusive = bcsub(bcadd($lineTotal, $charges, 2), $allowances, 2);

        return [
            'line_extension_amount' => $lineTotal, 'allowance_total' => $allowances,
            'charge_total' => $charges, 'tax_exclusive_amount' => $taxExclusive,
            'vat_total' => $vatTotal, 'tax_inclusive_amount' => bcadd($taxExclusive, $vatTotal, 2),
            'vat_breakdown' => $breakdown,
        ];
    }

    private function decimal(mixed $value): string
    {
        // Reject floating-point inputs, negatives, exponent notation and silent
        // rounding. The caller must supply its authoritative two-decimal net value.
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', (string) $value)) {
            throw new InvalidArgumentException('A non-negative decimal string with at most two decimal places is required.');
        }

        return bcadd((string) $value, '0', 2);
    }

    private function rate(mixed $value): string
    {
        $rate = $this->decimal($value);
        if (bccomp($rate, '0', 2) <= 0 || bccomp($rate, '100', 2) > 0) {
            throw new InvalidArgumentException('This calculator requires an explicit positive VAT rate; zero/exempt categories need separate mapping.');
        }

        return $rate;
    }
}
