<?php

namespace App\Services\Domain;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Product_Warehouse;
use App\Models\Unit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Manufacturing\Entities\Production;
use RuntimeException;

class ProductionDomainService
{
    public function create(array $input, int $userId): Production
    {
        return DB::transaction(function () use ($input, $userId) {
            $data = $this->attributes($input);
            $data['reference_no'] = $input['reference_no'] ?? 'production-'.now()->format('Ymd-His-u');
            $data['user_id'] = $userId;
            $production = Production::create($data);
            // Existing SalePro workflow reserves/produces stock at creation, even while pending.
            $this->applyStock($production, $this->movementsFor($production), 1);
            $this->applyActualComponentCost($production);
            return $production->refresh();
        }, 3);
    }

    public function update(Production $production, array $input): Production
    {
        return DB::transaction(function () use ($production, $input) {
            $locked = Production::query()->lockForUpdate()->findOrFail($production->id);
            if ((int) $locked->status === 1) {
                throw new RuntimeException('Finalized production cannot be edited.');
            }
            if (abs((float) $locked->grand_total - ((float) $locked->total_cost
                + (float) $locked->production_cost + (float) $locked->shipping_cost)) > 0.0001) {
                throw ValidationException::withMessages([
                    'production_cost' => 'Historical production costs do not reconcile. Review this record before editing.',
                ]);
            }
            $newAttributes = $this->attributes(array_merge($input, [
                'created_at' => $input['created_at'] ?? $locked->created_at,
            ]));
            $stockFields = ['warehouse_id', 'product_id', 'total_qty', 'product_list', 'qty_list',
                'production_units_ids', 'wastage_percent', 'variant_list'];
            $stockChanged = false;
            foreach ($stockFields as $field) {
                if ((string) $locked->{$field} !== (string) $newAttributes[$field]) {
                    $stockChanged = true;
                    break;
                }
            }
            if ($stockChanged) {
                $this->applyStock($locked, $this->movementsFor($locked), -1);
            }
            $locked->update($newAttributes);
            if ($stockChanged) {
                $this->applyStock($locked, $this->movementsFor($locked), 1);
            }
            $this->applyActualComponentCost($locked);
            return $locked->refresh();
        }, 3);
    }

    public function delete(Production $production): void
    {
        DB::transaction(function () use ($production) {
            $locked = Production::query()->lockForUpdate()->findOrFail($production->id);
            if ((int) $locked->status === 1) {
                throw new RuntimeException('Finalized production cannot be deleted.');
            }
            $this->applyStock($locked, $this->movementsFor($locked), -1);
            $locked->delete();
        }, 3);
    }

    private function attributes(array $input): array
    {
        $finished = Product::findOrFail((int) ($input['product_id'] ?? 0));
        if ($finished->is_variant || $finished->is_batch || $finished->is_imei || $finished->type !== 'standard') {
            throw ValidationException::withMessages(['product_id' => 'Production cannot persist the finished product stock identity.']);
        }
        $products = array_values($input['product_list'] ?? []);
        $quantities = array_values($input['product_qty'] ?? []);
        $unitIds = array_values($input['production_unit_ids'] ?? []);
        $prices = array_values($input['unit_price'] ?? []);
        $wastage = array_values($input['wastage_percent'] ?? []);
        $variants = array_values($input['variant_id'] ?? []);
        if (!$products || count($products) !== count($quantities) || count($products) !== count($unitIds)
            || count($products) !== count($prices)) {
            throw ValidationException::withMessages(['product_list' => 'Each component needs a quantity, unit and unit price.']);
        }
        $status = (int) ($input['status'] ?? 0);
        if (!in_array($status, [0, 1], true) || filter_var($input['total_qty'] ?? 1, FILTER_VALIDATE_INT) === false
            || (int) ($input['total_qty'] ?? 1) <= 0
            || (float) ($input['production_cost'] ?? 0) < 0 || (float) ($input['shipping_cost'] ?? 0) < 0) {
            throw ValidationException::withMessages(['status' => 'Invalid production status, quantity or cost.']);
        }
        // Components are consumed at their carrying cost, never at a price typed
        // into the form, so finished-goods value and COGS stay correct.
        $costs = Product::whereIn('id', array_map('intval', $products))->pluck('cost', 'id');
        $prices = array_map(fn ($productId) => (string) ((float) ($costs[(int) $productId] ?? 0)), $products);
        $movements = $this->componentMovements($products, $quantities, $unitIds, $wastage, $prices, $variants);
        $this->assertFollowsRecipe($finished, $movements, (int) ($input['total_qty'] ?? 1));
        $componentCost = BigDecimal::zero();
        foreach ($movements as $movement) {
            $componentCost = $componentCost->plus($movement['extended_cost']);
        }
        $extraCost = BigDecimal::of((string) ($input['production_cost'] ?? 0));
        $shipping = BigDecimal::of((string) ($input['shipping_cost'] ?? 0));
        $attributes = [
            'warehouse_id' => (int) $input['warehouse_id'],
            'product_id' => (int) $input['product_id'],
            'item' => count($products),
            'total_qty' => (float) ($input['total_qty'] ?? 1),
            'status' => $status,
            'product_list' => implode(',', $products),
            'qty_list' => implode(',', $quantities),
            'price_list' => implode(',', $prices),
            'wastage_percent' => implode(',', array_map(fn ($i) => $wastage[$i] ?? 0, array_keys($products))),
            'production_units_ids' => implode(',', $unitIds),
            'variant_list' => implode(',', array_map(fn ($i) => $variants[$i] ?? '', array_keys($products))),
            'total_tax' => 0,
            'total_cost' => (float) (string) $componentCost,
            'production_cost' => (float) (string) $extraCost,
            'shipping_cost' => (float) (string) $shipping,
            'grand_total' => (float) (string) $componentCost->plus($extraCost)->plus($shipping),
            'note' => $input['note'] ?? null,
            'created_at' => isset($input['created_at']) ? date('Y-m-d H:i:s', strtotime($input['created_at'])) : now(),
        ];
        if (array_key_exists('document', $input)) {
            $attributes['document'] = $input['document'];
        }
        return $attributes;
    }

    /**
     * A recipe product must consume its recipe x quantity (wastage aside) unless
     * the user may override it, e.g. to record actual usage.
     */
    private function assertFollowsRecipe(Product $finished, array $movements, int $totalQty): void
    {
        if (!(int) $finished->is_recipe || trim((string) $finished->product_list) === '') {
            return;
        }
        $user = auth()->user();
        if ($user && ((int) $user->role_id <= 2 || $user->can('production-override-recipe'))) {
            return;
        }

        $recipeProducts = explode(',', (string) $finished->product_list);
        $recipeQty = explode(',', (string) $finished->qty_list);
        $recipeUnits = explode(',', (string) $finished->combo_unit_id);
        $expected = [];
        foreach ($recipeProducts as $i => $productId) {
            if ($productId === '') continue;
            $perUnit = app(RecipeDomainService::class)->convert((float) ($recipeQty[$i] ?? 0), isset($recipeUnits[$i]) && $recipeUnits[$i] !== '' ? (int) $recipeUnits[$i] : null);
            $expected[(int) $productId] = ($expected[(int) $productId] ?? 0) + $perUnit * $totalQty;
        }
        $actual = [];
        foreach ($movements as $movement) {
            $actual[$movement['product_id']] = ($actual[$movement['product_id']] ?? 0) + $movement['converted_qty'];
        }

        $mismatch = array_keys($expected) != array_keys(array_intersect_key($actual, $expected)) || count($actual) !== count($expected);
        foreach ($expected as $productId => $qty) {
            $got = $actual[$productId] ?? 0;
            if (abs($got - $qty) > max(0.0001, abs($qty) * 0.005)) {
                $mismatch = true;
            }
        }
        if ($mismatch) {
            throw ValidationException::withMessages([
                'product_qty' => 'Component quantities must match the recipe for this quantity. Ask a user with recipe override permission to record different usage.',
            ]);
        }
    }

    private function movementsFor(Production $production): array
    {
        return $this->componentMovements(
            explode(',', $production->product_list),
            explode(',', $production->qty_list),
            explode(',', $production->production_units_ids),
            explode(',', $production->wastage_percent ?? ''),
            explode(',', $production->price_list ?? ''),
            explode(',', $production->variant_list ?? '')
        );
    }

    public function componentMovements(array $products, array $quantities, array $unitIds, array $wastage, array $prices, array $variants = []): array
    {
        $result = [];
        foreach ($products as $index => $productId) {
            $unit = Unit::findOrFail($unitIds[$index]);
            $component = Product::findOrFail((int) $productId);
            if ($component->is_batch || $component->is_imei) {
                throw ValidationException::withMessages(['product_list' => 'Production cannot persist batch or serial component identity.']);
            }
            $variantId = !empty($variants[$index]) ? (int) $variants[$index] : null;
            if ((bool) $component->is_variant !== ($variantId !== null)
                || ($variantId !== null && !ProductVariant::where('product_id', $component->id)->where('variant_id', $variantId)->exists())) {
                throw ValidationException::withMessages(['variant_id' => 'Production component variant identity is invalid.']);
            }
            $allowedUnits = Unit::where('base_unit', $component->unit_id)->pluck('id')->push((int) $component->unit_id);
            if (!$allowedUnits->contains((int) $unit->id)) {
                throw ValidationException::withMessages(['production_unit_ids' => 'Production unit does not belong to the component unit family.']);
            }
            $factor = (float) $unit->operation_value;
            $quantity = (float) ($quantities[$index] ?? 0);
            $wastePercent = (float) ($wastage[$index] ?? 0);
            $price = (float) ($prices[$index] ?? -1);
            if ($quantity <= 0 || $factor <= 0 || $wastePercent < 0 || $price < 0 || !in_array($unit->operator, ['*', '/'], true)) {
                throw ValidationException::withMessages(['product_qty' => 'Invalid component quantity, conversion, wastage or price.']);
            }
            $converted = round($unit->operator === '/' ? $quantity / $factor : $quantity * $factor, 4);
            $consumed = round($converted * (1 + $wastePercent / 100), 4);
            $result[] = [
                'line_key' => (string) $index,
                'product_id' => (int) $productId,
                'variant_id' => $variantId,
                'bom_qty' => $quantity,
                'unit_id' => (int) $unit->id,
                'operator' => $unit->operator,
                'operation_value' => $factor,
                'converted_qty' => $converted,
                'wastage_percent' => $wastePercent,
                'wastage_qty' => $consumed - $converted,
                'consumed_qty' => $consumed,
                'cost_basis' => $price,
                'extended_cost' => (string) BigDecimal::of((string) $consumed)->multipliedBy((string) $price),
            ];
        }
        return $result;
    }

    private function applyStock(Production $production, array $movements, int $direction): void
    {
        $warehouseId = (int) $production->warehouse_id;
        app(\App\Services\StockIdentityService::class)->lockProducts(array_merge([$production->product_id], array_column($movements, 'product_id')));
        $this->move((int) $production->product_id, null, $warehouseId, $direction * (float) $production->total_qty);
        foreach ($movements as $movement) {
            $this->move($movement['product_id'], $movement['variant_id'], $warehouseId, -$direction * $movement['consumed_qty']);
            if ($direction > 0) {
                app(\App\Services\ImportCostAllocationService::class)->allocateInventoryConsumption(
                    'production', (int) $production->id, $movement['line_key'], $warehouseId,
                    $movement['product_id'], $movement['variant_id'], null,
                    (float) $movement['consumed_qty'], (float) $movement['cost_basis']
                );
            }
        }
        if ($direction < 0) {
            app(\App\Services\ImportCostAllocationService::class)
                ->reverseInventoryConsumption('production', (int) $production->id);
        }
    }

    private function applyActualComponentCost(Production $production): void
    {
        $service = app(\App\Services\ImportCostAllocationService::class);
        $total = BigDecimal::zero();
        foreach ($this->movementsFor($production) as $movement) {
            $summary = $service->inventoryConsumptionSummary(
                'production', (int) $production->id, $movement['line_key']
            );
            $lineCost = $summary['consumed_qty'] > 0
                ? $summary['total_cost']
                : (float) $movement['consumed_qty'] * (float) $movement['cost_basis'];
            $total = $total->plus((string) $lineCost);
        }
        $production->total_cost = (float) (string) $total;
        $production->grand_total = (float) (string) $total
            + (float) $production->production_cost + (float) $production->shipping_cost;
        $production->saveQuietly();
    }

    private function move(int $productId, ?int $variantId, int $warehouseId, float $delta): void
    {
        $product = Product::query()->lockForUpdate()->findOrFail($productId);
        if ($delta < 0 && (float) $product->qty + $delta < -0.000001) {
            throw ValidationException::withMessages(['product_qty' => 'Insufficient component or finished-product stock.']);
        }
        $product->increment('qty', $delta);
        if ($variantId) {
            $variant = ProductVariant::where('product_id', $productId)->where('variant_id', $variantId)
                ->lockForUpdate()->firstOrFail();
            if ($delta < 0 && (float) $variant->qty + $delta < -0.000001) {
                throw ValidationException::withMessages(['product_qty' => 'Insufficient variant stock.']);
            }
            $variant->increment('qty', $delta);
        }
        $stock = app(\App\Services\StockIdentityService::class)->find($productId, $warehouseId, $variantId);
        if ($stock) {
            if ($delta < 0 && (float) $stock->qty + $delta < -0.000001) {
                throw ValidationException::withMessages(['product_qty' => 'Insufficient warehouse stock.']);
            }
            $stock->increment('qty', $delta);
        } else {
            if ($delta < 0) {
                throw ValidationException::withMessages(['product_qty' => 'Component stock is unavailable in this warehouse.']);
            }
            Product_Warehouse::create([
                'product_id' => $productId, 'warehouse_id' => $warehouseId,
                'variant_id' => $variantId, 'qty' => $delta,
            ]);
        }
    }
}
