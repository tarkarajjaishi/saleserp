<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Payment;
use App\Models\Product;
use App\Models\Product_Sale;
use App\Models\Sale;
use App\Models\Returns;
use App\Models\ProductReturn;
use App\Models\Currency;
use App\Models\GeneralSetting;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use App\Models\Unit;
use RuntimeException;

class ZatcaSaleSnapshotFactory
{
    public function make(Sale $sale): array
    {
        if (! $sale->exists) {
            (new ZatcaInvoiceArithmetic)->assertNoAdjustments($sale->getAttributes());
            throw new RuntimeException('A fiscal snapshot requires a persisted sale.');
        }
        // Core warehouse permission scopes also query the active connection.
        // Never switch tenant context implicitly or bypass those scopes here.
        if ($sale->getConnectionName() !== null && $sale->getConnectionName() !== config('database.default')) {
            throw new RuntimeException('Fiscal snapshot requires the active tenant connection to match the source sale connection.');
        }
        return $sale->getConnection()->transaction(function () use ($sale): array {
            // Do not mix stale header/relations with newly read fiscal line rows.
            $stored = $sale->newQuery()->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
            return $this->makeStoredSale($stored);
        });
    }

    private function makeStoredSale(Sale $sale): array
    {
        $arithmetic = new ZatcaInvoiceArithmetic;
        $store = new ZatcaPricingPlanStore;
        $plan = $sale->getConnection()->getSchemaBuilder()->hasTable('zatca_sale_pricing_plans')
            ? $store->load($sale) : null;
        if ($plan !== null) {
            $store->assertMatchesSale($sale, $plan);
        } else {
            $arithmetic->assertNoAdjustments($sale->getAttributes());
        }
        $connection = $sale->getConnectionName();
        $sale->loadMissing(['customer', 'currency']);
        $currency = $sale->currency ?: Currency::on($connection)->find(GeneralSetting::on($connection)->latest()->value('currency'));
        if (strtoupper((string) $currency?->code) !== 'SAR') {
            throw new RuntimeException('Phase 2 submission currently accepts SAR sales only. Foreign-currency tax totals require a separate SAR tax-currency mapping.');
        }

        $productSales = Product_Sale::on($connection)->where('sale_id', $sale->getKey())->orderBy('id')->lockForUpdate()->get();
        if ($productSales->isEmpty()) {
            throw new RuntimeException('The sale has no invoice lines.');
        }

        $products = Product::on($connection)->whereIn('id', $productSales->pluck('product_id'))->get()->keyBy('id');
        $units = Unit::on($connection)->whereIn('id', $productSales->pluck('sale_unit_id')->filter())->get()->keyBy('id');
        $lines = [];
        $categorized = in_array($plan['version'] ?? null, [3, 4], true);
        $frozenLines = $categorized ? array_column($plan['original_lines'], null, 'source_line_id') : [];

        foreach ($productSales as $line) {
            $quantity = (float) $line->qty;
            if ($quantity <= 0) {
                throw new RuntimeException("Sale line {$line->id} has an invalid quantity.");
            }

            $gross = $arithmetic->decimal($line->total);
            $tax = $arithmetic->decimal($line->tax);
            $taxable = (float) bcsub($gross, $tax, 2);
            $lines[] = [
                'source_line_id' => $line->id,
                'name' => (string) ($products->get($line->product_id)?->name ?? 'Sale item'),
                'quantity' => $quantity,
                // SalePro stores the final line totals. Using the final taxable
                // unit value avoids the package treating line discounts twice.
                'unit_price' => round($taxable / $quantity, 6),
                'unit_code' => (string) ($units->get($line->sale_unit_id)?->unit_code ?: 'PCE'),
                'vat_rate' => (float) $line->tax_rate,
                'taxable_amount' => $taxable,
                'vat_amount' => (float) $tax,
                'line_total' => (float) $gross,
                'salepro_discount' => round((float) $line->discount, 2),
                'identifiers' => [['scheme' => 'SKU', 'value' => (string) ($products->get($line->product_id)?->code ?? $line->product_id)]],
            ];
            if ($categorized) { $lines[array_key_last($lines)]['tax'] = $frozenLines[$line->id]['tax']; }
        }

        $customer = $sale->customer;
        $standard = $this->isStandardBuyer($customer);
        if ($plan === null) {
            $this->assertTotalsMatch(
                $lines,
                (float) $sale->grand_total,
                (float) $sale->total_tax + (float) $sale->order_tax,
                'sale'
            );
        }

        $snapshot = [
            'schema_version' => $plan === null ? 1 : match ($plan['version']) { 3 => 4, 4 => 6, default => 2 },
            'issue_at' => $sale->created_at->copy()->setTimezone(config('zatcaintegrationksa.timezone', 'Asia/Riyadh'))->format('Y-m-d H:i:s'),
            'supply_at' => $sale->created_at->toDateString(),
            'currency' => 'SAR',
            'payment_method' => (string) Payment::on($connection)->where('sale_id', $sale->getKey())->whereNull('return_id')->orderBy('id')->value('paying_method'),
            'invoice_subtype' => $standard ? 'standard' : 'simplified',
            'buyer' => $standard ? $this->buyer($customer) : null,
            'lines' => $lines,
            'totals' => [
                'line_total' => round($productSales->sum(fn ($line) => (float) $line->total), 2),
                'vat_total' => round((float) $sale->total_tax + (float) $sale->order_tax, 2),
                'grand_total' => round((float) $sale->grand_total, 2),
                'order_discount' => round((float) $sale->order_discount, 2),
                'coupon_discount' => round((float) $sale->coupon_discount, 2),
                'shipping_cost' => round((float) $sale->shipping_cost, 2),
                'service_charge' => round((float) ($sale->service_charge ?? 0), 2),
            ],
        ];
        if ($plan !== null) {
            $snapshot['pricing_plan'] = $plan;
            $snapshot['document_adjustments'] = $plan['document_adjustments'];
            (new ZatcaSnapshotPricing)->validate($snapshot, 'invoice');
        }
        return $snapshot;
    }

    public function makeReturn(Returns $return): array
    {
        if ($return->exists && $return->getConnectionName() !== null && $return->getConnectionName() !== config('database.default')) {
            throw new RuntimeException('Fiscal return snapshot requires the active tenant connection to match the source return connection.');
        }
        if ($return->exists && $return->getConnection()->getSchemaBuilder()->hasTable('zatca_return_pricing_plans')
            && $return->getConnection()->table('zatca_return_pricing_plans')->where('return_id', $return->getKey())->exists()) {
            return (new ZatcaReturnPlanStore)->snapshot($return);
        }
        $arithmetic = new ZatcaInvoiceArithmetic;
        $arithmetic->assertNoAdjustments([
            'order_discount' => $return->total_discount ?? 0,
            'order_tax' => $return->order_tax ?? 0,
            'order_tax_rate' => $return->order_tax_rate ?? 0,
        ]);
        $return->loadMissing(['customer', 'sale']);
        $currency = Currency::query()->find(
            $return->currency_id ?: $return->sale?->currency_id ?: GeneralSetting::query()->latest()->value('currency')
        );
        if (strtoupper((string) $currency?->code) !== 'SAR') {
            throw new RuntimeException('Phase 2 credit notes currently accept SAR returns only.');
        }

        $productReturns = ProductReturn::query()->where('return_id', $return->getKey())->get();
        if ($productReturns->isEmpty()) {
            throw new RuntimeException('The return has no credit-note lines.');
        }

        $products = Product::query()->whereIn('id', $productReturns->pluck('product_id'))->get()->keyBy('id');
        $units = Unit::query()->whereIn('id', $productReturns->pluck('sale_unit_id')->filter())->get()->keyBy('id');
        $lines = [];
        foreach ($productReturns as $line) {
            $quantity = (float) $line->qty;
            if ($quantity <= 0) {
                throw new RuntimeException("Return line {$line->id} has an invalid quantity.");
            }
            $gross = $arithmetic->decimal($line->total);
            $tax = $arithmetic->decimal($line->tax);
            $taxable = (float) bcsub($gross, $tax, 2);
            $lines[] = [
                'source_line_id' => $line->id,
                'name' => (string) ($products->get($line->product_id)?->name ?? 'Returned item'),
                'quantity' => $quantity,
                'unit_price' => round($taxable / $quantity, 6),
                'unit_code' => (string) ($units->get($line->sale_unit_id)?->unit_code ?: 'PCE'),
                'vat_rate' => (float) $line->tax_rate,
                'taxable_amount' => $taxable,
                'vat_amount' => (float) $tax,
                'line_total' => (float) $gross,
                'salepro_discount' => round((float) $line->discount, 2),
                'identifiers' => [['scheme' => 'SKU', 'value' => (string) ($products->get($line->product_id)?->code ?? $line->product_id)]],
            ];
        }

        $original = ZatcaDocument::query()
            ->where('source_type', 'sale')
            ->where('source_id', $return->sale_id)
            ->whereIn('status', ['reported', 'cleared', 'accepted_with_warnings'])
            ->latest('id')
            ->first();
        if (! $original) {
            throw new RuntimeException('A Phase 2 credit note requires its accepted original fiscal invoice. Resolve the original invoice before submitting this return.');
        }
        if (array_key_exists('pricing_plan', (array) $original->snapshot)) {
            throw new RuntimeException('The adjusted original invoice requires a stored return pricing plan. Restore it before creating this credit note.');
        }
        $standard = $original->invoice_subtype === 'standard';
        $this->assertTotalsMatch(
            $lines,
            (float) $return->grand_total,
            (float) $return->total_tax + (float) $return->order_tax,
            'return'
        );

        return [
            'schema_version' => 1,
            'issue_at' => $return->created_at->copy()->setTimezone(config('zatcaintegrationksa.timezone', 'Asia/Riyadh'))->format('Y-m-d H:i:s'),
            'supply_at' => $return->created_at->toDateString(),
            'currency' => 'SAR',
            'payment_method' => (string) Payment::query()->where('return_id', $return->getKey())->value('paying_method'),
            'invoice_subtype' => $standard ? 'standard' : 'simplified',
            'buyer' => $standard ? data_get($original->snapshot, 'buyer') : null,
            'original_invoice_number' => $original->invoice_number,
            'original_environment' => $original->environment,
            'original_egs_unit_id' => $original->egs_unit_id,
            'reason' => (string) ($return->return_note ?: 'Returned goods'),
            'lines' => $lines,
            'totals' => [
                'line_total' => round($productReturns->sum(fn ($line) => (float) $line->total), 2),
                'vat_total' => round((float) $return->total_tax + (float) $return->order_tax, 2),
                'grand_total' => round((float) $return->grand_total, 2),
                'order_discount' => 0,
                'shipping_cost' => 0,
                'service_charge' => 0,
            ],
        ];
    }

    private function isStandardBuyer($customer): bool
    {
        return (new ZatcaBuyerProfile)->subtype($customer?->getAttributes() ?? []) === 'standard';
    }

    private function buyer($customer): array
    {
        return [
            'name' => $customer->company_name ?: $customer->name,
            'vat_number' => $customer->tax_no,
            'registration_scheme' => $customer->zatca_registration_scheme,
            'registration_number' => $customer->zatca_registration_number,
            'address' => [
                'street' => $customer->address,
                'building' => $customer->zatca_building_number,
                'additional_number' => $customer->zatca_additional_number,
                'district' => $customer->zatca_district,
                'city' => $customer->city,
                'postal_code' => $customer->postal_code,
                'province' => $customer->state,
                'country' => in_array(strtoupper(trim((string) $customer->country)), ['', 'SA', 'SAUDI ARABIA'], true) ? 'SA' : strtoupper(trim((string) $customer->country)),
            ],
        ];
    }

    private function assertTotalsMatch(array $lines, float $grandTotal, float $vatTotal, string $source): void
    {
        try {
            (new ZatcaInvoiceArithmetic)->assertUnadjusted($lines, $grandTotal, $vatTotal);
        } catch (\InvalidArgumentException $exception) {
            throw new RuntimeException('Cannot submit this '.$source.': '.$exception->getMessage(), 0, $exception);
        }
    }
}
