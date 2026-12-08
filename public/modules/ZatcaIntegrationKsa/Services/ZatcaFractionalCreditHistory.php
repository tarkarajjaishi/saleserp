<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline candidate: replay each disclosed partial allocation, never trust an aggregate alone. */
class ZatcaFractionalCreditHistory
{
    public function replay(string $originalNet, string $originalVat, string $originalQuantity,
        string $rate, array $credits): array
    {
        if (!array_is_list($credits)) {
            throw new InvalidArgumentException('Fractional credit history must be in original issue order.');
        }
        $math = new ZatcaInvoiceArithmetic;
        $previousNet = $previousVat = '0.00';
        $previousQuantity = '0.000000';
        $gross = '0.00';
        $allocator = new ZatcaFractionalCreditAllocation;
        foreach ($credits as $credit) {
            $required = [
                'quantity', 'net', 'vat', 'gross', 'remaining_net', 'remaining_vat',
                'rounding_adjustment', 'ideal_gross',
            ];
            $keys = is_array($credit) ? array_keys($credit) : [];
            sort($keys);
            sort($required);
            if (!is_array($credit) || $keys !== $required) {
                throw new InvalidArgumentException('Fractional credit history has an unsupported evidence shape.');
            }
            $quantity = $math->decimal($credit['quantity'], 6);
            $expected = $allocator->calculate($originalNet, $originalVat, $originalQuantity,
                $previousNet, $previousVat, $previousQuantity, $quantity, $rate);
            $actual = $credit;
            unset($actual['quantity']);
            ksort($actual, SORT_STRING);
            ksort($expected, SORT_STRING);
            if ($actual !== $expected) {
                throw new InvalidArgumentException('Fractional credit history differs from its original entitlement.');
            }
            $previousQuantity = bcadd($previousQuantity, $quantity, 6);
            $previousNet = bcadd($previousNet, $credit['net'], 2);
            $previousVat = bcadd($previousVat, $credit['vat'], 2);
            $gross = bcadd($gross, $credit['gross'], 2);
        }
        return ['quantity' => $previousQuantity, 'net' => $previousNet,
            'vat' => $previousVat, 'gross' => $gross,
            'remaining_net' => bcsub($math->decimal($originalNet), $previousNet, 2),
            'remaining_vat' => bcsub($math->decimal($originalVat), $previousVat, 2)];
    }
}
