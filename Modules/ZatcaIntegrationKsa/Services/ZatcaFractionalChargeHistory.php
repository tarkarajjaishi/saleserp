<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline candidate: replay every disclosed charge credit against its frozen entitlement. */
class ZatcaFractionalChargeHistory
{
    public function replay(string $originalNet, string $originalVat, string $rate, array $credits): array
    {
        if (!array_is_list($credits)) {
            throw new InvalidArgumentException('Charge credit history must be in original issue order.');
        }

        $math = new ZatcaInvoiceArithmetic;
        $originalNet = $math->decimal($originalNet);
        $originalVat = $math->decimal($originalVat);
        $previousNet = $previousVat = $gross = '0.00';
        $allocator = new ZatcaFractionalChargeAllocation;
        // Validate the frozen entitlement even when there are no prior credits.
        $allocator->calculate($originalNet, $originalVat, $previousNet, $previousVat, '0.00', $rate);
        foreach ($credits as $credit) {
            $required = [
                'net', 'vat', 'gross', 'remaining_net', 'remaining_vat',
                'requested_gross', 'rounding_adjustment',
            ];
            $keys = is_array($credit) ? array_keys($credit) : [];
            sort($keys);
            sort($required);
            if (!is_array($credit) || $keys !== $required) {
                throw new InvalidArgumentException('Charge credit history has an unsupported evidence shape.');
            }

            $expected = $allocator->calculate($originalNet, $originalVat, $previousNet,
                $previousVat, $credit['requested_gross'], $rate);
            $actual = $credit;
            ksort($actual, SORT_STRING);
            ksort($expected, SORT_STRING);
            if ($actual !== $expected) {
                throw new InvalidArgumentException('Charge credit history differs from its original entitlement.');
            }

            $previousNet = bcadd($previousNet, $credit['net'], 2);
            $previousVat = bcadd($previousVat, $credit['vat'], 2);
            $gross = bcadd($gross, $credit['gross'], 2);
        }

        return ['net' => $previousNet, 'vat' => $previousVat, 'gross' => $gross,
            'remaining_net' => bcsub($originalNet, $previousNet, 2),
            'remaining_vat' => bcsub($originalVat, $previousVat, 2)];
    }
}
