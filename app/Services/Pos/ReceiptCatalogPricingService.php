<?php

namespace App\Services\Pos;

use App\Exceptions\SaleValidationException;
use App\Models\Product;
use App\Models\Product_Warehouse;
use App\Models\ProductVariant;

/** Current regular prices for the versioned POS receipt-pricing contract. */
class ReceiptCatalogPricingService
{
    /**
     * Prices are per base unit, before promotions, customer groups or currency
     * conversion. Resolve variant identities explicitly; never guess a variant
     * or use an editable browser price as a receipt's catalog reference.
     *
     * @return array{regular_price:string, wholesale_regular_price:string}
     */
    public function prices(Product $product, ?int $productVariantId, int $warehouseId): array
    {
        $base = $this->decimal($product->price ?? 0);
        $regular = $base;
        $wholesale = is_numeric($product->wholesale_price) && (float) $product->wholesale_price > 0
            ? $this->decimal($product->wholesale_price) : $base;

        if ($product->is_diffPrice && $warehouseId > 0) {
            $warehousePrice = Product_Warehouse::where('product_id', $product->id)
                ->where('warehouse_id', $warehouseId)->value('price');
            if (is_numeric($warehousePrice) && (float) $warehousePrice > 0) {
                $regular = $this->decimal($warehousePrice);
            }
        }

        if ($product->is_variant) {
            $variant = $productVariantId !== null
                ? ProductVariant::where('product_id', $product->id)->whereKey($productVariantId)->first()
                : null;
            if (!$variant) {
                throw new SaleValidationException('Select the exact product variant before adding this item.', 'product_variant_id');
            }
            $additional = $this->decimal($variant->additional_price ?? 0, true);
            // Match the established server reconciler's variant precision.
            $regular = bcadd($regular, $additional, 4);
            $wholesale = bcadd($wholesale, $additional, 4);
        } elseif ($productVariantId !== null) {
            throw new SaleValidationException('The selected variant does not belong to this product.', 'product_variant_id');
        }

        if (bccomp($regular, '0', 10) < 0 || bccomp($wholesale, '0', 10) < 0) {
            throw new SaleValidationException('The product has an invalid regular price.', 'product_id');
        }

        return ['regular_price' => $regular, 'wholesale_regular_price' => $wholesale];
    }

    private function decimal(mixed $value, bool $allowNegative = false): string
    {
        if (!is_numeric($value) || !is_finite((float) $value)
            || (!$allowNegative && (float) $value < 0) || abs((float) $value) >= 1000000000000) {
            throw new SaleValidationException('The product has an invalid regular price.', 'product_id');
        }
        $string = (string) $value;
        if (!preg_match('/^-?\d+(?:\.\d+)?$/D', $string)) {
            $string = number_format((float) $value, 10, '.', '');
        }

        return bcadd($string, '0', 10);
    }
}
