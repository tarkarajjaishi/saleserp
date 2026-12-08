<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Product_Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Product rows serialize creation of stock tuples, including tuples not yet present. */
class StockIdentityService
{
    public function lockProducts(iterable $ids): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Stock identity locks require a transaction.');
        }
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $locked = Product::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        if ($locked->count() !== $ids->count()) {
            throw ValidationException::withMessages(['product_id' => 'Stock identity requires an existing product.']);
        }
    }

    public function query(int $productId, int $warehouseId, ?int $variantId = null, ?int $batchId = null): Builder
    {
        return Product_Warehouse::where('product_id', $productId)->where('warehouse_id', $warehouseId)
            ->where('variant_id', $variantId)->where('product_batch_id', $batchId);
    }

    public function find(int $productId, int $warehouseId, ?int $variantId = null, ?int $batchId = null): ?Product_Warehouse
    {
        $this->lockProducts([$productId]);
        $rows = $this->query($productId, $warehouseId, $variantId, $batchId)->orderBy('id')->lockForUpdate()->get();
        if ($rows->count() > 1) {
            throw ValidationException::withMessages(['stock' => 'Warehouse stock identity is ambiguous; historical normalization requires a separate review.']);
        }
        return $rows->first();
    }

    /** Initialization never overwrites existing quantities, prices or serial ownership. */
    public function initialize(array $identity, array $defaults = []): Product_Warehouse
    {
        return DB::transaction(function () use ($identity, $defaults) {
            $defaults += array_intersect_key($identity, array_flip(['qty', 'price', 'imei_number']));
            $productId = (int) $identity['product_id'];
            $warehouseId = (int) $identity['warehouse_id'];
            $variantId = isset($identity['variant_id']) ? (int) $identity['variant_id'] : null;
            $batchId = isset($identity['product_batch_id']) ? (int) $identity['product_batch_id'] : null;
            return $this->find($productId, $warehouseId, $variantId, $batchId)
                ?? Product_Warehouse::create([
                    'product_id' => $productId, 'warehouse_id' => $warehouseId,
                    'variant_id' => $variantId, 'product_batch_id' => $batchId,
                ] + $defaults + ['qty' => 0]);
        });
    }

    /** Last line of defense for model writers that have not acquired a tuple yet. */
    public function assertInsertOrMove(Product_Warehouse $stock): void
    {
        $this->lockProducts(array_filter([$stock->getRawOriginal('product_id'), $stock->product_id]));
        $query = $this->query((int) $stock->product_id, (int) $stock->warehouse_id,
            $stock->variant_id === null ? null : (int) $stock->variant_id,
            $stock->product_batch_id === null ? null : (int) $stock->product_batch_id);
        if ($stock->exists) $query->whereKeyNot($stock->getKey());
        if ($query->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['stock' => 'Warehouse stock identity already exists. Retry the operation using its existing stock row.']);
        }
    }
}
