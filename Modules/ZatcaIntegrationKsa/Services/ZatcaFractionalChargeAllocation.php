<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Offline candidate: adjust an explicitly requested charge refund without changing its frozen entitlement. */
class ZatcaFractionalChargeAllocation
{
    public function calculate(string $originalNet, string $originalVat, string $previousNet,
        string $previousVat, string $requestedGross, string $rate): array
    {
        $math = new ZatcaInvoiceArithmetic;
        $originalNet = $math->decimal($originalNet);
        $originalVat = $math->decimal($originalVat);
        $previousNet = $math->decimal($previousNet);
        $previousVat = $math->decimal($previousVat);
        $requestedGross = $math->decimal($requestedGross);
        $rate = $math->decimal($rate);
        if (bccomp($rate, '0.00', 2) <= 0 || bccomp($rate, '100.00', 2) > 0
            || bccomp($previousNet, $originalNet, 2) > 0
            || bccomp($previousVat, $originalVat, 2) > 0
            || $this->vat($originalNet, $rate) !== $originalVat
            || $this->vat($previousNet, $rate) !== $previousVat) {
            throw new InvalidArgumentException('Invalid frozen standard-rated charge entitlement or prior credit.');
        }
        $remainingNet = bcsub($originalNet, $previousNet, 2);
        $remainingVat = bcsub($originalVat, $previousVat, 2);
        $remainingGross = bcadd($remainingNet, $remainingVat, 2);
        $originalGross = bcadd($originalNet, $originalVat, 2);
        // An earlier disclosed upward cent adjustment can leave the final requested
        // share one cent above the actual balance. Only that cent may be corrected.
        if (bccomp($requestedGross, $originalGross, 2) > 0
            || bccomp($requestedGross, bcadd($remainingGross, '0.01', 2), 2) > 0) {
            throw new InvalidArgumentException('Requested charge refund exceeds its remaining entitlement.');
        }
        $requestedCents = bcmul($requestedGross, '100', 0);
        $candidates = [];
        foreach (range(-1, 1) as $shift) {
            // Zero means keep the charge, and a full refund must exhaust it exactly.
            if (($requestedGross === '0.00' || $requestedGross === $remainingGross) && $shift !== 0) { continue; }
            $cents = bcadd($requestedCents, (string) $shift, 0);
            if (bccomp($cents, '0', 0) <= 0 && $requestedGross !== '0.00') { continue; }
            if (bccomp($cents, '0', 0) < 0) { continue; }
            $gross = bcdiv($cents, '100', 2);
            if (bccomp($gross, $remainingGross, 2) > 0) { continue; }
            $split = $this->splitGross($gross, $rate);
            if ($split === null || bccomp($split['net'], $remainingNet, 2) > 0
                || bccomp($split['vat'], $remainingVat, 2) > 0) { continue; }
            $netLeft = bcsub($remainingNet, $split['net'], 2);
            $vatLeft = bcsub($remainingVat, $split['vat'], 2);
            if ($this->vat($netLeft, $rate) !== $vatLeft) { continue; }
            $candidates[] = ['net' => $split['net'], 'vat' => $split['vat'], 'gross' => $gross,
                'remaining_net' => $netLeft, 'remaining_vat' => $vatLeft,
                'requested_gross' => $requestedGross,
                'rounding_adjustment' => bcsub($gross, $requestedGross, 2),
                'score' => [abs($shift), $shift > 0 ? 1 : 0, (int) $cents]];
        }
        if ($candidates === []) {
            throw new InvalidArgumentException('No supported charge refund cent allocation preserves its remaining VAT.');
        }
        usort($candidates, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);
        $chosen = $candidates[0];
        unset($chosen['score']);
        return $chosen;
    }

    private function splitGross(string $gross, string $rate): ?array
    {
        $floor = bcdiv(bcmul($gross, '100', 6), bcadd('100', $rate, 2), 2);
        foreach ([$floor, bcadd($floor, '0.01', 2)] as $net) {
            $vat = $this->vat($net, $rate);
            if (bcadd($net, $vat, 2) === $gross) {
                return ['net' => $net, 'vat' => $vat];
            }
        }
        return null;
    }

    private function vat(string $net, string $rate): string
    {
        return bcadd(bcdiv(bcmul($net, $rate, 4), '100', 6), '0.005', 2);
    }
}
