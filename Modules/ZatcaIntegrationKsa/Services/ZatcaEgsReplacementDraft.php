<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Illuminate\Support\Str;
use RuntimeException;

/** Only identity is copied: operational keys and invoice chains stay on the old EGS. */
class ZatcaEgsReplacementDraft
{
    public function forBothInvoiceTypes(array $source): array
    {
        if (! in_array($source['invoice_types'] ?? null, ['0100', '1000'], true)) {
            throw new RuntimeException('Only a B2C-only or B2B-only EGS needs this expansion.');
        }
        if (empty($source['id']) || empty($source['warehouse_id'])
            || ! in_array($source['environment'] ?? null, ['sandbox', 'simulation', 'production'], true)) {
            throw new RuntimeException('A stored EGS identity and environment are required.');
        }
        $data = array_intersect_key($source, array_flip([
            'warehouse_id', 'environment', 'solution_version', 'organization_name', 'organization_unit_name',
            'common_name', 'vat_number', 'seller_name', 'seller_name_ar', 'crn', 'business_category',
            'street', 'building_number', 'additional_number', 'district', 'city', 'postal_code', 'country_code',
        ]));
        $uuid = (string) Str::uuid();
        return array_merge($data, [
            'invoice_types' => '1100', 'replaces_egs_unit_id' => (int) $source['id'],
            'egs_uuid' => $uuid, 'egs_serial_number' => sprintf('1-%s|2-%s|3-%s',
                preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($source['organization_name'] ?? '')) ?: 'SalePro',
                $source['solution_version'] ?? '1.0', $uuid),
            'status' => 'configured', 'is_active' => false, 'activation_at' => null, 'retired_at' => null,
            'current_icv' => 0, 'previous_invoice_hash' => null,
        ]);
    }
}
