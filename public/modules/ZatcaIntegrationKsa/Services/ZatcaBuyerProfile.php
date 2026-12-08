<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use RuntimeException;

/** One domestic buyer classification shared by checkout and fiscal snapshots. */
class ZatcaBuyerProfile
{
    public function subtype(array $customer): string
    {
        $vat = (string) ($customer['tax_no'] ?? '');
        if (trim($vat) === '') { return 'simplified'; }
        // An entered VAT ID must never silently fall back to a walk-in invoice.
        if (! preg_match('/^3[0-9]{14}$/D', $vat)) {
            throw new RuntimeException('The customer VAT number is not a supported Saudi VAT number. Correct the customer profile before invoicing; it cannot silently become a B2C sale.');
        }
        $complete = trim((string) (($customer['company_name'] ?? '') ?: ($customer['name'] ?? ''))) !== ''
            && in_array($customer['zatca_registration_scheme'] ?? null, ['CRN', '700', 'NAT', 'IQA', 'TIN', 'PAS', 'GCC', 'OTH'], true)
            && preg_match('/^[A-Za-z0-9]{1,20}$/D', (string) ($customer['zatca_registration_number'] ?? ''))
            && trim((string) ($customer['address'] ?? '')) !== ''
            && preg_match('/^[0-9]{4}$/D', (string) ($customer['zatca_building_number'] ?? ''))
            && trim((string) ($customer['zatca_district'] ?? '')) !== ''
            && trim((string) ($customer['city'] ?? '')) !== ''
            && preg_match('/^[0-9]{5}$/D', (string) ($customer['postal_code'] ?? ''));
        if (! $complete) {
            throw new RuntimeException('The customer has a Saudi VAT number and must receive a standard B2B invoice. Complete the customer name, ZATCA buyer ID and National Address fields before invoicing.');
        }
        $country = strtoupper(trim((string) ($customer['country'] ?? '')));
        if (! in_array($country, ['', 'SA', 'SAUDI ARABIA'], true)) {
            throw new RuntimeException('This checkout currently supports domestic Saudi B2B buyers. Review the customer country before invoicing.');
        }
        return 'standard';
    }

    public function assertSupported(string $subtype, string $invoiceTypes): void
    {
        $allowed = match ($subtype) {
            'standard' => ['1000', '1100'],
            'simplified' => ['0100', '1100'],
            default => [],
        };
        if (! in_array($invoiceTypes, $allowed, true)) {
            $label = $subtype === 'standard' ? 'standard B2B' : 'simplified B2C';
            throw new RuntimeException("The selected warehouse EGS certificate does not support {$label} invoices. Complete the appropriate EGS onboarding before this sale. Do not remove a real buyer VAT number to bypass this check.");
        }
    }
}
