<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read issued kitchen evidence without rewriting immutable sale snapshots. */
final class RestaurantKitchenRoutingService
{
    public function snapshot(Product $product): array
    {
        $kitchenId = (int) $product->kitchen_id > 0 ? (int) $product->kitchen_id : null;

        return [
            'kitchen_id' => $kitchenId,
            'product_name' => (string) $product->name,
            'kitchen_name' => $kitchenId ? DB::table('kitchens')->where('id', $kitchenId)->value('name') : null,
        ];
    }

    /** Explicit captured null means ready-only; it must not fall through to the catalogue. */
    public function resolve(object|array $line): array
    {
        $consumption = $this->decode($this->value($line, 'restaurant_consumption'));
        $context = $this->decode($this->value($line, 'kitchen_context'));
        $source = 'legacy_catalogue';
        $recorded = null;
        foreach (['restaurant_consumption' => $consumption, 'kitchen_context' => $context] as $name => $snapshot) {
            if (array_key_exists('kitchen_id', $snapshot)) {
                $source = $name;
                $recorded = $snapshot;
                break;
            }
        }

        $rawKitchenId = $recorded !== null
            ? $recorded['kitchen_id'] : $this->value($line, 'catalogue_kitchen_id');
        $kitchenId = $this->kitchenId($rawKitchenId);
        $requiresKitchen = $kitchenId !== null && $kitchenId > 0;
        if ($kitchenId === null || ($recorded === null && !$requiresKitchen)) {
            // There is no reliable evidence that an unknown legacy line was
            // ready-only. Keep it visible to administrators and gate service.
            $source = $recorded === null ? 'legacy_unassigned' : 'invalid_snapshot';
            $kitchenId = 0;
            $requiresKitchen = true;
        }

        $productName = $consumption['product_name'] ?? $context['product_name']
            ?? $this->value($line, 'catalogue_product_name')
            ?? ('Product #'.(int) $this->value($line, 'product_id'));
        $kitchenName = $consumption['kitchen_name'] ?? $context['kitchen_name']
            ?? ($kitchenId > 0 ? 'Kitchen #'.$kitchenId : 'Unassigned kitchen (review)');

        return [
            'kitchen_id' => $kitchenId,
            'kitchen_name' => (string) $kitchenName,
            'product_name' => (string) $productName,
            'requires_kitchen' => $requiresKitchen,
            'routing_source' => $source,
        ];
    }

    public function decorate(object $line): object
    {
        foreach ($this->resolve($line) as $key => $value) $line->{$key} = $value;
        return $line;
    }

    public function itemsForSale(int $saleId, bool $lock = false): Collection
    {
        $query = DB::table('product_sales')
            ->leftJoin('products', 'product_sales.product_id', '=', 'products.id')
            ->where('product_sales.sale_id', $saleId)
            ->whereRaw('product_sales.qty > COALESCE(product_sales.return_qty, 0)')
            ->select('product_sales.id as product_sale_id', 'product_sales.sale_id', 'product_sales.product_id',
                'product_sales.kitchen_status', 'product_sales.kitchen_context', 'product_sales.restaurant_consumption',
                'products.kitchen_id as catalogue_kitchen_id', 'products.name as catalogue_product_name');
        if ($lock) $query->lockForUpdate();

        return $query->get()->map(fn ($line) => $this->decorate($line));
    }

    public function hasUnservedItems(int $saleId, bool $lock = false): bool
    {
        return $this->itemsForSale($saleId, $lock)
            ->contains(fn ($line) => $line->requires_kitchen && (int) $line->kitchen_status < 3);
    }

    /** Every KDS surface uses saved instructions, even after modifier deletion. */
    public function withModifierLabels(Collection $lines): Collection
    {
        $ids = $lines->pluck('product_sale_id')->unique()->values();
        $modifiers = $ids->isEmpty() ? collect() : DB::table('product_sale_modifiers')
            ->whereIn('product_sale_id', $ids)->orderBy('id')
            ->get(['product_sale_id', 'modifier_name', 'qty'])->groupBy('product_sale_id');
        return $lines->map(function ($line) use ($modifiers) {
            $line = $this->decorate($line);
            $line->modifier_labels = $modifiers->get($line->product_sale_id, collect())
                ->map(fn ($modifier) => $modifier->modifier_name
                    .((float) $modifier->qty > 1 ? ' (x'.$modifier->qty.')' : ''))->implode(', ');
            return $line;
        });
    }

    private function value(object|array $line, string $key): mixed
    {
        return is_array($line) ? ($line[$key] ?? null) : ($line->{$key} ?? null);
    }

    private function decode(mixed $snapshot): array
    {
        if (is_array($snapshot)) return $snapshot;
        if (!is_string($snapshot)) return [];
        $decoded = json_decode($snapshot, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function kitchenId(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') return 0;
        if ((is_int($value) && $value > 0) || (is_string($value) && ctype_digit($value) && (int) $value > 0)) {
            return (int) $value;
        }
        return null;
    }
}
