<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use DOMDocument;
use DOMXPath;
use RuntimeException;

/** Monetary presentation from frozen inputs, cross-checked against fiscal XML. */
class ZatcaFiscalPrintAmounts
{
    public function fromSnapshot(array $snapshot, string $xml, string $documentType): array
    {
        $plan = (new ZatcaSnapshotPricing)->validate($snapshot, $documentType);
        $categorized = in_array($snapshot['schema_version'] ?? null, [4, 5, 6, 7, 8, 9], true);
        $arithmetic = new ZatcaInvoiceArithmetic;
        $lines = array_map(fn (array $line): array => [
            'taxable_amount' => $arithmetic->decimal($line['taxable_amount']),
            'vat_rate' => $arithmetic->decimal($line['vat_rate']),
        ], $snapshot['lines']);
        $totals = $plan['totals'] ?? (new ZatcaAdjustmentCalculator)->calculate($lines);
        (new SaleProXmlValidator)->validate($xml);
        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET); // Validator already rejects malformed XML/DTDs.
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $read = static function (string $path, ?string $default = null) use ($xpath): string {
            $nodes = $xpath->query($path);
            if ($nodes->length === 0 && $default !== null) { return $default; }
            if ($nodes->length !== 1) {
                throw new RuntimeException('Fiscal print requires a single XML field: '.$path);
            }
            return trim($nodes->item(0)->textContent);
        };
        $matches = static function (string $actual, mixed $expected, int $scale = 2) use ($arithmetic): void {
            if ($arithmetic->decimal($actual, $scale) !== $arithmetic->decimal($expected, $scale)) {
                throw new RuntimeException('Fiscal XML and snapshot amounts differ. Printing is blocked; inspect the immutable document.');
            }
        };
        $typeCode = match ($documentType) {
            'invoice' => '388', 'credit_note' => '381',
            default => throw new RuntimeException('This fiscal print document type is not supported.'),
        };
        if ($read('/*/cbc:InvoiceTypeCode') !== $typeCode) {
            throw new RuntimeException('Fiscal XML and print document types differ.');
        }
        if ($read('/*/cbc:DocumentCurrencyCode') !== 'SAR' || ($snapshot['currency'] ?? 'SAR') !== 'SAR') {
            throw new RuntimeException('Fiscal print currently requires SAR amounts.');
        }
        foreach (['LineExtensionAmount' => 'line_extension_amount', 'TaxExclusiveAmount' => 'tax_exclusive_amount',
            'TaxInclusiveAmount' => 'tax_inclusive_amount', 'PayableAmount' => 'tax_inclusive_amount',
            'AllowanceTotalAmount' => 'allowance_total', 'ChargeTotalAmount' => 'charge_total'] as $tag => $key) {
            $optional = in_array($tag, ['AllowanceTotalAmount', 'ChargeTotalAmount'], true);
            $matches($read('/*/cac:LegalMonetaryTotal/cbc:'.$tag, $optional ? '0' : null), $totals[$key]);
        }
        foreach (['PrepaidAmount', 'PayableRoundingAmount'] as $tag) {
            $matches($read('/*/cac:LegalMonetaryTotal/cbc:'.$tag, '0'), '0');
        }
        foreach ($xpath->query('/*/cac:TaxTotal/cbc:TaxAmount') as $tax) {
            $matches(trim($tax->textContent), $totals['vat_total']);
        }
        $adjustments = $plan['document_adjustments'] ?? [];
        if ($xpath->query('/*/cac:AllowanceCharge')->length !== count($adjustments)) {
            throw new RuntimeException('Fiscal XML and snapshot document discounts differ.');
        }
        foreach ($adjustments as $index => $adjustment) {
            $path = '/*/cac:AllowanceCharge['.($index + 1).']/';
            $matches($read($path.'cbc:Amount'), $adjustment['amount']);
            $matches($read($path.'cac:TaxCategory/cbc:Percent'), $adjustment['vat_rate']);
            if ($read($path.'cbc:ChargeIndicator') !== ($adjustment['kind'] === 'charge' ? 'true' : 'false')
                || $read($path.'cbc:AllowanceChargeReason') !== $adjustment['reason']
                || $read($path.'cac:TaxCategory/cbc:ID') !== ($categorized ? $adjustment['tax']['category'] : 'S')) {
                throw new RuntimeException('Fiscal XML and snapshot document discount descriptions differ.');
            }
        }
        if ($categorized) {
            if ($xpath->query('/*/cac:TaxTotal/cac:TaxSubtotal')->length !== count($totals['vat_breakdown'])) {
                throw new RuntimeException('Fiscal XML and snapshot tax breakdown counts differ.');
            }
            foreach ($totals['vat_breakdown'] as $index => $group) {
                $path = '/*/cac:TaxTotal[cac:TaxSubtotal]/cac:TaxSubtotal['.($index + 1).']/';
                $matches($read($path.'cbc:TaxableAmount'), $group['taxable_amount']);
                $matches($read($path.'cbc:TaxAmount'), $group['vat_amount']);
                $matches($read($path.'cac:TaxCategory/cbc:Percent'), $group['tax']['rate']);
                foreach (['ID' => 'category', 'TaxExemptionReasonCode' => 'reason_code', 'TaxExemptionReason' => 'reason_text'] as $tag => $key) {
                    if ($read($path.'cac:TaxCategory/cbc:'.$tag, '') !== ($group['tax'][$key] ?? '')) {
                        throw new RuntimeException('Fiscal XML and snapshot tax classification or explanation differs.');
                    }
                }
            }
        }
        if ($xpath->query('/*/cac:InvoiceLine')->length !== count($snapshot['lines'])) {
            throw new RuntimeException('Fiscal XML and snapshot line counts differ.');
        }
        foreach (array_values($snapshot['lines']) as $index => $line) {
            $path = '/*/cac:InvoiceLine['.($index + 1).']/';
            if ($categorized && ($read($path.'cbc:ID') !== (string) $line['source_line_id']
                || $read($path.'cac:Item/cac:ClassifiedTaxCategory/cbc:ID') !== $line['tax']['category'])) {
                throw new RuntimeException('Fiscal XML and snapshot line identity or tax category differs.');
            }
            foreach (['cbc:InvoicedQuantity' => ['quantity', 6], 'cac:Price/cbc:PriceAmount' => ['unit_price', 6],
                'cbc:LineExtensionAmount' => ['taxable_amount', 2], 'cac:TaxTotal/cbc:TaxAmount' => ['vat_amount', 2],
                'cac:TaxTotal/cbc:RoundingAmount' => ['line_total', 2],
                'cac:Item/cac:ClassifiedTaxCategory/cbc:Percent' => ['vat_rate', 2]] as $field => [$key, $scale]) {
                $matches($read($path.$field), $line[$key], $scale);
            }
            $matches($read($path.'cac:Price/cbc:BaseQuantity', '1'), '1', 6);
            if ($read($path.'cac:Item/cbc:Name') !== trim((string) $line['name'])
                || $read($path.'cbc:InvoicedQuantity/@unitCode') !== (string) $line['unit_code']) {
                throw new RuntimeException('Fiscal XML and snapshot item descriptions or units differ.');
            }
        }
        // Preserve the package's original net line prices, including six decimals.
        $totals['unit_prices'] = array_map(function (array $line) use ($arithmetic): string {
            $price = $arithmetic->decimal($line['unit_price'], 6);
            [$whole, $fraction] = explode('.', $price);
            return $whole.'.'.str_pad(rtrim($fraction, '0'), 2, '0');
        }, array_values($snapshot['lines']));
        $totals['adjustments'] = $adjustments;
        $totals['gross_discount_total'] = $plan['gross_discount_total'] ?? '0.00';
        $totals['gross_charge_total'] = $plan['gross_charge_total'] ?? '0.00';
        return $totals;
    }
}
