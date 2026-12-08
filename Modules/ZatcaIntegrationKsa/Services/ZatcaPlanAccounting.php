<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Sale;
use App\Models\Returns;
use RuntimeException;

class ZatcaPlanAccounting
{
    public function saleReturn(Returns $return): array
    {
        $stored = (new ZatcaReturnPlanStore)->load($return);
        if ($stored === null) { throw new RuntimeException('The fiscal return pricing plan is missing. Accounting must not guess the VAT.'); }
        $totals = $stored['plan']['totals'];
        $components = ['gross' => bcadd($totals['grand_total'], '0', 4),
            'tax' => bcadd($totals['vat_total'], '0', 4), 'revenue' => bcadd($totals['taxable_total'], '0', 4)];
        if (in_array($stored['plan']['version'], [2, 3, 4, 6], true)) {
            $components['line_tax'] = array_reduce($stored['plan']['lines'], fn ($sum, $line) => bcadd($sum, $line['vat_amount'], 4), '0.0000');
            $components['document_charge_tax'] = in_array($stored['plan']['version'], [2, 4, 6], true)
                ? bcadd($stored['plan']['charge_refund_plan']['totals']['vat_amount'], '0', 4) : '0.0000';
        }
        return $components;
    }

    public function sale(Sale $sale): array
    {
        $store = new ZatcaPricingPlanStore;
        $plan = $store->load($sale);
        if ($plan === null) {
            throw new RuntimeException('The fiscal pricing plan is missing. Accounting must not guess the VAT.');
        }
        $store->assertMatchesSale($sale, $plan);
        $originalTax = array_reduce($plan['original_lines'],
            fn ($sum, $line) => bcadd($sum, $line['vat_amount'], 4), '0.0000');
        $tax = bcadd($plan['totals']['vat_total'], '0', 4);
        return ['gross' => bcadd($plan['totals']['tax_inclusive_amount'], '0', 4),
            'tax' => $tax, 'revenue' => bcadd($plan['totals']['tax_exclusive_amount'], '0', 4),
            'line_tax' => $originalTax, 'order_tax' => '0.0000',
            'document_allowance_tax_reduction' => array_reduce($plan['document_adjustments'],
                fn ($sum, $adjustment) => bcadd($sum, $adjustment['vat_reduction'] ?? '0', 4), '0.0000'),
            'document_charge_tax' => array_reduce($plan['document_adjustments'],
                fn ($sum, $adjustment) => bcadd($sum, $adjustment['vat_amount'] ?? '0', 4), '0.0000')];
    }
}
