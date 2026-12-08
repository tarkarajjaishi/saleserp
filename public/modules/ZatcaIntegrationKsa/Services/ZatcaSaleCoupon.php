<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Exceptions\SaleValidationException;
use App\Models\{Coupon, GeneralSetting, Sale};
use Illuminate\Support\Facades\DB;

/** Server-owned eligibility and transactional redemption for gated fiscal checkout. */
class ZatcaSaleCoupon
{
    public function prepare(array $data, string $available): ?array
    {
        if (DB::transactionLevel() < 1) { $this->invalid('Coupon validation requires the sale transaction.'); }
        $math = new ZatcaInvoiceArithmetic;
        $submitted = $math->decimal($data['coupon_discount'] ?? 0);
        $id = $data['coupon_id'] ?? null;
        $code = trim((string) ($data['coupon_code'] ?? ''));
        if (empty($id) && $code === '') {
            if ($submitted !== '0.00') { $this->invalid('Select a valid coupon before applying a coupon discount.'); }
            return null;
        }
        if (!DB::getSchemaBuilder()->hasTable('zatca_sale_coupon_redemptions')) {
            $this->invalid('Install the fiscal coupon redemption migration before using coupons.');
        }
        if (!empty($id) && !preg_match('/^[1-9][0-9]*$/D', (string) $id)) { $this->invalid('Invalid coupon selection.'); }
        $query = Coupon::query();
        $matches = (!empty($id) ? $query->whereKey($id) : $query->where('code', $code))->lockForUpdate()->get();
        if ($matches->count() !== 1) { $this->invalid('The coupon is missing or its code is ambiguous. Select it again.'); }
        $coupon = $matches->first();
        if ($code !== '' && $code !== (string) $coupon->code) { $this->invalid('The selected coupon does not match its code.'); }
        if (!$coupon->is_active || (int) $coupon->used < 0 || (int) $coupon->quantity <= (int) $coupon->used) {
            $this->invalid('This coupon is inactive or its usage limit has been reached.');
        }
        $expiry = (string) $coupon->expired_date;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);
        if (!$date || $date->format('Y-m-d') !== $expiry || $expiry < now()->toDateString()) {
            $this->invalid('This coupon has expired or has an invalid expiry date.');
        }
        $amount = $math->decimal($coupon->amount, 6);
        $minimum = $math->decimal($coupon->minimum_amount ?? 0, 6);
        if ($coupon->type === 'percentage') {
            if (bccomp($amount, '0', 6) <= 0 || bccomp($amount, '100', 6) > 0) { $this->invalid('Coupon percentage must be greater than zero and at most 100.'); }
            // SalePro applies the coupon after the order discount.
            $discount = bcadd(bcdiv(bcmul($available, $amount, 8), '100', 8), '0.005', 2);
        } elseif ($coupon->type === 'fixed') {
            // Coupon amounts are in base currency. Never consult a shared tenant cache.
            $baseId = GeneralSetting::query()->latest('id')->value('currency');
            if (!$baseId) { $this->invalid('Configure the business base currency before using a fixed coupon.'); }
            try { $rate = app(\App\Services\TransactionExchangeRate::class)->validate($data['exchange_rate'] ?? null); }
            catch (\Illuminate\Validation\ValidationException) { $this->invalid('The coupon currency exchange rate is invalid.'); }
            if (bccomp($rate, '0', 8) <= 0 || ((int) $baseId === (int) ($data['currency_id'] ?? 0) && bccomp($rate, '1', 8) !== 0)) {
                $this->invalid('The coupon currency exchange rate is invalid.');
            }
            if (bccomp($available, bcadd(bcmul($minimum, $rate, 8), '0.005', 2), 2) < 0) {
                $this->invalid('The amount after order discount is below the coupon minimum.');
            }
            $discount = bcadd(bcmul($amount, $rate, 8), '0.005', 2);
        } else { $this->invalid('Unknown coupon type. Correct its configuration before use.'); }
        if (bccomp($discount, '0', 2) <= 0 || bccomp($discount, $available, 2) > 0) {
            $this->invalid('The coupon discount must be positive and cannot exceed the remaining sale amount.');
        }
        if ($submitted !== $discount) { $this->invalid('The coupon amount has changed. Reapply the coupon and review the sale.'); }
        return ['id' => (string) $coupon->id, 'code' => (string) $coupon->code, 'discount' => $discount,
            'type' => (string) $coupon->type, 'amount' => $amount, 'minimum' => $minimum, 'expiry' => $expiry];
    }

    public function redeem(Sale $sale, ?array $coupon): void
    {
        if ($coupon === null) { return; }
        $connection = $sale->getConnection();
        if ($connection->getName() !== DB::connection()->getName() || $connection->transactionLevel() < 1) {
            $this->invalid('Coupon redemption must remain in the active sale transaction.');
        }
        $stored = $connection->table('sales')->where('id', $sale->id)->lockForUpdate()->first();
        $math = new ZatcaInvoiceArithmetic;
        if (!$stored || (string) $stored->coupon_id !== $coupon['id'] || $math->decimal($stored->coupon_discount) !== $coupon['discount']) {
            $this->invalid('Persisted sale and coupon do not match.');
        }
        $receipt = $connection->table('zatca_sale_coupon_redemptions')->where('sale_id', $sale->id)->lockForUpdate()->first();
        if ($receipt) {
            if (json_decode($receipt->payload, true, 16, JSON_THROW_ON_ERROR) !== $coupon) { $this->invalid('A fiscal coupon redemption cannot be replaced.'); }
            return;
        }
        $current = $this->prepare(['coupon_id' => $stored->coupon_id, 'coupon_code' => $coupon['code'],
            'coupon_discount' => $stored->coupon_discount, 'exchange_rate' => $stored->exchange_rate,
            'currency_id' => $stored->currency_id], bcadd(bcsub($math->decimal($stored->total_price), $math->decimal($stored->order_discount), 2),
                bcadd($math->decimal($stored->shipping_cost ?? 0), $math->decimal($stored->service_charge ?? 0), 2), 2));
        if ($current !== $coupon) { $this->invalid('The coupon changed during checkout. Review the sale again.'); }
        Coupon::whereKey($coupon['id'])->increment('used');
        $connection->table('zatca_sale_coupon_redemptions')->insert(['sale_id' => $sale->id, 'coupon_id' => $coupon['id'],
            'payload' => json_encode($coupon, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    private function invalid(string $message): never
    {
        throw new SaleValidationException($message, 'coupon_discount');
    }
}
