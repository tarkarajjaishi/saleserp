<?php

namespace App\Services;

use App\Models\{Sale, Returns, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Reuses the existing command receipt store; caller owns the sale transaction. */
class RestaurantReturnReceiptService
{
    public function begin(Sale $sale, array $payload, int $actor, ?int $editReturnId = null): ?array
    {
        if (!DB::transactionLevel()) throw new \LogicException('Return receipt requires a transaction.');
        $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
        if (!app(RestaurantInventoryDispositionService::class)->isRestaurant($sale)) return null;
        $user = User::findOrFail($actor);
        abort_unless($user->can($editReturnId ? 'returns-edit' : 'returns-add'), 403);
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id);
        $key = $payload['idempotency_key'] ?? '';
        if (!is_string($key) || !Str::isUuid($key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Restaurant returns require a request UUID. Reload the return form.']);
        }
        $operation = $editReturnId ? "edit:{$editReturnId}" : 'create';
        $identity = hash('sha256', "restaurant-return:{$operation}:{$actor}:{$sale->id}:{$key}");
        unset($payload['_token'], $payload['idempotency_key'], $payload['document']);
        $normalize = function ($value) use (&$normalize) {
            if (!is_array($value)) return $value;
            if (!array_is_list($value)) ksort($value);
            return array_map($normalize, $value);
        };
        $fingerprint = hash('sha256', json_encode($normalize($payload), JSON_THROW_ON_ERROR));
        $receipt = DB::table('sale_command_receipts')->where('identity', $identity)->lockForUpdate()->first();
        if ($receipt) {
            if (!hash_equals($receipt->fingerprint, $fingerprint)) throw ValidationException::withMessages(['idempotency_key' => 'This return request key was already used for different content.']);
            $result = json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR);
            $returned = Returns::find($result['return_id']);
            if (!$returned) throw ValidationException::withMessages(['idempotency_key' => 'This return was reversed or removed. Start a new authorized request.']);
            return ['identity' => $identity, 'return' => $returned];
        }
        DB::table('sale_command_receipts')->insert(['identity' => $identity, 'fingerprint' => $fingerprint,
            'actor_id' => $actor, 'warehouse_id' => $sale->warehouse_id, 'sale_id' => $sale->id,
            'created_at' => now(), 'updated_at' => now()]);
        return ['identity' => $identity, 'return' => null];
    }

    public function complete(?array $ticket, Returns $returned): void
    {
        if ($ticket === null) return;
        DB::table('sale_command_receipts')->where('identity', $ticket['identity'])->update([
            'result' => json_encode(['return_id' => $returned->id], JSON_THROW_ON_ERROR), 'updated_at' => now()]);
    }
}
