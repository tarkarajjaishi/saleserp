<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Exceptions\SaleValidationException;
use App\Models\{AccountingConfig, Currency, Sale};
use App\Services\{AccountingService, TaxAccountingComponentService};
use Illuminate\Support\Facades\DB;

/** Gated checkout adapter: accepts server-reconciled lines, never a client plan. */
class ZatcaAdjustedSaleWorkflow
{
    public function prepare(array $data, bool $preview = false): array
    {
        if (!config('zatcaintegrationksa.adjusted_sales_enabled', false)) {
            $this->invalid('Adjusted Phase 2 checkout is awaiting release verification. This sale has not been saved.');
        }
        if (DB::connection()->transactionLevel() < 1) {
            $this->invalid('Fiscal checkout preparation requires the active sale transaction.');
        }
        if (!DB::getSchemaBuilder()->hasTable('zatca_sale_pricing_plans')) {
            $this->invalid('Install the fiscal pricing-plan migration before adjusted checkout.');
        }
        if (strtoupper((string) Currency::find($data['currency_id'] ?? 0)?->code) !== 'SAR') {
            $this->invalid('Adjusted fiscal checkout requires an explicit SAR currency.');
        }
        $configuration = AccountingConfig::find(1);
        if (!$configuration?->enabled || $configuration->status !== 'active'
            || $configuration->sales_tax_policy_version !== TaxAccountingComponentService::POLICY_V2
            || !$configuration->sales_tax_policy_effective_at?->lte(now())) {
            $this->invalid('Activate tax-split accounting before adjusted fiscal checkout.');
        }
        foreach (app(AccountingService::class)->validateSemanticRoleMappings([
            AccountingService::ROLE_OUTPUT_TAX_PAYABLE, AccountingService::ROLE_SALES_REVENUE,
            AccountingService::ROLE_ACCOUNTS_RECEIVABLE,
        ], false) as $check) {
            if (($check['status'] ?? null) !== 'pass') { $this->invalid('Complete sale accounting mappings before adjusted checkout.'); }
        }
        try {
            $arithmetic = new ZatcaInvoiceArithmetic;
            // Extra order VAT is not a substitute for explicitly mapped charge VAT.
            $arithmetic->assertNoAdjustments(array_intersect_key($data, array_flip([
                'order_tax', 'order_tax_rate',
            ])), (array) ($data['document_adjustments'] ?? []));
            $lines = $data['reconciled_lines'] ?? [];
            if ($lines === [] || !is_array($data['qty'] ?? null) || array_keys($lines) !== array_keys($data['qty'])) {
                $this->invalid('Server-reconciled sale lines and quantities must match.');
            }
            $originals = [];
            // The category rollout freezes S-only invoices too, so future
            // fractional credits use the same versioned entitlement contract.
            $categorized = (bool) config('zatcaintegrationksa.categorized_sales_enabled', false);
            foreach ($lines as $index => $line) {
                $gross = $arithmetic->decimal($line['total'] ?? null);
                $vat = $arithmetic->decimal($line['tax'] ?? null);
                $categorized = $categorized || $arithmetic->decimal($line['tax_rate'] ?? null) === '0.00';
                $originals[] = ['source_line_id' => (string) (count($originals) + 1),
                    'quantity' => $data['qty'][$index], 'taxable_amount' => bcsub($gross, $vat, 2),
                    'vat_amount' => $vat, 'vat_rate' => $line['tax_rate'] ?? null, 'line_total' => $gross];
            }
            $discount = $arithmetic->decimal($data['order_discount'] ?? 0);
            if (isset($data['order_discount_value'])) {
                $type = $data['order_discount_type'] ?? 'Flat';
                if (!in_array($type, ['Flat', 'Percentage'], true)) { $this->invalid('Unknown order discount type.'); }
                $value = $arithmetic->decimal($data['order_discount_value'], 6);
                if ($type === 'Percentage' && bccomp($value, '100', 6) > 0) { $this->invalid('Percentage discount cannot exceed 100.'); }
                $expected = $type === 'Flat' ? $arithmetic->decimal($data['order_discount_value'])
                    : bcadd(bcdiv(bcmul($arithmetic->decimal($data['total_price']), $value, 8), '100', 8), '0.005', 2);
                if ($discount !== $expected) { $this->invalid('Order discount does not match its entered value and type. Refresh checkout.'); }
            }
            // Temporary positional identities are replaced with persisted line IDs below.
            $charges = app(ZatcaChargeTaxSettings::class)->resolve($data);
            if ($categorized) {
                if (!config('zatcaintegrationksa.categorized_sales_enabled', false)) {
                    $this->invalid('Zero-rated, exempt and outside-scope checkout is awaiting full release verification. Save a draft instead.');
                }
                if ($charges !== [] && !config('zatcaintegrationksa.categorized_charges_enabled', false)) {
                    $this->invalid('Category-aware shipping/service charge checkout is awaiting release verification. No sale has been saved.');
                }
                foreach ($originals as $index => &$original) {
                    $id = $lines[$index]['product_id'] ?? null;
                    if (!preg_match('/^[1-9][0-9]*$/D', (string) $id)) { $this->invalid('Every categorized sale line needs a product identity.'); }
                    $product = DB::table('products')->where('id', $id)->lockForUpdate()->first();
                    if (!$product || !$product->tax_id) { $this->invalid('Every categorized product needs an explicit tax record.'); }
                    $tax = app(ZatcaTaxCategorySettings::class)->resolve((int) $product->tax_id);
                    if ($tax['rate'] !== $arithmetic->decimal($lines[$index]['tax_rate'] ?? null)) {
                        $this->invalid('The product tax changed after checkout was calculated. Refresh the sale.');
                    }
                    $original['tax'] = $tax;
                }
                unset($original);
            }
            if (isset($charges['service_charge']) && !DB::getSchemaBuilder()->hasColumn('sales', 'service_charge')) {
                $this->invalid('Install the service-charge amount migration before fiscal service-charge checkout.');
            }
            $available = bcsub($arithmetic->decimal($data['total_price']), $discount, 2);
            foreach ($charges as $charge) { $available = bcadd($available, $charge['gross_amount'], 2); }
            $coupon = app(ZatcaSaleCoupon::class)->prepare($data, $available);
            $discounts = ['order_discount' => $discount, 'coupon_discount' => $coupon['discount'] ?? '0.00'];
            $plan = $categorized
                ? ($charges === [] ? (new ZatcaCategorizedPricingPlan)->calculate($originals, $discounts)
                    : (new ZatcaCategorizedChargePricingPlan)->calculate($originals, $discounts, $charges))
                : (new ZatcaGrossDiscountPlan)->calculate($originals, $discounts, $charges);
            if ($categorized) { (new ZatcaCategorizedDocumentRules)->assertSupported($plan); }
            // Core reconciliation already includes shipping but omits service charge.
            // Add the explicit gross service charge once; preview shows the final payable.
            $reconciledPayable = bcadd($arithmetic->decimal($data['grand_total'] ?? null), $arithmetic->decimal($data['service_charge'] ?? 0), 2);
            if ($reconciledPayable !== $plan['totals']['tax_inclusive_amount']
                || $arithmetic->decimal($data['total_price'] ?? null) !== $plan['original_gross']) {
                $this->invalid('Checkout payable does not reconcile with its gross fiscal discount.');
            }
            $paid = '0.00';
            foreach ((array) ($data['paid_amount'] ?? 0) as $amount) {
                $paid = bcadd($paid, $arithmetic->decimal($amount), 2);
            }
            if (bccomp($paid, $plan['totals']['tax_inclusive_amount'], 2) > 0) {
                $this->invalid('Applied payment cannot exceed the discounted invoice total. Record tendered cash separately from change.');
            }
            $data['order_discount'] = $discount;
            $data['coupon_discount'] = $coupon['discount'] ?? '0.00';
            $data['coupon_id'] = $coupon['id'] ?? null;
            $data['_zatca_sale_coupon'] = $coupon;
            $data['grand_total'] = $plan['totals']['tax_inclusive_amount'];
            $data['total_tax'] = $plan['totals']['vat_total'];
            $data['payment_status'] = bccomp($paid, '0', 2) === 0 ? 1
                : (bccomp($paid, $data['grand_total'], 2) < 0 ? 2 : 4);
            $data['_zatca_sale_plan'] = $plan;
            if (!$preview) { app(ZatcaSalePreview::class)->verify($data); }
            return $data;
        } catch (\InvalidArgumentException $exception) {
            $this->invalid($exception->getMessage());
        }
    }

    public function persist(Sale $sale, array $plan, array $lineIds, ?array $coupon = null): void
    {
        if ($sale->getConnection()->getName() !== config('database.default')) {
            $this->invalid('Fiscal pricing must remain on the active source connection.');
        }
        $categorized = in_array($plan['version'] ?? null, [3, 4], true);
        if ($categorized && !config('zatcaintegrationksa.categorized_sales_enabled', false)) {
            $this->invalid('Categorized checkout is awaiting release verification.');
        }
        if (($plan['version'] ?? null) === 4 && !config('zatcaintegrationksa.categorized_charges_enabled', false)) {
            $this->invalid('Categorized charge checkout is awaiting release verification.');
        }
        $plan = match ($plan['version'] ?? null) {
            3 => (new ZatcaCategorizedPricingPlan)->restore($plan),
            4 => (new ZatcaCategorizedChargePricingPlan)->restore($plan),
            default => (new ZatcaGrossDiscountPlan)->restore($plan),
        };
        if ($categorized) { (new ZatcaCategorizedDocumentRules)->assertSupported($plan); }
        if (($coupon['discount'] ?? '0.00') !== $plan['inputs']['coupon_discount']
            || (string) ($sale->coupon_id ?? '') !== (string) ($coupon['id'] ?? '')) {
            $this->invalid('The fiscal sale requires its verified coupon redemption.');
        }
        if (count($lineIds) !== count($plan['original_lines']) || count(array_unique($lineIds)) !== count($lineIds)) {
            $this->invalid('Every fiscal pricing line must have one persisted sale-line identity.');
        }
        foreach ($plan['original_lines'] as &$line) {
            $line['source_line_id'] = (string) ($lineIds[(int) $line['source_line_id'] - 1] ?? '');
        }
        unset($line);
        $persistedPlan = match ($plan['version']) {
            3 => (new ZatcaCategorizedPricingPlan)->calculate($plan['original_lines'], $plan['inputs']),
            4 => (new ZatcaCategorizedChargePricingPlan)->calculate($plan['original_lines'], $plan['inputs'], $plan['charge_inputs']),
            default => (new ZatcaGrossDiscountPlan)->calculate($plan['original_lines'], $plan['inputs'], $plan['charge_inputs'] ?? []),
        };
        if ($persistedPlan['totals'] !== $plan['totals']) { $this->invalid('Persisted fiscal pricing differs from checkout.'); }
        (new ZatcaPricingPlanStore)->save($sale, $persistedPlan);
        app(ZatcaSaleCoupon::class)->redeem($sale, $coupon);
    }

    private function invalid(string $message): never
    {
        throw new SaleValidationException($message, 'order_discount');
    }
}
