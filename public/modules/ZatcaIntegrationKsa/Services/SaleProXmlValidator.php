<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Corecave\Zatca\Xml\XmlValidator;
use DOMDocument;

/** Local arithmetic checks; not a replacement for ZATCA schema/business validation. */
class SaleProXmlValidator extends XmlValidator
{
    protected function validateLineItems(DOMDocument $doc): array
    {
        $errors = parent::validateLineItems($doc);
        $xpath = $this->createXPath($doc);
        foreach ($xpath->query('/*/cac:InvoiceLine') as $index => $line) {
            $read = static function (string $path, int $scale, ?string $default = null) use ($xpath, $line, &$errors, $index): ?string {
                $nodes = $xpath->query($path, $line);
                if ($nodes->length === 0 && $default !== null) { return $default; }
                $value = $nodes->length === 1 ? trim($nodes->item(0)->textContent) : '';
                if (! preg_match('/^\d{1,12}(?:\.\d{1,'.$scale.'})?$/D', $value)) {
                    $errors[] = 'Line '.($index + 1).': missing, duplicate or invalid '.$path;
                    return null;
                }
                return $value;
            };
            $qty = $read('cbc:InvoicedQuantity', 6);
            $price = $read('cac:Price/cbc:PriceAmount', 6);
            $base = $read('cac:Price/cbc:BaseQuantity', 6, '1');
            $net = $read('cbc:LineExtensionAmount', 2);
            if ($qty === null || $price === null || $base === null || $net === null) { continue; }
            if (bccomp($qty, '0', 6) <= 0 || bccomp($base, '0', 6) <= 0) {
                $errors[] = 'Line '.($index + 1).': quantity and price base quantity must be positive.';
                continue;
            }
            // Exact rational half-up rounding of quantity * price / base to cents.
            $numerator = bcmul(bcmul($qty, '1000000', 0), bcmul($price, '1000000', 0), 0);
            $denominator = bcmul(bcmul($base, '1000000', 0), '10000', 0);
            $cents = bcdiv($numerator, $denominator, 0);
            if (bccomp(bcmul(bcmod($numerator, $denominator, 0), '2', 0), $denominator, 0) >= 0) {
                $cents = bcadd($cents, '1', 0);
            }
            $expected = bcdiv($cents, '100', 2);
            foreach ($xpath->query('cac:AllowanceCharge', $line) as $adjustment) {
                $amounts = $xpath->query('cbc:Amount', $adjustment);
                $indicators = $xpath->query('cbc:ChargeIndicator', $adjustment);
                $amount = $amounts->length === 1 ? trim($amounts->item(0)->textContent) : '';
                $indicator = $indicators->length === 1 ? trim($indicators->item(0)->textContent) : '';
                if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $amount) || ! in_array($indicator, ['true', 'false'], true)) {
                    $errors[] = 'Invalid line allowance/charge.';
                    continue;
                }
                $expected = $indicator === 'true' ? bcadd($expected, $amount, 2) : bcsub($expected, $amount, 2);
            }
            if (bccomp($net, $expected, 2) !== 0) {
                $errors[] = 'Line '.($index + 1).': price/quantity/allowances/charges do not equal the line net amount.';
            }
            $standard = str_starts_with($xpath->evaluate('string(/*/cbc:InvoiceTypeCode/@name)'), '01');
            if ($standard || $xpath->query('cac:TaxTotal', $line)->length > 0) {
                $tax = $read('cac:TaxTotal/cbc:TaxAmount', 2);
                $gross = $read('cac:TaxTotal/cbc:RoundingAmount', 2);
                $rate = $read('cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', 2);
                if ($tax !== null && $gross !== null && $rate !== null) {
                    $expectedTax = bcadd(bcdiv(bcmul($net, $rate, 4), '100', 6), '0.005', 2);
                    if (bccomp($tax, $expectedTax, 2) !== 0 || bccomp($gross, bcadd($net, $tax, 2), 2) !== 0) {
                        $errors[] = 'Line '.($index + 1).': VAT or amount including VAT does not reconcile with the line net amount and rate.';
                    }
                }
            }
        }
        return $errors;
    }

    public function validate(string $xml): bool
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw \Corecave\Zatca\Exceptions\ValidationException::fromErrors(['DOCTYPE is not permitted in fiscal XML.']);
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument;
            if ($xml === '' || ! $doc->loadXML($xml, LIBXML_NONET)) {
                throw \Corecave\Zatca\Exceptions\ValidationException::fromErrors(['XML is not well-formed']);
            }
            $errors = [];
            foreach (['validateRequiredElements', 'validateInvoiceType', 'validateSeller', 'validateLineItems', 'validateTaxCoverage', 'validateTotals'] as $method) {
                $errors = array_merge($errors, $this->{$method}($doc));
            }
            if ($errors !== []) {
                throw \Corecave\Zatca\Exceptions\ValidationException::fromErrors($errors);
            }
            return true;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** Every line/adjustment group must occur in the breakdown, and vice versa. */
    protected function validateTaxCoverage(DOMDocument $doc): array
    {
        $xpath = $this->createXPath($doc);
        $errors = $used = $declared = [];
        $read = static function (\DOMNode $context, string $path) use ($xpath, &$errors): ?string {
            $nodes = $xpath->query($path, $context);
            if ($nodes->length !== 1) {
                $errors[] = 'Missing or duplicate tax field: '.$path;
                return null;
            }
            return trim($nodes->item(0)->textContent);
        };
        foreach (['/*/cac:InvoiceLine' => 'cac:Item/cac:ClassifiedTaxCategory',
            '/*/cac:AllowanceCharge' => 'cac:TaxCategory',
            '/*/cac:TaxTotal/cac:TaxSubtotal' => 'cac:TaxCategory'] as $path => $categoryPath) {
            foreach ($xpath->query($path) as $element) {
                $breakdown = $element->localName === 'TaxSubtotal';
                $categories = $xpath->query($categoryPath, $element);
                if ($categories->length !== 1) {
                    $errors[] = 'Every invoice line, document adjustment and VAT breakdown must have one tax category.';
                    continue;
                }
                $categoryNode = $categories->item(0);
                $category = $read($categoryNode, 'cbc:ID');
                $rate = $read($categoryNode, 'cbc:Percent');
                $scheme = $read($categoryNode, 'cac:TaxScheme/cbc:ID');
                if (!in_array($category, ['S', 'Z', 'E', 'O'], true) || $scheme !== 'VAT'
                    || $rate === null || !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $rate)
                    || bccomp($rate, '100', 2) > 0
                    || ($category === 'S' ? bccomp($rate, '0', 2) <= 0 : bccomp($rate, '0', 2) !== 0)) {
                    $errors[] = 'Invalid tax category, VAT scheme or category rate.';
                    continue;
                }
                $key = $category.'|'.bcadd($rate, '0', 2);
                if ($breakdown) {
                    $declared[$key] = true;
                    $reasons = [];
                    foreach (['reason_code' => 'cbc:TaxExemptionReasonCode', 'reason_text' => 'cbc:TaxExemptionReason'] as $field => $reasonPath) {
                        $nodes = $xpath->query($reasonPath, $categoryNode);
                        if ($nodes->length > 1 || ($category === 'S' && $nodes->length > 0)) {
                            $errors[] = 'Duplicate or inappropriate VAT exemption reason.';
                        }
                        $reasons[$field] = $nodes->length === 1 ? $nodes->item(0)->textContent : null;
                    }
                    try { (new ZatcaTaxCategory)->normalize(['category' => $category] + $reasons, $rate); }
                    catch (\InvalidArgumentException $error) { $errors[] = $error->getMessage(); }
                } else {
                    $used[$key] = true;
                    if ($element->localName === 'AllowanceCharge'
                        && !in_array($read($element, 'cbc:ChargeIndicator'), ['true', 'false'], true)) {
                        $errors[] = 'Document allowance/charge indicator must be explicit.';
                    }
                }
            }
        }
        foreach (array_diff_key($used, $declared) as $key => $_) { $errors[] = 'Missing VAT breakdown for used tax group '.$key.'.'; }
        foreach (array_diff_key($declared, $used) as $key => $_) { $errors[] = 'VAT breakdown has no matching line or document adjustment: '.$key.'.'; }
        return $errors;
    }

    protected function validateTotals(DOMDocument $doc): array
    {
        $xpath = $this->createXPath($doc);
        $errors = [];
        $money = static function (string $path, bool $required = true, bool $signed = false) use ($xpath, &$errors): string {
            $nodes = $xpath->query($path);
            if ($nodes->length !== 1) {
                if ($required || $nodes->length > 1) {
                    $errors[] = 'Missing or duplicate monetary field: '.$path;
                }
                return '0.00';
            }
            $value = trim($nodes->item(0)->textContent);
            $pattern = $signed ? '/^-?\d+(?:\.\d{1,2})?$/D' : '/^\d+(?:\.\d{1,2})?$/D';
            if (! preg_match($pattern, $value)) {
                $errors[] = 'Invalid decimal monetary value: '.$path;
                return '0.00';
            }
            return bcadd($value, '0', 2);
        };
        $sum = static function (string $path) use ($xpath, &$errors): string {
            $total = '0.00';
            foreach ($xpath->query($path) as $node) {
                $value = trim($node->textContent);
                if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $value)) {
                    $errors[] = 'Invalid monetary amount in '.$path;
                    continue;
                }
                $total = bcadd($total, $value, 2);
            }
            return $total;
        };
        $equal = static function (string $actual, string $expected, string $rule) use (&$errors): void {
            if (bccomp($actual, $expected, 2) !== 0) {
                $errors[] = $rule.': expected '.$expected.', found '.$actual;
            }
        };
        $base = '/*/cac:LegalMonetaryTotal/cbc:';
        $line = $money($base.'LineExtensionAmount');
        $allowance = $money($base.'AllowanceTotalAmount', false);
        $charge = $money($base.'ChargeTotalAmount', false);
        $exclusive = $money($base.'TaxExclusiveAmount');
        $inclusive = $money($base.'TaxInclusiveAmount');
        $payable = $money($base.'PayableAmount');
        $prepaid = $money($base.'PrepaidAmount', false);
        $rounding = $money($base.'PayableRoundingAmount', false, true);
        $vat = $money('/*/cac:TaxTotal[cac:TaxSubtotal]/cbc:TaxAmount');
        $equal($line, $sum('/*/cac:InvoiceLine/cbc:LineExtensionAmount'), 'BR-CO-10 line total');
        $equal($allowance, $sum("/*/cac:AllowanceCharge[cbc:ChargeIndicator='false']/cbc:Amount"), 'BR-CO-11 allowance total');
        $equal($charge, $sum("/*/cac:AllowanceCharge[cbc:ChargeIndicator='true']/cbc:Amount"), 'BR-CO-12 charge total');
        $equal($exclusive, bcadd(bcsub($line, $allowance, 2), $charge, 2), 'BR-CO-13 tax-exclusive total');
        $equal($vat, $sum('/*/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount'), 'BR-CO-14 VAT total');
        $equal($inclusive, bcadd($exclusive, $vat, 2), 'BR-CO-15 tax-inclusive total');
        $equal($payable, bcadd(bcsub($inclusive, $prepaid, 2), $rounding, 2), 'BR-CO-16 payable total');
        $currency = $xpath->evaluate('string(/*/cbc:DocumentCurrencyCode)');
        if ($currency === 'SAR') {
            $equal($money('/*/cac:TaxTotal[not(cac:TaxSubtotal)]/cbc:TaxAmount'), $vat, 'SAR tax currency total');
        }

        // Check breakdowns against matching lines/adjustments,
        // not just their declared total. All arithmetic remains decimal-only.
        $seen = [];
        foreach (['Z', 'E', 'O'] as $category) {
            $filter = "[cbc:ID='{$category}']";
            $subtotals = '/*/cac:TaxTotal/cac:TaxSubtotal[cac:TaxCategory'.$filter.']';
            if ($xpath->query($subtotals)->length === 0) { continue; }
            $lineBase = $sum('/*/cac:InvoiceLine[cac:Item/cac:ClassifiedTaxCategory'.$filter.']/cbc:LineExtensionAmount');
            $groupAllowance = $sum("/*/cac:AllowanceCharge[cbc:ChargeIndicator='false'][cac:TaxCategory{$filter}]/cbc:Amount");
            $groupCharge = $sum("/*/cac:AllowanceCharge[cbc:ChargeIndicator='true'][cac:TaxCategory{$filter}]/cbc:Amount");
            $expectedBase = bcadd(bcsub($lineBase, $groupAllowance, 2), $groupCharge, 2);
            $equal($sum($subtotals.'/cbc:TaxableAmount'), $expectedBase, 'Non-standard VAT taxable breakdown '.$category);
            foreach ($xpath->query($subtotals) as $index => $_) {
                // Index within this category, not the complete TaxSubtotal list.
                $path = '('.$subtotals.')['.($index + 1).']/cbc:';
                $money($path.'TaxableAmount');
                $equal($money($path.'TaxAmount'), '0.00', 'Non-standard category VAT must be zero');
            }
        }
        foreach ($xpath->query('/*/cac:TaxTotal/cac:TaxSubtotal') as $subtotal) {
            $category = trim($xpath->evaluate('string(cac:TaxCategory/cbc:ID)', $subtotal));
            if ($category !== 'S') {
                continue;
            }
            $rate = trim($xpath->evaluate('string(cac:TaxCategory/cbc:Percent)', $subtotal));
            if (! preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $rate) || bccomp($rate, '0', 2) <= 0 || bccomp($rate, '100', 2) > 0) {
                $errors[] = 'Invalid standard VAT breakdown rate.';
                continue;
            }
            $rate = bcadd($rate, '0', 2);
            if (isset($seen[$rate])) {
                $errors[] = 'Duplicate standard VAT breakdown rate.';
            }
            $seen[$rate] = true;
            $categoryFilter = "[cbc:ID='S' and number(cbc:Percent)={$rate}]";
            $lineBase = $sum('/*/cac:InvoiceLine[cac:Item/cac:ClassifiedTaxCategory'.$categoryFilter.']/cbc:LineExtensionAmount');
            $groupAllowance = $sum("/*/cac:AllowanceCharge[cbc:ChargeIndicator='false'][cac:TaxCategory{$categoryFilter}]/cbc:Amount");
            $groupCharge = $sum("/*/cac:AllowanceCharge[cbc:ChargeIndicator='true'][cac:TaxCategory{$categoryFilter}]/cbc:Amount");
            $expectedBase = bcadd(bcsub($lineBase, $groupAllowance, 2), $groupCharge, 2);
            $path = '/*/cac:TaxTotal/cac:TaxSubtotal[cac:TaxCategory'.$categoryFilter.']/cbc:';
            $equal($money($path.'TaxableAmount'), $expectedBase, 'BR-S-08 taxable breakdown');
            $expectedTax = bcadd(bcdiv(bcmul($expectedBase, $rate, 4), '100', 6), '0.005', 2);
            $equal($money($path.'TaxAmount'), $expectedTax, 'BR-CO-17 category VAT');
        }

        return $errors;
    }
}
