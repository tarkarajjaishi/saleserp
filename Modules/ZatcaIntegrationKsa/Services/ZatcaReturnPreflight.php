<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Sale;
use App\Models\Product_Sale;
use App\Models\ProductReturn;
use App\Models\Returns;
use Illuminate\Validation\ValidationException;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaEgsUnit;

class ZatcaReturnPreflight
{
    public function prepare(Sale $sale, array $data, bool $preview = false): array
    {
        if ($sale->getConnection()->transactionLevel() < 1 || $sale->getConnection()->getName() !== config('database.default')) {
            throw ValidationException::withMessages(['sale_id' => 'A fiscal return requires the original sale transaction and active tenant context.']);
        }
        if (! app(ZatcaModeService::class)->isPhase2()) {
            throw ValidationException::withMessages(['sale_id' => 'Restore Phase 2 before returning a fiscal invoice.']);
        }
        $original = ZatcaDocument::query()->where('source_type', 'sale')->where('source_id', $sale->id)
            ->whereIn('status', ['reported', 'cleared', 'accepted_with_warnings'])->latest('id')->first();
        $egs = ZatcaEgsUnit::query()->where('warehouse_id', $sale->warehouse_id)->where('is_active', true)->first();
        if (! $original || ! $egs || ! $egs->isOperational() || $original->environment !== $egs->environment) {
            throw ValidationException::withMessages(['sale_id' => 'An accepted original invoice and an active EGS in the same environment are required. No return has been saved.']);
        }
        if ($egs->environment === 'production' && ! config('zatcaintegrationksa.production_enabled')) {
            throw ValidationException::withMessages(['sale_id' => 'Production invoicing is disabled on this server.']);
        }
        // Callers already hold the sale lock. Keep source-line locks until the
        // surrounding return transaction commits, before refund or stock writes.
        $sourceLines = Product_Sale::query()->where('sale_id', $sale->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($data['product_sale_id'] ?? [] as $index => $id) {
            $line = $sourceLines->get($id);
            $qty = (float) ($data['qty'][$index] ?? 0);
            if (! $line || (int) $line->product_id !== (int) ($data['product_id'][$index] ?? 0)
                || ! is_finite($qty) || $qty <= 0 || $qty + (float) $line->return_qty > (float) $line->qty + 0.000001) {
                throw ValidationException::withMessages(['product_sale_id' => 'Return identity/quantity does not match the remaining original sale line.']);
            }
        }

        if (array_key_exists('pricing_plan', (array) $original->snapshot)) {
            return app(ZatcaAdjustedReturnWorkflow::class)->prepare($sale, $data, $preview);
        }
        $returnIds = Returns::query()->where('sale_id', $sale->id)->orderBy('id')->lockForUpdate()->pluck('id');
        $history = ProductReturn::query()->whereIn('return_id', $returnIds)->orderBy('id')->lockForUpdate()->get();
        $credited = [];
        foreach ($history as $entry) {
            if (! $entry->product_sale_id || ! $sourceLines->has($entry->product_sale_id)) {
                throw ValidationException::withMessages(['sale_id' => 'Historical returns lack a reliable original-line link. Audit that history before issuing another fiscal credit note.']);
            }
            $id = (int) $entry->product_sale_id;
            $credited[$id] ??= ['qty' => '0', 'total' => '0.00', 'tax' => '0.00'];
            foreach (['qty' => 6, 'total' => 2, 'tax' => 2] as $field => $scale) {
                if (! is_numeric($entry->{$field}) || ! is_finite((float) $entry->{$field}) || (float) $entry->{$field} < 0) {
                    throw ValidationException::withMessages(['sale_id' => 'Historical return amounts are invalid. Audit the history before another fiscal credit note.']);
                }
                $credited[$id][$field] = bcadd($credited[$id][$field], number_format((float) $entry->{$field}, $scale, '.', ''), $scale);
            }
        }

        $data = app(ZatcaReturnAmounts::class)->prepare($data, (array) $original->snapshot, $credited, $preview);
        // A partial selection must never mark unselected original lines returned.
        $selected = array_combine($data['product_sale_id'], $data['qty']);
        $data['change_sale_status'] = (int) $sourceLines->every(fn ($line) =>
            bccomp(bcadd((string) ($line->return_qty ?? 0), (string) ($selected[$line->id] ?? 0), 6), (string) $line->qty, 6) === 0);
        return $data;
    }
}
