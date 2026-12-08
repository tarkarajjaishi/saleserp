<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Corecave\Zatca\Invoice\LineItem;
use InvalidArgumentException;

/** Offline candidate only: preserve frozen item cents and VAT at the original rate. */
class ZatcaFractionalCreditAllocation
{
    public function calculate(string $originalNet, string $originalVat, string $originalQuantity,
        string $previousNet, string $previousVat, string $previousQuantity,
        string $quantity, string $rate): array
    {
        $math = new ZatcaInvoiceArithmetic;
        $allocator = new ZatcaAmountAllocator;
        $originalNet = $math->decimal($originalNet);
        $originalVat = $math->decimal($originalVat);
        $previousNet = $math->decimal($previousNet);
        $previousVat = $math->decimal($previousVat);
        $originalQuantity = $math->decimal($originalQuantity, 6);
        $previousQuantity = $math->decimal($previousQuantity, 6);
        $quantity = $math->decimal($quantity, 6);
        $rate = $math->decimal($rate);
        $newQuantity = bcadd($previousQuantity, $quantity, 6);
        if (bccomp($rate, '0.00', 2) < 0 || bccomp($rate, '100.00', 2) > 0
            || bccomp($quantity, '0.000000', 6) <= 0
            || bccomp($newQuantity, $originalQuantity, 6) > 0
            || bccomp($previousNet, $originalNet, 2) > 0
            || bccomp($previousVat, $originalVat, 2) > 0
            || $this->roundedVat($originalNet, $rate) !== $originalVat) {
            throw new InvalidArgumentException('Invalid frozen standard-rated credit entitlement.');
        }
        $remainingNet = bcsub($originalNet, $previousNet, 2);
        $remainingVat = bcsub($originalVat, $previousVat, 2);
        $idealNet = $allocator->returnShare($originalNet, $originalQuantity, $previousQuantity, $quantity, $previousNet);
        $idealVat = $allocator->returnShare($originalVat, $originalQuantity, $previousQuantity, $quantity, $previousVat);
        $idealGross = bcadd($idealNet, $idealVat, 2);
        $final = bccomp($newQuantity, $originalQuantity, 6) === 0;
        $idealCents = bcmul($idealNet, '100', 0);
        $candidates = [];
        // A bounded cent search, never a change to the original entitlement.
        foreach (range(-10, 10) as $shift) {
            $candidateCents = bcadd($idealCents, (string) $shift, 0);
            if (bccomp($candidateCents, '0', 0) < 0) { continue; }
            $net = bcdiv($candidateCents, '100', 2);
            if (bccomp($net, $remainingNet, 2) > 0 || ($final && $net !== $remainingNet)) { continue; }
            $vat = $this->roundedVat($net, $rate);
            if (bccomp($vat, $remainingVat, 2) > 0) { continue; }
            $afterNet = bcsub($remainingNet, $net, 2);
            $afterVat = bcsub($remainingVat, $vat, 2);
            $afterQuantity = bcsub($originalQuantity, $newQuantity, 6);
            if (($final && ($afterNet !== '0.00' || $afterVat !== '0.00'))
                || (!$final && $this->roundedVat($afterNet, $rate) !== $afterVat)
                || !$this->packageCanRepresent($net, $vat, $quantity, $rate)
                || (!$final && !$this->packageCanRepresent($afterNet, $afterVat, $afterQuantity, $rate))) {
                continue;
            }
            $gross = bcadd($net, $vat, 2);
            $delta = bcsub($gross, $idealGross, 2);
            $candidates[] = ['net' => $net, 'vat' => $vat, 'gross' => $gross,
                'remaining_net' => $afterNet, 'remaining_vat' => $afterVat,
                'rounding_adjustment' => $delta,
                'score' => [abs((int) bcmul($delta, '100', 0)), abs($shift), (int) $candidateCents]];
        }
        if ($candidates === []) {
            throw new InvalidArgumentException('No supported cent allocation preserves this partial credit and its remaining VAT.');
        }
        usort($candidates, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);
        $selected = $candidates[0];
        unset($selected['score']);
        return $selected + ['ideal_gross' => $idealGross];
    }

    private function roundedVat(string $net, string $rate): string
    {
        return bcadd(bcdiv(bcmul($net, $rate, 4), '100', 6), '0.005', 2);
    }

    private function packageCanRepresent(string $net, string $vat, string $quantity, string $rate): bool
    {
        $math = new ZatcaInvoiceArithmetic;
        $price = (new ZatcaCategorizedPricingPlan)->unitPrice($net, $quantity);
        $line = LineItem::fromArray(['name' => 'Candidate only', 'quantity' => $quantity,
            'unit_price' => $price, 'vat_rate' => (float) $rate]);
        return $math->decimal($line->getSubtotal()) === $net
            && $math->decimal($line->getVatAmount()) === $vat;
    }
}
