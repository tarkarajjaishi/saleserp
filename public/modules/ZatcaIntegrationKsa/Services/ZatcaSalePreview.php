<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Exceptions\SaleValidationException;
use Illuminate\Support\Facades\{Crypt, DB};

/** Short-lived, user/database-bound acknowledgement of authoritative fiscal pricing. */
class ZatcaSalePreview
{
    public function issue(array $data): array
    {
        $expires = now()->addMinutes(10)->timestamp;
        $amounts = new ZatcaInvoiceArithmetic;
        return ['token' => Crypt::encryptString(json_encode([
            'digest' => $this->digest($data), 'expires' => $expires,
        ], JSON_THROW_ON_ERROR)), 'expires_at' => $expires,
            'totals' => ['subtotal' => $amounts->decimal($data['total_price']), 'discount' => bcadd($amounts->decimal($data['order_discount'] ?? 0), $amounts->decimal($data['coupon_discount'] ?? 0), 2),
                'vat' => $amounts->decimal($data['total_tax']), 'payable' => $amounts->decimal($data['grand_total']),
                'charges' => $data['_zatca_sale_plan']['gross_charge_total'] ?? '0.00']];
    }

    public function verify(array $data): void
    {
        try {
            $token = $data['zatca_sale_preview'] ?? null;
            if (!is_string($token) || strlen($token) > 4096) { throw new \RuntimeException; }
            $payload = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
            if (!is_int($payload['expires'] ?? null) || $payload['expires'] <= now()->timestamp
                || $payload['expires'] > now()->addMinutes(10)->timestamp
                || !is_string($payload['digest'] ?? null) || !hash_equals($payload['digest'], $this->digest($data))) {
                throw new \RuntimeException;
            }
        } catch (\Throwable) {
            throw new SaleValidationException('Review the current ZATCA totals before saving. The preview is missing, expired or the sale has changed.', 'zatca_sale_preview');
        }
    }

    private function digest(array $data): string
    {
        $connection = DB::connection();
        $context = [$connection->getName(), $connection->getDatabaseName(), $connection->getConfig('host'),
            $connection->getConfig('port'), $connection->getConfig('unix_socket'), (string) auth()->id()];
        $identity = array_intersect_key($data, array_flip(['idempotency_key', 'warehouse_id', 'customer_id', 'currency_id', 'exchange_rate',
            'sale_status', 'product_id', 'product_code', 'product_variant_id', 'variant_id', 'product_batch_id',
            'sale_unit', 'sale_unit_id', 'imei_number', 'modifiers', 'topping_product', 'modifier_id', 'service_id']));
        $normalize = function ($value) use (&$normalize) {
            if (is_array($value)) { ksort($value); return array_map($normalize, $value); }
            return $value === null ? null : (string) $value;
        };
        $pricing = $data['_zatca_sale_plan'] ?? [
            'qty' => $data['qty'] ?? [], 'lines' => $data['reconciled_lines'] ?? [],
            'subtotal' => $data['total_price'] ?? null, 'vat' => $data['total_tax'] ?? null,
            'payable' => $data['grand_total'] ?? null,
        ];
        return hash('sha256', json_encode([$context, $normalize($identity), $normalize($pricing),
            $normalize($data['_zatca_sale_coupon'] ?? null)], JSON_THROW_ON_ERROR));
    }
}
