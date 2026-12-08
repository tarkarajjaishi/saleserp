<?php

namespace Modules\Restaurant\Services;

use App\Models\Product;
use Illuminate\Validation\ValidationException;

/** Validates the plain, base-unit ingredient contract supported by checkout. */
final class ModifierIngredientConfiguration
{
    public function normalize(array $configuration, string $prefix): array
    {
        // These columns predate their consumption support. Neutral placeholders
        // are harmless, but accepting an actual variant or waste factor would
        // promise a stock movement that the existing checkout cannot perform.
        foreach (['variant_list', 'wastage_percent'] as $field) {
            foreach ($this->csv($configuration[$field] ?? null, "$prefix.$field") as $value) {
                if ($value !== '' && !preg_match('/^[+-]?(?:0+(?:\.0*)?|\.0+)(?:[eE][+-]?\d+)?$/D', $value)) {
                    throw ValidationException::withMessages([
                        "$prefix.$field" => __('Modifier ingredient variants and wastage are not supported. Review the modifier configuration before using it.'),
                    ]);
                }
            }
        }

        $productIds = $this->csv($configuration['product_list'] ?? null, "$prefix.product_list");
        $quantities = $this->csv($configuration['qty_list'] ?? null, "$prefix.qty_list");
        if (count($productIds) !== count($quantities)) {
            throw ValidationException::withMessages([
                "$prefix.qty_list" => __('Every modifier ingredient must have an explicit quantity in its base unit.'),
            ]);
        }

        foreach ($productIds as $index => $id) {
            if (!ctype_digit($id) || (int) $id <= 0 || ltrim($id, '0') !== (string) (int) $id) {
                throw ValidationException::withMessages([
                    "$prefix.product_list" => __('Modifier ingredient product IDs must be positive integers.'),
                ]);
            }
            $quantity = filter_var($quantities[$index], FILTER_VALIDATE_FLOAT);
            if ($quantity === false || !is_finite($quantity) || $quantity <= 0) {
                throw ValidationException::withMessages([
                    "$prefix.qty_list" => __('Modifier ingredient quantities must be positive finite numbers in the product base unit.'),
                ]);
            }
            $productIds[$index] = (string) (int) $id;
        }

        if ($productIds) {
            $products = Product::whereIn('id', $productIds)
                ->get(['id', 'type', 'is_active', 'is_variant', 'is_batch', 'is_imei'])->keyBy('id');
            foreach ($productIds as $id) {
                $product = $products->get((int) $id);
                if (!$product || (int) $product->is_active !== 1 || $product->type !== 'standard'
                    || $product->is_variant || $product->is_batch || $product->is_imei) {
                    throw ValidationException::withMessages([
                        "$prefix.product_list" => __('Modifier ingredients must be active standard products without variants, batches or serial numbers.'),
                    ]);
                }
            }
        }

        return [
            'product_list' => $productIds ? implode(',', $productIds) : null,
            'qty_list' => $quantities ? implode(',', $quantities) : null,
            'variant_list' => null,
            'wastage_percent' => null,
        ];
    }

    private function csv(mixed $value, string $attribute): array
    {
        if ($value === null || $value === '') return [];
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw ValidationException::withMessages([
                $attribute => __('Modifier ingredient configuration must use comma-separated values.'),
            ]);
        }
        $value = trim((string) $value);
        return $value === '' ? [] : array_map('trim', explode(',', $value));
    }
}
