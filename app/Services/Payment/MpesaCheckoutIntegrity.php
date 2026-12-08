<?php

namespace App\Services\Payment;

use App\Exceptions\SaleValidationException;
use App\Models\User;
use App\Services\Domain\SaleDomainService;
use App\Services\Domain\TaxCalculationService;
use App\Services\WarehouseAccessService;
use Illuminate\Support\Facades\DB;

/**
 * M-Pesa Phase 4 supports ONLY fully-paid, single-tender, standard POS sales.
 * This restriction is intentional: external money must not be collected for a
 * complex draft, mixed-tender or custom workflow that cannot be pre-quoted.
 */
class MpesaCheckoutIntegrity
{
    /** Reject silent ceil/rounding, negative amounts, and under/overcharges. */
    public static function assertWholeKesExactAmount(mixed $quoted, mixed $grandTotal, mixed $tender): int
    {
        if (!is_numeric($quoted) || !is_numeric($grandTotal) || !is_numeric($tender)
            || bccomp((string) $quoted, '1', 2) < 0
            || bccomp((string) $quoted, (string) ((int) $quoted), 2) !== 0
            || bccomp((string) $grandTotal, (string) $quoted, 2) !== 0
            || bccomp((string) $tender, (string) $quoted, 2) !== 0) {
            throw new SaleValidationException('M-Pesa amount must equal the server-priced sale total in whole KES. Refresh the cart before paying.');
        }
        return (int) $quoted;
    }

    public function snapshot(array $data, User $user): array
    {
        if (!$user->is_active || $user->is_deleted || !$user->can('sales-add')) {
            throw new SaleValidationException('Not authorized to initiate an M-Pesa sale.');
        }
        $warehouseId = (int) ($data['warehouse_id'] ?? 0);
        $customerId = (int) ($data['customer_id'] ?? 0);
        $currencyId = (int) ($data['currency_id'] ?? 0);
        if ($warehouseId < 1 || $customerId < 1 || $currencyId < 1) {
            throw new SaleValidationException('Select a warehouse, customer and KES currency before M-Pesa checkout.');
        }
        app(WarehouseAccessService::class)->authorizeWarehouse($warehouseId, $user);
        if (!DB::table('warehouses')->where('id', $warehouseId)->where('is_active', 1)->exists()
            || !DB::table('customers')->where('id', $customerId)->where('is_active', 1)->exists()
            || strtoupper((string) DB::table('currencies')->where('id', $currencyId)->value('code')) !== 'KES') {
            throw new SaleValidationException('M-Pesa checkout requires an active customer, warehouse and KES currency.');
        }
        if ((int) ($data['sale_status'] ?? 1) !== 1
            || !empty($data['enable_installment'])
            || !empty($data['coupon_id']) || !empty($data['coupon_code'])
            || !empty($data['coupon_discount'])
            || !empty($data['installment_plan']) || !empty($data['used_points'])
            || !empty($data['used_deposit']) || !empty($data['topping_product'])
            || !empty($data['modifiers']) || !empty($data['service_id'])
            || !empty($data['table_id']) || !empty($data['waiter_id'])) {
            throw new SaleValidationException('M-Pesa is temporarily limited to standard POS sales without installments, coupons or restaurant modifiers.');
        }
        $products = $data['product_id'] ?? null;
        $quantities = $data['qty'] ?? null;
        if (!is_array($products) || count($products) < 1 || count($products) > 100
            || !is_array($quantities) || count($products) !== count($quantities)) {
            throw new SaleValidationException('A valid cart of 1 to 100 products is required.');
        }
        foreach ($products as $i => $productId) {
            if (!filter_var($productId, FILTER_VALIDATE_INT) || !isset($quantities[$i])
                || !is_numeric($quantities[$i]) || (float) $quantities[$i] <= 0) {
                throw new SaleValidationException('M-Pesa cart contains an invalid product or quantity.');
            }
        }
        $methods = array_values((array) ($data['paid_by_id'] ?? []));
        $payments = array_values((array) ($data['paid_amount'] ?? []));
        if (count($methods) !== 1 || strtolower((string) $methods[0]) !== 'mpesa'
            || count($payments) !== 1 || !is_numeric($payments[0]) || (float) $payments[0] <= 0) {
            throw new SaleValidationException('A single M-Pesa payment covering the entire sale is required.');
        }
        // Use the existing SalePro catalog/tax pricing contract, not the browser's
        // amount. Final sale creation re-runs this reconciliation with locked lines.
        $decimal = (int) (data_get(cache()->get('general_setting'), 'decimal', 2) ?: 2);
        $quoted = app(TaxCalculationService::class)->reconcileSaleTotals($data, $decimal, $user);
        $total = (string) ($quoted['grand_total'] ?? '0');
        // STK currently sends integer KES. Do not silently ceil a fractional bill.
        $amount = self::assertWholeKesExactAmount($total, $data['grand_total'] ?? null, $payments[0]);
        // StoreSaleRequest adds payment_status=1 when absent. Compute the
        // identical pre-normalization cart identity as SaleDomainService later.
        if (!array_key_exists('payment_status', $data)) $data['payment_status'] = 1;
        return [
            'amount' => $amount,
            'fingerprint' => app(SaleDomainService::class)->computeCanonicalRequestFingerprint($data, $user),
            'customer_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency_id' => $currencyId,
        ];
    }
}
