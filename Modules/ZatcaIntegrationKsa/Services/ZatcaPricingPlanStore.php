<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Sale;
use RuntimeException;

/** Immutable pricing storage shared by the gated checkout and fiscal consumers. */
class ZatcaPricingPlanStore
{
    public function save(Sale $sale, array $plan): void
    {
        $plan = $this->restore($plan);
        // All queries use the exact source model connection, not a landlord,
        // shared cache, or whichever tenant happens to be the default later.
        $connection = $sale->getConnection();
        if ($connection->transactionLevel() < 1) {
            throw new RuntimeException('Pricing plans must be saved inside the sale transaction.');
        }
        $this->assertMatchesSale($sale, $plan, true);
        $existing = $connection->table('zatca_sale_pricing_plans')->where('sale_id', $sale->getKey())->lockForUpdate()->first();
        if ($existing) {
            $original = $this->restore(json_decode($existing->payload, true, 512, JSON_THROW_ON_ERROR));
            if ((int) $existing->version !== $plan['version'] || $original !== $plan) {
                throw new RuntimeException('A stored pricing plan is immutable; it cannot be replaced.');
            }
            return;
        }
        if (in_array($plan['version'], [3, 4], true)) {
            if (!config('zatcaintegrationksa.adjusted_sales_enabled', false)
                || !config('zatcaintegrationksa.categorized_sales_enabled', false)) {
                throw new RuntimeException('Categorized sale pricing cannot be created while its checkout gates are closed.');
            }
            if ($plan['version'] === 4 && (!config('zatcaintegrationksa.adjusted_charges_enabled', false)
                || !config('zatcaintegrationksa.categorized_charges_enabled', false))) {
                throw new RuntimeException('Categorized charge pricing cannot be created while its charge gates are closed.');
            }
            (new ZatcaCategorizedDocumentRules)->assertSupported($plan);
            // New classifications must come from this sale's locked product/tax
            // records. Historical reads/replays never consult today's mapping.
            $rows = $connection->table('product_sales')->where('sale_id', $sale->getKey())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($plan['original_lines'] as $line) {
                $product = $connection->table('products')->where('id', $rows[$line['source_line_id']]->product_id)->lockForUpdate()->first();
                if (!$product || !$product->tax_id) { throw new RuntimeException('Categorized pricing requires an explicitly mapped product tax.'); }
                $tax = (new ZatcaTaxCategorySettings)->resolve((int) $product->tax_id, $connection);
                if ($tax !== $line['tax']) { throw new RuntimeException('Sale classification differs from its locked product tax mapping. Refresh the fiscal preview.'); }
            }
            if ($plan['version'] === 4) {
                if (!$connection->getSchemaBuilder()->hasTable('zatca_charge_tax_settings')) {
                    throw new RuntimeException('Install the fiscal charge-tax settings migration before categorized charges.');
                }
                foreach ($plan['charge_inputs'] as $source => $charge) {
                    $setting = $connection->table('zatca_charge_tax_settings')->where('source', $source)->lockForUpdate()->first();
                    $tax = $setting?->tax_id ? $connection->table('taxes')->where('id', $setting->tax_id)->lockForUpdate()->first() : null;
                    if (!$tax || !$tax->is_active || $charge['vat_category'] !== 'S'
                        || (new ZatcaInvoiceArithmetic)->decimal($tax->rate) !== $charge['vat_rate']) {
                        throw new RuntimeException('Sale charge VAT differs from its locked mapping. Refresh the fiscal preview.');
                    }
                }
            }
        }
        $connection->table('zatca_sale_pricing_plans')->insert([
            'sale_id' => $sale->getKey(), 'version' => $plan['version'],
            'payload' => json_encode($plan, JSON_THROW_ON_ERROR), 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Validate frozen fiscal inputs against persisted sale rows, not request data. */
    public function assertMatchesSale(Sale $sale, array $plan, bool $forCreation = false): void
    {
        $plan = $this->restore($plan);
        $connection = $sale->getConnection();
        $storedSale = $connection->table('sales')->where('id', $sale->getKey())->lockForUpdate()->first();
        if (! $storedSale) { throw new RuntimeException('Original sale is unavailable.'); }
        $currency = $connection->table('currencies')->where('id', $storedSale->currency_id ?? 0)->value('code');
        if (strtoupper((string) $currency) !== 'SAR' || ! in_array((int) ($storedSale->sale_status ?? 0), $forCreation ? [1, 5] : [1, 4, 5], true)) {
            throw new RuntimeException('A finalized SAR sale with an explicit currency is required for this pricing plan.');
        }
        $arithmetic = new ZatcaInvoiceArithmetic;
        foreach (['grand_total' => $plan['totals']['tax_inclusive_amount'], 'total_tax' => $plan['totals']['vat_total'],
            'total_price' => $plan['original_gross'], 'order_discount' => $plan['inputs']['order_discount'],
            'coupon_discount' => $plan['inputs']['coupon_discount']] as $field => $expected) {
            if ($arithmetic->decimal($storedSale->{$field} ?? null) !== $expected) {
                throw new RuntimeException('Sale '.$field.' does not match its pricing plan.');
            }
        }
        foreach (['shipping_cost', 'service_charge'] as $field) {
            if ($arithmetic->decimal($storedSale->{$field} ?? 0) !== ($plan['charge_inputs'][$field]['gross_amount'] ?? '0.00')) {
                throw new RuntimeException('Sale '.$field.' does not match its frozen charge pricing.');
            }
        }
        $arithmetic->assertNoAdjustments([
            'order_tax' => $storedSale->order_tax ?? 0, 'order_tax_rate' => $storedSale->order_tax_rate ?? 0,
        ]);
        $rows = $connection->table('product_sales')->where('sale_id', $sale->getKey())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($rows->count() !== count($plan['original_lines'])) {
            throw new RuntimeException('Pricing plan must identify every original sale line exactly once.');
        }
        foreach ($plan['original_lines'] as $line) {
            $row = $rows->get($line['source_line_id']);
            if (! $row || $arithmetic->decimal($row->qty, 6) !== $line['quantity']
                || $arithmetic->decimal($row->tax) !== $line['vat_amount']
                || $arithmetic->decimal($row->tax_rate) !== $line['vat_rate']
                || $arithmetic->decimal($row->total) !== $line['line_total']) {
                throw new RuntimeException('Pricing plan does not match the persisted original sale lines.');
            }
        }
    }

    public function load(Sale $sale): ?array
    {
        $row = $sale->getConnection()->table('zatca_sale_pricing_plans')->where('sale_id', $sale->getKey())->first();
        if (! $row) { return null; }
        $plan = $this->restore(json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR));
        if ((int) $row->version !== $plan['version']) { throw new RuntimeException('Stored pricing version does not match its payload.'); }
        return $plan;
    }

    private function restore(array $plan): array
    {
        return match ($plan['version'] ?? null) {
            3 => (new ZatcaCategorizedPricingPlan)->restore($plan),
            4 => (new ZatcaCategorizedChargePricingPlan)->restore($plan),
            default => (new ZatcaGrossDiscountPlan)->restore($plan),
        };
    }
}
