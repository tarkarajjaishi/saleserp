<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Exceptions\SaleValidationException;

/** Early guard for the current transaction adapter, before sale/payment writes. */
class ZatcaSalePreflight
{
    /** Check the actual tenant records at both preview and save, before writes. */
    public function validateParties(array $data): void
    {
        if (! in_array((int) ($data['sale_status'] ?? 1), [1, 5], true)) { return; }
        $customer = \App\Models\Customer::query()->whereKey($data['customer_id'] ?? 0)->lockForUpdate()->first();
        if (! $customer) {
            throw new SaleValidationException('Select an existing customer before reviewing this fiscal sale. This sale has not been saved.', 'customer_id');
        }
        $profile = new ZatcaBuyerProfile;
        try {
            $subtype = $profile->subtype($customer->getAttributes());
        } catch (\RuntimeException $exception) {
            throw new SaleValidationException($exception->getMessage().' This sale has not been saved.', 'customer_id', 0, $exception);
        }
        $egs = \Modules\ZatcaIntegrationKsa\Entities\ZatcaEgsUnit::query()
            ->where('warehouse_id', $data['warehouse_id'] ?? 0)->where('is_active', true)->lockForUpdate()->first();
        if (! $egs || ! $egs->isOperational()
            || ($egs->environment === 'production' && ! config('zatcaintegrationksa.production_enabled'))) {
            throw new SaleValidationException('This warehouse needs an active, ready EGS before fiscal checkout. This sale has not been saved.', 'warehouse_id');
        }
        try {
            $profile->assertSupported($subtype, (string) $egs->invoice_types);
        } catch (\RuntimeException $exception) {
            throw new SaleValidationException($exception->getMessage().' This sale has not been saved.', 'warehouse_id', 0, $exception);
        }
    }

    /** Run at preview and persistence boundaries, not only after sale commit. */
    public function validateCurrency(array $data): void
    {
        if (! in_array((int) ($data['sale_status'] ?? 1), [1, 5], true)) {
            return;
        }
        $currency = \App\Models\Currency::find($data['currency_id'] ?? 0);
        if (strtoupper((string) $currency?->code) !== 'SAR') {
            throw new SaleValidationException(
                'ZATCA Phase 2 currently supports SAR sales only. Select SAR in the checkout currency settings and review again. This sale has not been saved; foreign-currency VAT mapping is not supported.',
                'currency_id'
            );
        }
    }

    public function validate(array $data): void
    {
        if (! in_array((int) ($data['sale_status'] ?? 1), [1, 5], true)) {
            return;
        }
        foreach (['order_discount' => 'Order discount', 'coupon_discount' => 'Coupon discount',
            'shipping_cost' => 'Shipping charge', 'service_charge' => 'Service charge',
            'order_tax_rate' => 'Order-level tax', 'order_tax' => 'Order-level tax'] as $field => $label) {
            if ((float) ($data[$field] ?? 0) != 0.0) {
                if (in_array($field, ['order_tax_rate', 'order_tax'], true)) {
                    throw new SaleValidationException('Order Tax is added on top of product VAT and is not mapped into a Phase 2 fiscal invoice. Leave Order Tax at No Tax and review the product VAT before saving. This sale has not been saved.', $field);
                }
                throw new SaleValidationException("{$label} is not yet supported by the ZATCA Phase 2 transaction adapter. This sale has not been saved. Remove the adjustment or save a draft; do not issue an inaccurate fiscal invoice.", $field);
            }
        }
        foreach (($data['reconciled_lines'] ?? []) as $line) {
            if ((float) ($line['tax_rate'] ?? 0) <= 0) {
                throw new SaleValidationException('This product needs a ZATCA zero-rated/exempt/out-of-scope tax mapping before a completed Phase 2 sale can be saved. Configure its correct tax treatment; do not select 15% merely to bypass this check.', 'product_id');
            }
        }
        try {
            $arithmetic = new ZatcaInvoiceArithmetic;
            $arithmetic->assertNoAdjustments($data, (array) ($data['document_adjustments'] ?? []));
            $lines = [];
            foreach (($data['reconciled_lines'] ?? []) as $index => $line) {
                $gross = $arithmetic->decimal($line['total'] ?? null);
                $tax = $arithmetic->decimal($line['tax'] ?? null);
                $lines[] = ['quantity' => $data['qty'][$index] ?? null,
                    'taxable_amount' => bcsub($gross, $tax, 2), 'vat_amount' => $tax,
                    'line_total' => $gross, 'vat_rate' => $line['tax_rate'] ?? null];
            }
            $arithmetic->assertUnadjusted($lines, $data['grand_total'] ?? null, $data['total_tax'] ?? null);
            if ($arithmetic->decimal($data['total_price'] ?? null) !== $arithmetic->decimal($data['grand_total'] ?? null)) {
                throw new \InvalidArgumentException('The subtotal and final total differ without a supported fiscal adjustment.');
            }
        } catch (\InvalidArgumentException $exception) {
            throw new SaleValidationException($exception->getMessage().' This Phase 2 sale has not been saved. Review the amounts or save a draft.', 'total_price', 0, $exception);
        }
    }
}
