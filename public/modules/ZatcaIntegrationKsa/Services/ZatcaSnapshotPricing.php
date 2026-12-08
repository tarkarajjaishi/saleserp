<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use InvalidArgumentException;

/** Revalidate frozen monetary inputs before building an invoice, including retries. */
class ZatcaSnapshotPricing
{
    public function validate(array $snapshot, string $documentType): ?array
    {
        if (($snapshot['schema_version'] ?? null) === 3) {
            return $this->chargedCredit($snapshot, $documentType);
        }
        if (in_array($snapshot['schema_version'] ?? null, [5, 7, 8, 9], true)) {
            return $this->categorizedCredit($snapshot, $documentType);
        }
        $arithmetic = new ZatcaInvoiceArithmetic;
        $totals = (array) ($snapshot['totals'] ?? []);
        $lines = (array) ($snapshot['lines'] ?? []);
        if (! array_key_exists('pricing_plan', $snapshot)) {
            if (($snapshot['schema_version'] ?? 1) !== 1) {
                throw new InvalidArgumentException('Unsupported fiscal snapshot schema or missing pricing plan.');
            }
            $arithmetic->assertNoAdjustments($totals, (array) ($snapshot['document_adjustments'] ?? []));
            $arithmetic->assertUnadjusted($lines, $totals['grand_total'] ?? null, $totals['vat_total'] ?? null);
            return null;
        }

        $schema = $snapshot['schema_version'] ?? null;
        $categorized = in_array($schema, [4, 6], true);
        if (!in_array($schema, [2, 4, 6], true) || $documentType !== 'invoice'
            || ($snapshot['currency'] ?? null) !== 'SAR' || ! is_array($snapshot['pricing_plan'])) {
            throw new InvalidArgumentException('A pricing plan requires a supported versioned SAR sale invoice snapshot.');
        }
        $plan = match ($schema) {
            4 => (new ZatcaCategorizedPricingPlan)->restore($snapshot['pricing_plan']),
            6 => (new ZatcaCategorizedChargePricingPlan)->restore($snapshot['pricing_plan']),
            default => (new ZatcaGrossDiscountPlan)->restore($snapshot['pricing_plan']),
        };
        if ($this->canonical($snapshot['document_adjustments'] ?? null) !== $this->canonical($plan['document_adjustments'])) {
            throw new InvalidArgumentException('Snapshot adjustments do not match the frozen pricing plan.');
        }
        $arithmetic->assertNoAdjustments(array_intersect_key($totals, array_flip([
            'order_tax', 'order_tax_rate',
        ])));
        foreach (['shipping_cost', 'service_charge'] as $field) {
            if ($arithmetic->decimal($totals[$field] ?? 0) !== ($plan['charge_inputs'][$field]['gross_amount'] ?? '0.00')) {
                throw new InvalidArgumentException('Snapshot '.$field.' does not match its frozen charge pricing.');
            }
        }
        foreach (['line_total' => $plan['original_gross'], 'grand_total' => $plan['totals']['tax_inclusive_amount'],
            'vat_total' => $plan['totals']['vat_total'], 'order_discount' => $plan['inputs']['order_discount'],
            'coupon_discount' => $plan['inputs']['coupon_discount']] as $field => $expected) {
            if ($arithmetic->decimal($totals[$field] ?? null) !== $expected) {
                throw new InvalidArgumentException('Snapshot '.$field.' does not match the frozen pricing plan.');
            }
        }
        $expectedLines = array_column($plan['original_lines'], null, 'source_line_id');
        $seen = [];
        $originalVat = '0.00';
        foreach ($lines as $line) {
            $id = (string) ($line['source_line_id'] ?? '');
            if (! isset($expectedLines[$id]) || isset($seen[$id])) {
                throw new InvalidArgumentException('Snapshot must identify each pricing-plan source line exactly once.');
            }
            $seen[$id] = true;
            if ($categorized && $this->canonical($line['tax'] ?? null) !== $this->canonical($expectedLines[$id]['tax'])) {
                throw new InvalidArgumentException('Snapshot line classification differs from its frozen pricing plan.');
            }
            foreach (['quantity' => 6, 'taxable_amount' => 2, 'vat_amount' => 2, 'vat_rate' => 2, 'line_total' => 2] as $field => $scale) {
                if ($arithmetic->decimal($line[$field] ?? null, $scale) !== $expectedLines[$id][$field]) {
                    throw new InvalidArgumentException('Snapshot source line does not match the frozen pricing plan: '.$field.'.');
                }
            }
            $originalVat = bcadd($originalVat, $expectedLines[$id]['vat_amount'], 2);
        }
        if (count($seen) !== count($expectedLines)) {
            throw new InvalidArgumentException('Snapshot is missing a pricing-plan source line.');
        }
        // Also verifies that serialized quantity/net unit price can reproduce the
        // original amounts. The allowance is applied once at document level.
        if ($categorized) {
            (new ZatcaCategorizedPricingPlan)->assertLines($lines);
        } else {
            $arithmetic->assertUnadjusted($lines, $plan['original_gross'], $originalVat);
        }
        return $plan;
    }

    /** Reconstruct an explicitly charged credit using frozen original allocations. */
    private function chargedCredit(array $snapshot, string $documentType): array
    {
        if ($documentType !== 'credit_note' || ($snapshot['currency'] ?? null) !== 'SAR'
            || !is_array($snapshot['original_pricing_snapshot'] ?? null)
            || ($snapshot['original_pricing_snapshot']['schema_version'] ?? null) !== 2
            || ($snapshot['return_pricing']['version'] ?? null) !== 2
            || !is_array($snapshot['return_pricing']['plan'] ?? null)
            || ($snapshot['return_pricing']['plan']['version'] ?? null) !== 2
            || array_key_exists('pricing_plan', $snapshot)) {
            throw new InvalidArgumentException('A charged credit requires its versioned return plan and frozen original invoice.');
        }
        $plan = (new ZatcaDiscountedReturnPlan)->restore($snapshot['original_pricing_snapshot'], $snapshot['return_pricing']['plan']);
        foreach (['totals', 'document_adjustments'] as $field) {
            if ($this->canonical($snapshot[$field] ?? null) !== $this->canonical($plan[$field])) {
                throw new InvalidArgumentException('Credit snapshot '.$field.' differs from its frozen return plan.');
            }
        }
        $links = $snapshot['return_pricing']['line_links'] ?? null;
        if (!is_array($links) || !array_is_list($links) || count($links) !== count($plan['lines'])) {
            throw new InvalidArgumentException('Charged credit original/return line linkage is missing.');
        }
        $map = $used = [];
        foreach ($links as $link) {
            if (!is_array($link)) { throw new InvalidArgumentException('Invalid charged credit line link.'); }
            $original = (string) ($link['product_sale_id'] ?? '');
            $returned = (string) ($link['product_return_id'] ?? '');
            if (!preg_match('/^[1-9][0-9]{0,17}$/D', $original) || !preg_match('/^[1-9][0-9]{0,17}$/D', $returned)
                || isset($map[$original]) || isset($used[$returned])) {
                throw new InvalidArgumentException('Charged credit line links must be distinct positive identities.');
            }
            $map[$original] = $returned;
            $used[$returned] = true;
        }
        $expectedLines = [];
        foreach ($plan['lines'] as $line) {
            $original = (string) $line['source_line_id'];
            if (!isset($map[$original])) { throw new InvalidArgumentException('Charged credit source line is not linked.'); }
            $line['original_source_line_id'] = $original;
            $line['source_line_id'] = $map[$original];
            $expectedLines[] = $line;
        }
        $actualLines = $snapshot['lines'] ?? null;
        if (!is_array($actualLines)) { throw new InvalidArgumentException('Charged credit lines are missing.'); }
        // Database IDs may be integers in the envelope and strings in JSON plans.
        foreach ($actualLines as &$line) {
            if (!is_array($line)) { throw new InvalidArgumentException('Invalid charged credit line.'); }
            $line['source_line_id'] = (string) ($line['source_line_id'] ?? '');
            $line['original_source_line_id'] = (string) ($line['original_source_line_id'] ?? '');
        }
        unset($line);
        if ($this->canonical($actualLines) !== $this->canonical($expectedLines)) {
            throw new InvalidArgumentException('Charged credit lines differ from the frozen original and return amounts.');
        }
        $totals = (new ZatcaChargeRefundPlan)->combinedTotals($snapshot['original_pricing_snapshot'], $plan['charge_refund_plan'], $plan['lines']);
        return ['document_adjustments' => $plan['document_adjustments'], 'totals' => $totals,
            'gross_discount_total' => '0.00', 'gross_charge_total' => $plan['charge_refund_plan']['totals']['gross_amount']];
    }

    private function categorizedCredit(array $snapshot, string $documentType): array
    {
        $original = $snapshot['original_pricing_snapshot'] ?? null;
        $stored = $snapshot['return_pricing'] ?? null;
        $charged = in_array($snapshot['schema_version'] ?? null, [7, 9], true);
        $fractional = in_array($snapshot['schema_version'] ?? null, [8, 9], true);
        $sourceSchema = $charged ? 6 : 4;
        $planVersion = $charged ? ($fractional ? 6 : 4) : ($fractional ? 5 : 3);
        if ($documentType !== 'credit_note' || ($snapshot['currency'] ?? null) !== 'SAR'
            || !is_array($original) || ($original['schema_version'] ?? null) !== $sourceSchema
            || !is_array($stored) || ($stored['version'] ?? null) !== $planVersion
            || !is_array($stored['plan'] ?? null) || ($stored['plan']['version'] ?? null) !== $planVersion
            || array_key_exists('pricing_plan', $snapshot)
            || (!$charged && ($snapshot['document_adjustments'] ?? null) !== [])) {
            throw new InvalidArgumentException('A categorized credit requires a versioned original and linked return plan.');
        }
        $originalPlan = $this->validate($original, 'invoice');
        $plan = $charged
            ? ($fractional
                ? (new ZatcaFractionalCategorizedChargeReturnPlan)->restore($original, $stored['plan'])
                : (new ZatcaCategorizedChargeReturnPlan)->restore($original, $stored['plan']))
            : ($fractional
                ? (new ZatcaFractionalCategorizedReturnPlan)->restore($originalPlan, $stored['plan'])
                : (new ZatcaCategorizedReturnPlan)->restore($originalPlan, $stored['plan']));
        if ($this->canonical($snapshot['totals'] ?? null) !== $this->canonical($plan['totals'])) {
            throw new InvalidArgumentException('Categorized credit totals differ from its original entitlement.');
        }
        if ($charged && $this->canonical($snapshot['document_adjustments'] ?? null)
            !== $this->canonical($plan['document_adjustments'])) {
            throw new InvalidArgumentException('Categorized charge credit adjustments differ from its frozen refund.');
        }
        $links = $stored['line_links'] ?? null;
        if (!is_array($links) || !array_is_list($links) || count($links) !== count($plan['lines'])) {
            throw new InvalidArgumentException('Categorized credit original/return line links are missing.');
        }
        $map = $used = [];
        foreach ($links as $link) {
            if (!is_array($link)) { throw new InvalidArgumentException('Invalid categorized credit line link.'); }
            $source = (string) ($link['product_sale_id'] ?? '');
            $returned = (string) ($link['product_return_id'] ?? '');
            if (!preg_match('/^[1-9][0-9]{0,17}$/D', $source) || !preg_match('/^[1-9][0-9]{0,17}$/D', $returned)
                || isset($map[$source]) || isset($used[$returned])) {
                throw new InvalidArgumentException('Categorized credit links must be distinct positive identities.');
            }
            $map[$source] = $returned;
            $used[$returned] = true;
        }
        $details = array_column($original['lines'], null, 'source_line_id');
        $expected = [];
        foreach ($plan['lines'] as $line) {
            $source = (string) $line['source_line_id'];
            if (!isset($map[$source], $details[$source])) {
                throw new InvalidArgumentException('Categorized credit original line is not linked.');
            }
            $line['original_source_line_id'] = $source;
            $line['source_line_id'] = $map[$source];
            $line += ['name' => $details[$source]['name'], 'unit_code' => $details[$source]['unit_code'],
                'identifiers' => $details[$source]['identifiers'] ?? [], 'salepro_discount' => '0.00'];
            $expected[] = $line;
        }
        $lines = $snapshot['lines'] ?? null;
        if (!is_array($lines) || !array_is_list($lines) || count($lines) !== count($expected)) {
            throw new InvalidArgumentException('Categorized credit lines are missing.');
        }
        foreach ($lines as &$line) {
            if (!is_array($line)) { throw new InvalidArgumentException('Invalid categorized credit line.'); }
            $line['source_line_id'] = (string) ($line['source_line_id'] ?? '');
            $line['original_source_line_id'] = (string) ($line['original_source_line_id'] ?? '');
        }
        unset($line);
        if ($this->canonical($lines) !== $this->canonical($expected)) {
            throw new InvalidArgumentException('Categorized credit lines differ from the frozen source and return plan.');
        }
        // Build the credit XML contract with actual return-line IDs. The
        // original entitlement is checked above, and no allowance is applied twice.
        $chargeInputs = [];
        if ($charged) {
            foreach ($plan['charge_refund_plan']['charges'] as $charge) {
                $chargeInputs[$charge['source']] = ['gross_amount' => $charge['gross_amount'],
                    'vat_category' => 'S', 'vat_rate' => $originalPlan['charge_inputs'][$charge['source']]['vat_rate']];
            }
        }
        $creditPricing = $chargeInputs === []
            ? (new ZatcaCategorizedPricingPlan)->calculate($lines, [])
            : (new ZatcaCategorizedChargePricingPlan)->calculate($lines, [], $chargeInputs);
        (new ZatcaCategorizedDocumentRules)->assertSupported($creditPricing);
        if ($charged && $this->canonical($creditPricing['document_adjustments'])
            !== $this->canonical($plan['document_adjustments'])) {
            throw new InvalidArgumentException('Categorized charge credit XML adjustments differ from the stored return.');
        }
        foreach (['line_extension_amount', 'tax_exclusive_amount', 'vat_total', 'tax_inclusive_amount', 'vat_breakdown'] as $field) {
            if ($this->canonical($creditPricing['totals'][$field]) !== $this->canonical($plan['totals'][$field])) {
                throw new InvalidArgumentException('Categorized credit XML amounts differ from the stored return.');
            }
        }
        return $creditPricing;
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) { return $value; }
        if (! array_is_list($value)) { ksort($value); }
        return array_map(fn ($item) => $this->canonical($item), $value);
    }
}
