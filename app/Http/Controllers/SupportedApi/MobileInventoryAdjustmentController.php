<?php

namespace App\Http\Controllers\SupportedApi;

use App\Http\Controllers\Controller;
use App\Models\Adjustment;
use App\Services\Domain\AdjustmentDomainService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use App\Exceptions\IdempotencyConflictException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Versioned mobile adjustment command, backed by the authoritative stock/accounting transaction. */
final class MobileInventoryAdjustmentController extends Controller
{
    private function authorizeRequest(Request $request): void
    {
        $actor = $request->user();
        abort_unless($actor && $actor->tokenCan('inventory:adjust') && $actor->can('adjustment'), 403);
        $access = app(WarehouseAccessService::class);
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
    }

    private function key(Request $request): string
    {
        $input = Validator::make(['key' => $request->header('Idempotency-Key')], [
            'key' => ['required', 'string', 'min:16', 'max:191', 'regex:/^[a-zA-Z0-9._:-]+$/'],
        ])->validate();
        // The native adjustment table enforces uniqueness. Tie replay identity to this actor.
        return 'mobile:v1:'.hash('sha256', 'inventory.adjust|actor:'.$request->user()->id.'|'.$input['key']);
    }

    public function store(Request $request, AdjustmentDomainService $domain)
    {
        $this->authorizeRequest($request);
        $this->assertBindingMigration();
        $payloadHash = $this->payloadHash($request, true);
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:30'],
            'lines.*.product_id' => ['required', 'integer', 'min:1'],
            'lines.*.product_code' => ['required', 'string', 'max:191'],
            'lines.*.quantity' => ['required', 'regex:/^(?:\d+\.?\d*|\.\d+)$/'],
            'lines.*.action' => ['required', \Illuminate\Validation\Rule::in(['+', '-'])],
        ]);
        // Guard unsupported extra fields; serial/batch adjustments remain excluded by domain.
        abort_if(array_diff(array_keys($request->all()), ['warehouse_id', 'note', 'lines']), 422);
        foreach ($validated['lines'] as $line) {
            abort_if(array_diff(array_keys($line), ['product_id', 'product_code', 'quantity', 'action']), 422);
        }
        $actor = $request->user();
        $access = app(WarehouseAccessService::class);
        $access->authorizeWarehouse((int) $validated['warehouse_id'], $actor);
        $data = [
            'warehouse_id' => (int) $validated['warehouse_id'],
            'note' => $validated['note'] ?? null,
            'product_id' => array_column($validated['lines'], 'product_id'),
            'product_code' => array_column($validated['lines'], 'product_code'),
            'qty' => array_column($validated['lines'], 'quantity'),
            'action' => array_column($validated['lines'], 'action'),
            'idempotency_key' => $this->key($request),
        ];
        $adjustment = DB::transaction(function () use ($domain, $data, $actor, $payloadHash) {
            $record = $domain->createAdjustment($data, $actor);
            $stored = $record->mobile_payload_hash;
            if (is_string($stored)) {
                $this->assertBoundToPayload($stored, $payloadHash);
            } elseif ($record->wasRecentlyCreated) {
                // Domain stock + accounting effects and this proof commit together.
                Adjustment::whereKey($record->id)->whereNull('mobile_payload_hash')
                    ->update(['mobile_payload_hash' => $payloadHash]);
                $record->refresh();
            } else {
                throw new IdempotencyConflictException('Older adjustment receipt is not payload-bound; review it manually.');
            }
            return $record;
        }, 3);
        return response()->json(['data' => $this->serialize($adjustment)], 200)
            ->header('Cache-Control', 'no-store, private');
    }

    public function lookup(Request $request)
    {
        $this->authorizeRequest($request);
        $this->assertBindingMigration();
        $payloadHash = $this->payloadHash($request, false);
        $key = $this->key($request);
        $adjustment = Adjustment::withoutGlobalScope('authorized_warehouse')
            ->where('idempotency_key', $key)->firstOrFail();
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $adjustment->warehouse_id, $request->user());
        $this->assertBoundToPayload($adjustment->mobile_payload_hash, $payloadHash);
        return response()->json(['data' => $this->serialize($adjustment)])
            ->header('Cache-Control', 'no-store, private');
    }

    private function assertBindingMigration(): void
    {
        if (!Schema::hasColumn('adjustments', 'mobile_payload_hash')) {
            throw ValidationException::withMessages([
                'command' => 'Apply the mobile adjustment payload-binding migration first.',
            ]);
        }
    }

    private function payloadHash(Request $request, bool $validateBody): string
    {
        $hash = (string) $request->header('X-Command-Payload-SHA256', '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash) ||
            ($validateBody && !hash_equals(hash('sha256', $request->getContent()), $hash))) {
            throw ValidationException::withMessages(['payload_hash' => 'The immutable original adjustment body hash is required.']);
        }
        return $hash;
    }

    private function assertBoundToPayload(?string $stored, string $hash): void
    {
        if ($stored === null || !hash_equals($stored, $hash)) {
            throw new IdempotencyConflictException('Adjustment key belongs to a different payload or an unbound legacy receipt.');
        }
    }

    private function serialize(Adjustment $adjustment): array
    {
        return ['id' => (int) $adjustment->id, 'reference' => (string) $adjustment->reference_no,
            'warehouse_id' => (int) $adjustment->warehouse_id, 'total_qty' => (string) $adjustment->total_qty,
            'status' => 'committed', 'kind' => 'inventory.adjust.v1',
            'command_id' => substr((string) $adjustment->idempotency_key, strlen('mobile:v1:'))];
    }
}
