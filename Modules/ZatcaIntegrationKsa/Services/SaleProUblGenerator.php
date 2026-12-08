<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Corecave\Zatca\Xml\UblGenerator;
use DOMElement;
use Corecave\Zatca\Contracts\InvoiceInterface;

class SaleProUblGenerator extends UblGenerator
{
    protected function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 6, '.', ''), '0'), '.');
    }

    protected function addInvoiceLine(DOMElement $parent, \Corecave\Zatca\Contracts\LineItemInterface $item, string $currency): void
    {
        parent::addInvoiceLine($parent, $item, $currency);
        // The package formats unit prices as two-decimal totals. A discounted
        // net price such as 33.333333 must retain precision before hashing.
        $line = $parent->lastChild;
        if ($line?->nodeName !== 'cac:InvoiceLine') {
            throw new \RuntimeException('Unexpected invoice-line XML structure.');
        }
        foreach ($line->childNodes as $child) {
            if ($child->nodeName !== 'cac:Price') { continue; }
            foreach ($child->childNodes as $price) {
                if ($price->nodeName === 'cbc:PriceAmount') {
                    $fraction = explode('.', number_format($item->getUnitPrice(), 6, '.', ''))[1];
                    $precision = max(2, strlen(rtrim($fraction, '0')));
                    $price->nodeValue = number_format($item->getUnitPrice(), $precision, '.', '');
                    return;
                }
            }
        }
        throw new \RuntimeException('Missing invoice-line price XML.');
    }

    protected function addAllowanceCharge(DOMElement $parent, InvoiceInterface $invoice): void
    {
        if (! $invoice instanceof ZatcaAdjustedInvoice && ! $invoice instanceof ZatcaCategorizedInvoice) {
            parent::addAllowanceCharge($parent, $invoice);
        }
        // Adjusted invoices emit all document adjustments immediately before
        // TaxTotal, including charge-only invoices skipped by the parent hook.
    }

    protected function addTaxTotal(DOMElement $parent, InvoiceInterface $invoice): void
    {
        if ($invoice instanceof ZatcaAdjustedInvoice || $invoice instanceof ZatcaCategorizedInvoice) {
            foreach ($invoice->adjustments() as $adjustment) {
                $element = $this->createElement('cac:AllowanceCharge');
                $this->addElement($element, 'cbc:ChargeIndicator', $adjustment['kind'] === 'charge' ? 'true' : 'false');
                $this->addElement($element, 'cbc:AllowanceChargeReason', $adjustment['reason']);
                $amount = $this->createElement('cbc:Amount', bcadd((string) $adjustment['amount'], '0', 2));
                $amount->setAttribute('currencyID', $invoice->getCurrency());
                $element->appendChild($amount);
                $category = $this->createElement('cac:TaxCategory');
                $this->addElement($category, 'cbc:ID', $invoice instanceof ZatcaCategorizedInvoice ? $adjustment['tax']['category'] : 'S');
                $this->addElement($category, 'cbc:Percent', bcadd((string) $adjustment['vat_rate'], '0', 2));
                $scheme = $this->createElement('cac:TaxScheme');
                $this->addElement($scheme, 'cbc:ID', 'VAT');
                $category->appendChild($scheme);
                $element->appendChild($category);
                $parent->appendChild($element);
            }
        }
        parent::addTaxTotal($parent, $invoice);
    }

    protected function addLegalMonetaryTotal(DOMElement $parent, InvoiceInterface $invoice): void
    {
        if (! $invoice instanceof ZatcaAdjustedInvoice && ! $invoice instanceof ZatcaCategorizedInvoice) {
            parent::addLegalMonetaryTotal($parent, $invoice);
            return;
        }
        $totals = $invoice->amounts();
        $element = $this->createElement('cac:LegalMonetaryTotal');
        foreach (['LineExtensionAmount' => 'line_extension_amount', 'TaxExclusiveAmount' => 'tax_exclusive_amount',
            'TaxInclusiveAmount' => 'tax_inclusive_amount', 'AllowanceTotalAmount' => 'allowance_total',
            'ChargeTotalAmount' => 'charge_total', 'PayableAmount' => 'tax_inclusive_amount'] as $tag => $key) {
            $amount = $this->createElement('cbc:'.$tag, $totals[$key]);
            $amount->setAttribute('currencyID', $invoice->getCurrency());
            $element->appendChild($amount);
        }
        $parent->appendChild($element);
    }

    protected function addTaxSubtotal(DOMElement $taxTotal, array $breakdown, string $currency): void
    {
        if (!array_key_exists('frozen_tax', $breakdown)) {
            parent::addTaxSubtotal($taxTotal, $breakdown, $currency);
            return;
        }
        $tax = (new ZatcaCategorizedPricingPlan)->tax($breakdown['frozen_tax']);
        $subtotal = $this->createElement('cac:TaxSubtotal');
        foreach (['TaxableAmount' => 'taxable_amount', 'TaxAmount' => 'tax_amount'] as $tag => $key) {
            $amount = $this->createElement('cbc:'.$tag, $this->formatAmount($breakdown[$key]));
            $amount->setAttribute('currencyID', $currency);
            $subtotal->appendChild($amount);
        }
        $category = $this->createElement('cac:TaxCategory');
        $this->addElement($category, 'cbc:ID', $tax['category']);
        $this->addElement($category, 'cbc:Percent', $tax['rate']);
        if ($tax['category'] !== 'S') {
            $this->addElement($category, 'cbc:TaxExemptionReasonCode', $tax['reason_code']);
            $this->addElement($category, 'cbc:TaxExemptionReason', $tax['reason_text']);
        }
        $scheme = $this->createElement('cac:TaxScheme');
        $this->addElement($scheme, 'cbc:ID', 'VAT');
        $category->appendChild($scheme);
        $subtotal->appendChild($category);
        $taxTotal->appendChild($subtotal);
    }

    public function generateForClearance(\Corecave\Zatca\Contracts\InvoiceInterface $invoice): string
    {
        if ($invoice->getSubType() !== \Corecave\Zatca\Enums\InvoiceSubType::STANDARD) {
            throw new \InvalidArgumentException('Only standard documents use clearance XML.');
        }
        $xml = $this->generate($invoice);
        $dom = new \DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        // Clearance supplies ZATCA's QR. An empty QR placeholder is not a QR
        // and is rejected by Simulation's field-length validation.
        foreach ($xpath->query("/*/cac:AdditionalDocumentReference[cbc:ID='QR']") as $reference) {
            $reference->parentNode->removeChild($reference);
        }

        return $dom->saveXML();
    }

    protected function addCustomerParty(DOMElement $parent, ?array $buyer, bool $isSimplified = false): void
    {
        parent::addCustomerParty($parent, $buyer, $isSimplified);

        if (! $isSimplified || ! empty($buyer)) {
            return;
        }

        // The pinned package invents NAT 1000000000 for anonymous B2C buyers.
        // Omit that optional ID before hashing/signing; never invent an identity.
        // Upstream creates prefixed nodes without namespace URIs until serialization.
        $customer = $parent->lastChild;
        if ($customer?->nodeName !== 'cac:AccountingCustomerParty') {
            throw new \RuntimeException('Unexpected buyer XML structure.');
        }
        foreach ($customer->childNodes as $party) {
            if ($party->nodeName !== 'cac:Party') {
                continue;
            }
            foreach (iterator_to_array($party->childNodes) as $child) {
                if ($child->nodeName === 'cac:PartyIdentification') {
                    $party->removeChild($child);
                }
            }
        }
    }
}
