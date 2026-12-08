<?php

namespace App\Http\Controllers\SupportedApi;

use App\Http\Controllers\Controller;
use App\Services\Commands\MobileBusinessCommandService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Explicit DTOs only: no generic CRUD, arbitrary stock values or caller-selected totals. */
final class MobileBusinessCommandController extends Controller
{
    public function store(Request $request, string $kind, MobileBusinessCommandService $commands)
    {
        abort_unless($request->user()->tokenCan('mobile:write') && isset(MobileBusinessCommandService::KINDS[$kind]), 403);
        $payloadHash = $this->payloadHash($request);
        $input = $this->validateIntent($request, $kind);
        $result = $commands->execute($kind, $input, $request->user(),
            (string) $request->header('Idempotency-Key', ''), $payloadHash);
        return response()->json(['data' => $result], $result['outcome'] === 'created' ? 201 : 200)
            ->header('Cache-Control', 'no-store, private');
    }

    public function lookup(Request $request, MobileBusinessCommandService $commands)
    {
        abort_unless($request->user()->tokenCan('mobile:read'), 403);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(MobileBusinessCommandService::KINDS))],
            'key' => ['required','string','min:16','max:191','regex:/^[a-zA-Z0-9._:-]+$/'],
            'payload_hash' => ['required','string','regex:/^[a-f0-9]{64}$/D'],
        ]);
        return response()->json(['data' => $commands->lookup($data['kind'], $request->user(), $data['key'], $data['payload_hash'])])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Bind each idempotency key to the exact HTTP body used by the device.
     * No caller-supplied hash is trusted without recomputing it on the server.
     */
    private function payloadHash(Request $request): string
    {
        $claimed = (string) $request->header('X-Command-Payload-SHA256', '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $claimed) ||
            !hash_equals(hash('sha256', $request->getContent()), $claimed)) {
            throw ValidationException::withMessages([
                'payload_hash' => 'A valid hash of the immutable command body is required.',
            ]);
        }
        return $claimed;
    }

    private function validateIntent(Request $request, string $kind): array
    {
        $text = ['nullable', 'string', 'max:1000'];
        $qty = ['required','regex:/^\d{1,9}(?:\.\d{1,6})?$/'];
        $money = ['required','regex:/^\d{1,11}(?:\.\d{1,4})?$/'];
        $id = ['required','integer','min:1'];
        $line = [
            'lines' => ['required','array','min:1','max:30'],
            'lines.*.product_id' => $id,
            'lines.*.quantity' => $qty,
        ];
        $returnLine = [
            'lines' => ['required','array','min:1','max:30'],
            'lines.*.line_id' => ['required','integer','min:1','distinct'],
            'lines.*.quantity' => $qty,
        ];
        $rules = match ($kind) {
            'purchase.create.v1' => [
                'warehouse_id' => $id, 'supplier_id' => $id, 'note' => $text,
                ...$line, 'lines.*.unit_cost' => $money,
            ],
            'stock.transfer.v1' => [
                'from_warehouse_id' => $id, 'to_warehouse_id' => ['required','integer','min:1','different:from_warehouse_id'],
                'note' => $text, ...$line,
            ],
            'sale.return.v1' => ['sale_id' => $id, 'note' => $text, ...$returnLine],
            'purchase.return.v1' => ['purchase_id' => $id, 'note' => $text, ...$returnLine],
            'sale.collection.v1', 'purchase.payment.v1' => [
                $kind === 'sale.collection.v1' ? 'sale_id' : 'purchase_id' => $id,
                'amount' => $money, 'account_id' => $id,
                'method' => ['required', Rule::in($kind === 'sale.collection.v1' ? ['cash', 'cheque'] : ['cash','cheque','bank'])],
                'cheque_no' => ['nullable','string','max:100','required_if:method,cheque'],
                'note' => $text,
            ],
        };
        $validated = $request->validate($rules);
        // Laravel normally ignores unexpected fields; fail closed instead so old mobile form
        // payloads cannot smuggle opening balances, refund/payment state, or stock totals.
        abort_if(array_diff(array_keys($request->all()), array_filter(array_keys($rules), fn ($k) => !str_contains($k, '.'))), 422);
        foreach ($validated['lines'] ?? [] as $item) {
            $allowed = str_contains($kind, '.return.') || str_ends_with($kind, 'return.v1')
                ? ['line_id', 'quantity']
                : ($kind === 'purchase.create.v1' ? ['product_id','quantity','unit_cost'] : ['product_id','quantity']);
            abort_if(array_diff(array_keys($item), $allowed), 422);
        }
        return $validated;
    }
}
