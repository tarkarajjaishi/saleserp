<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\{Sale, Returns};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Durable HTTP/domain replay boundary, committed atomically with the return. */
class ZatcaReturnRequestStore
{
    private const FIELDS = [
        'sale_id', 'selected_items', 'product_sale_id', 'product_id', 'product_code',
        'product_variant_id', 'variant_id', 'product_batch_id', 'qty', 'sale_unit',
        'net_unit_price', 'discount', 'tax_rate', 'tax', 'subtotal', 'imei_number',
        'total_sale_discount', 'total_discount', 'order_tax_rate', 'order_tax',
        'shipping_cost', 'service_charge', 'refund', 'refund_amount', 'paying_method',
        'account_id', 'return_note', 'staff_note', 'created_at', 'document',
        'zatca_charge_refunds',
        // Consent choice is semantic; the short-lived proof is verified before
        // first save but excluded so a refreshed token cannot change replay identity.
        'zatca_rounding_consent',
    ];

    public function begin(Sale $sale, array $data, int $userId): array
    {
        $connection = $this->connection($sale);
        if (!$connection->getSchemaBuilder()->hasTable('zatca_return_requests')) {
            $this->invalid('Install the ZATCA return-request migration before saving a fiscal return.');
        }
        $key = $data['zatca_request_key'] ?? null;
        if (!is_string($key) || !Str::isUuid($key)) {
            $this->invalid('Refresh Add Return to obtain a valid request key before saving.');
        }
        $key = strtolower($key);
        // Serializes simultaneous same-sale requests before checking remaining quantities.
        $connection->table('sales')->where('id', $sale->id)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
        $hash = hash('sha256', json_encode($this->canonical(array_intersect_key($data, array_flip(self::FIELDS))), JSON_THROW_ON_ERROR));
        // Unique key also prevents reuse against another sale. No committed pending row
        // is expected: begin and complete are in the same mutation transaction.
        $inserted = $connection->table('zatca_return_requests')->insertOrIgnore([
            'request_key' => $key, 'sale_id' => $sale->id, 'user_id' => $userId,
            'payload_hash' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $record = $connection->table('zatca_return_requests')->where('request_key', $key)->lockForUpdate()->first();
        if (!$record || (int) $record->sale_id !== (int) $sale->id || (int) $record->user_id !== $userId
            || !hash_equals($record->payload_hash, $hash)) {
            $this->invalid('This return request key was already used with different data. Open a new return form for a different operation.');
        }
        if (!$inserted && $record->return_id === null) {
            $this->invalid('This return request has an incomplete stored result. Ask an administrator to review it before retrying.');
        }
        $return = null;
        if ($record->return_id !== null) {
            $return = Returns::on($connection->getName())->whereKey($record->return_id)->where('sale_id', $sale->id)->first();
            if (!$return) { $this->invalid('The saved return linked to this request is unavailable. Ask an administrator to review it; do not resubmit as a new refund.'); }
        }
        return ['id' => (int) $record->id, 'return' => $return];
    }

    public function complete(Returns $return, array $ticket): void
    {
        $connection = $this->connection($return);
        $record = $connection->table('zatca_return_requests')->where('id', $ticket['id'])->lockForUpdate()->first();
        if (!$record || (int) $record->sale_id !== (int) $return->sale_id || (int) $record->user_id !== (int) $return->user_id
            || ($record->return_id !== null && (int) $record->return_id !== (int) $return->id)) {
            $this->invalid('The fiscal return request does not match the saved return.');
        }
        $connection->table('zatca_return_requests')->where('id', $record->id)->update(['return_id' => $return->id, 'updated_at' => now()]);
    }

    private function connection(Sale|Returns $source): \Illuminate\Database\Connection
    {
        $connection = $source->getConnection();
        if ($connection->transactionLevel() < 1 || $connection->getName() !== config('database.default')) {
            $this->invalid('Fiscal return request protection requires the source transaction and active tenant connection.');
        }
        return $connection;
    }

    private function canonical(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return ['sha256' => hash_file('sha256', $value->getPathname()), 'name' => $value->getClientOriginalName()];
        }
        if (is_array($value)) {
            ksort($value);
            return array_map(fn ($item) => $this->canonical($item), $value);
        }
        if ($value === null) { return null; }
        if (is_scalar($value)) { return (string) $value; }
        $this->invalid('Unsupported return request data.');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['zatca_request_key' => $message]);
    }
}
