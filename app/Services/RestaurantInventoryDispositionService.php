<?php

namespace App\Services;

use App\Models\{Product, Product_Sale, ProductReturn, ProductVariant, ProductBatch, Sale};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\ValidationException;

/** Restaurant policy over existing stock identities, cost layers and return posting. */
class RestaurantInventoryDispositionService
{
    public const COST_SOURCE = 'restaurant_ingredient';

    public function isRestaurant(Sale $sale): bool
    {
        if ($sale->pos_workflow !== null && $sale->pos_workflow !== '') return $sale->pos_workflow === 'restaurant';
        // Older tickets can predate pos_workflow. Use persisted transaction
        // evidence, never today's warehouse type or recipe to reclassify Retail.
        return (bool) ($sale->table_id || $sale->service_id)
            || in_array((int) $sale->sale_status, [5, 6, 7], true)
            || (\Illuminate\Support\Facades\Schema::hasColumn('product_sales', 'kitchen_status')
                && Product_Sale::where('sale_id', $sale->id)->where('kitchen_status', '>', 0)->exists());
    }

    public function capture(Sale $sale, Product_Sale $line, array $resolved): void
    {
        if (!$this->isRestaurant($sale)) return;
        $this->transaction();
        if ($line->fresh()->restaurant_consumption !== null) return;
        $product = $resolved['product'];
        $components = [];
        $add = function ($p, $variant, $batch, float $quantity, bool $main) use (&$components) {
            if ($quantity <= 0 || in_array($p->type, ['digital', 'service'], true)) return;
            $components[] = ['product_id' => (int) $p->id, 'variant_id' => $variant ? (int) $variant : null,
                'product_batch_id' => $batch ? (int) $batch : null, 'quantity' => $quantity,
                'unit_cost' => (float) $p->cost, 'main' => $main];
        };
        if ($product->type === 'combo') {
            foreach ($resolved['combo_children'] as $child) $add($child['child_product'], $child['child_variant']?->variant_id, null, (float) $child['deduct_qty'], false);
        } else {
            $add($product, $line->variant_id, $line->product_batch_id, (float) $resolved['deduct_qty'], true);
        }
        foreach ($resolved['resolved_modifiers'] as $modifier) {
            $quantities = explode(',', (string) $modifier['qty_list']);
            foreach (array_filter(explode(',', (string) $modifier['product_list'])) as $i => $id) {
                $add(Product::findOrFail((int) $id), null, null,
                    (float) ($quantities[$i] ?? 1) * (float) ($modifier['qty'] ?? 1) * (float) $line->qty, false);
            }
        }
        foreach ($components as $i => &$component) {
            if ($component['main']) {
                $allocations = \App\Models\SaleImportCostAllocation::where('product_sale_id', $line->id)->get();
                $component['cost'] = ['total_cost' => round((float) $allocations->sum('total_cost')
                    + max(0, $component['quantity'] - (float) $allocations->sum('allocated_qty')) * $component['unit_cost'], 4)];
            }
            if (!$component['main']) {
                $component['cost_key'] = (string) $i;
                $component['cost'] = app(ImportCostAllocationService::class)->allocateInventoryConsumption(
                    self::COST_SOURCE, $line->id, (string) $i, $sale->warehouse_id,
                    $component['product_id'], $component['variant_id'], $component['product_batch_id'],
                    $component['quantity'], $component['unit_cost']);
            }
        }
        unset($component);
        $routing = app(RestaurantKitchenRoutingService::class)->snapshot($product);
        $snapshot = ['version' => 1, 'warehouse_id' => (int) $sale->warehouse_id, 'quantity' => (float) $line->qty,
            'sale_unit_id' => (int) $line->sale_unit_id, 'kitchen_id' => $routing['kitchen_id'],
            'product_name' => $routing['product_name'], 'kitchen_name' => $routing['kitchen_name'],
            'requires_preparation' => (bool) $product->kitchen_id || $product->type === 'combo' || !empty($resolved['resolved_modifiers']),
            'tracked_preparation' => in_array((int) $sale->sale_status, [5, 6], true),
            'deducted' => true, 'components' => $components, 'issued_at' => now()->toIso8601String()];
        DB::table('product_sales')->where('id', $line->id)->whereNull('restaurant_consumption')
            ->update(['restaurant_consumption' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
        $line->refresh();
    }

    public function plan(Product_Sale $line, float $qty, bool $packagedConfirmed = false): ?array
    {
        $this->transaction();
        $sale = Sale::whereKey($line->sale_id)->lockForUpdate()->firstOrFail();
        if (!$this->isRestaurant($sale)) return null;
        // Serialized packaged merchandise retains its established IMEI lifecycle.
        if (Product::whereKey($line->product_id)->value('is_imei')) return null;
        $line->refresh();
        $snapshot = $line->restaurant_consumption;
        $state = (int) $line->kitchen_status;
        if ($packagedConfirmed) {
            abort_unless(Auth::user()?->can('returns-add') || Auth::user()?->can('returns-edit'), 403);
            // Served (3) alone is not preparation evidence for explicitly
            // confirmed packaged goods; preparing/ready (1/2) cannot be overridden.
            if (!$snapshot || !$snapshot['deducted'] || $snapshot['requires_preparation'] || in_array($state, [1, 2], true)) {
                throw ValidationException::withMessages(['restockable_product_sale_ids' => 'Only an evidenced, unrouted packaged item can be confirmed as restockable. Prepared food cannot be overridden.']);
            }
        }
        $mode = 'unknown_consumed';
        if ($snapshot && $snapshot['deducted']) {
            if ($packagedConfirmed) $mode = 'restockable';
            elseif ($state > 0) $mode = 'prepared_consumed';
            elseif ($snapshot['tracked_preparation'] && $snapshot['kitchen_id']) $mode = 'cancelled_unprepared';
        } elseif ($state > 0) $mode = 'prepared_consumed';
        // Historical missing evidence permits financial credit, never guessed stock.
        return ['version' => 1, 'mode' => $mode, 'quantity' => $qty, 'kitchen_status' => $state, 'packaged_confirmed' => $packagedConfirmed,
            'snapshot' => $snapshot, 'actor_id' => Auth::id(), 'recorded_at' => now()->toIso8601String()];
    }

    public function apply(ProductReturn $returned, array $plan): void
    {
        $this->transaction();
        if ($returned->inventory_disposition !== null) throw new \LogicException('Return disposition already applied.');
        if ($this->restores($plan)) {
            $this->stock($plan, 1);
            foreach ($plan['snapshot']['components'] as $i => $component) {
                if (!$component['main']) {
                    $plan['component_reversals'][$i] = app(ImportCostAllocationService::class)->reverseInventoryConsumptionWithEvidence(
                        self::COST_SOURCE, (int) $returned->product_sale_id, $component['cost_key'],
                        $component['quantity'] * $plan['quantity'] / $plan['snapshot']['quantity']);
                }
            }
        }
        $returned->inventory_disposition = $plan;
        $returned->save();
        $this->audit($returned, 'return_created', $plan);
    }

    public function reverse(ProductReturn $returned): bool
    {
        $plan = $returned->inventory_disposition;
        if (!$plan) {
            if (Product::whereKey($returned->product_id)->value('is_imei')) return false;
            $sale = $returned->product_sale_id ? Sale::find(Product_Sale::whereKey($returned->product_sale_id)->value('sale_id')) : null;
            if ($sale && $this->isRestaurant($sale)) {
                throw ValidationException::withMessages(['return' => 'Historical restaurant return disposition is unknown; reconcile it before editing or deleting.']);
            }
            return false;
        }
        $this->transaction();
        if ($this->restores($plan)) {
            $source = Product_Sale::whereKey($returned->product_sale_id)->lockForUpdate()->firstOrFail();
            if ((int) $source->kitchen_status > 0 && $plan['mode'] === 'cancelled_unprepared') {
                throw ValidationException::withMessages(['return' => 'Preparation has started; an unprepared cancellation cannot be reopened automatically.']);
            }
            $this->stock($plan, -1);
            foreach ($plan['component_reversals'] ?? [] as $slices) app(ImportCostAllocationService::class)->undoInventoryConsumptionReversal($slices);
        }
        $this->audit($returned, 'return_reversed', $plan);
        // Controller may reuse this row during an edit, in this same transaction.
        $returned->inventory_disposition = null;
        $returned->save();
        return true;
    }

    public function restores(array $plan): bool
    {
        return in_array($plan['mode'], ['restockable', 'cancelled_unprepared'], true);
    }

    public function reverseAndRemove(ProductReturn $returned): bool
    {
        if (!$this->reverse($returned)) return false;
        $source = Product_Sale::whereKey($returned->product_sale_id)->lockForUpdate()->firstOrFail();
        if ((float) $source->return_qty + 0.000001 < (float) $returned->qty) throw ValidationException::withMessages(['return' => 'Returned quantity is inconsistent.']);
        $source->decrement('return_qty', (float) $returned->qty);
        $returned->delete();
        return true;
    }

    private function stock(array $plan, int $direction): void
    {
        $snapshot = $plan['snapshot'];
        app(StockIdentityService::class)->lockProducts(array_column($snapshot['components'], 'product_id'));
        foreach ($snapshot['components'] as $component) {
            $qty = $component['quantity'] * $plan['quantity'] / $snapshot['quantity'];
            $product = Product::whereKey($component['product_id'])->lockForUpdate()->firstOrFail();
            $variant = $component['variant_id'] ? ProductVariant::where('product_id', $product->id)->where('variant_id', $component['variant_id'])->lockForUpdate()->firstOrFail() : null;
            $batch = $component['product_batch_id'] ? ProductBatch::where('product_id', $product->id)->whereKey($component['product_batch_id'])->lockForUpdate()->firstOrFail() : null;
            $warehouse = app(StockIdentityService::class)->initialize(['product_id' => $product->id,
                'warehouse_id' => $snapshot['warehouse_id'], 'variant_id' => $component['variant_id'], 'product_batch_id' => $component['product_batch_id']]);
            foreach ([$product, $variant, $batch, $warehouse] as $model) {
                if (!$model) continue;
                if ($direction < 0 && (float) $model->qty + 0.000001 < $qty) throw ValidationException::withMessages(['return' => 'Restored stock has been consumed; return reversal would make stock negative.']);
                $model->increment('qty', $direction * $qty);
            }
        }
    }

    private function audit(ProductReturn $returned, string $event, array $plan): void
    {
        DB::table('restaurant_inventory_dispositions')->insert(['sale_id' => Product_Sale::whereKey($returned->product_sale_id)->value('sale_id'),
            'product_sale_id' => $returned->product_sale_id, 'return_id' => $returned->return_id,
            'product_return_id' => $returned->id, 'actor_id' => Auth::id(), 'event' => $event,
            'evidence' => json_encode($plan, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    private function transaction(): void
    {
        if (!DB::transactionLevel()) throw new \LogicException('Restaurant disposition requires the mutation transaction.');
    }
}
