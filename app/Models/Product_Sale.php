<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product_Sale extends Model
{

    protected $casts = ['kitchen_context' => 'array', 'restaurant_consumption' => 'array', 'receipt_pricing_snapshot' => 'array'];

    /** Snapshot both comparison prices in the sale currency and selected sale unit. */
    public static function mrpSnapshot(Product $product, $qty, $baseQty, $exchangeRate, $total, $tax, $pricingSnapshot = null, ?self $existingLine = null, bool $unitChanged = false): array
    {
        if ($existingLine !== null && $existingLine->mrp_unit_price === null) {
            return ['mrp_unit_price' => null, 'mrp_selling_unit_price' => null, 'mrp_base_unit_price' => null];
        }
        if ($existingLine === null && !$product->mrp_enabled) {
            return ['mrp_unit_price' => null, 'mrp_selling_unit_price' => null, 'mrp_base_unit_price' => null];
        }

        $mrp = $existingLine !== null ? (string) $existingLine->mrp_unit_price : null;
        $baseMrp = $existingLine !== null ? $existingLine->mrp_base_unit_price : null;
        if ($mrp === null) {
            if (!is_numeric($product->mrp_price) || (float) $product->mrp_price <= 0) {
                throw new \LogicException("Product {$product->id} has MRP enabled without a positive MRP price.");
            }
            $baseMrp = bcmul((string) $product->mrp_price, (string) $exchangeRate, 10);
        }
        if ($unitChanged && $baseMrp === null) {
            throw new \LogicException('The saved MRP line has no historical base-unit price.');
        }
        if ($mrp === null || $unitChanged) {
            $factor = bcdiv(number_format((float) $baseQty, 10, '.', ''), (string) $qty, 10);
            $mrp = bcmul((string) $baseMrp, $factor, 10);
        }
        if (is_string($pricingSnapshot)) {
            $pricingSnapshot = json_decode($pricingSnapshot, true);
        }
        if (is_array($pricingSnapshot) && ($pricingSnapshot['version'] ?? null) === 1) {
            $selling = bcsub((string) $pricingSnapshot['entered_unit_price'], (string) $pricingSnapshot['unit_discount'], 10);
        } else {
            $charged = (int) $product->tax_method === 1
                ? bcsub((string) $total, (string) $tax, 10)
                : (string) $total;
            $selling = bcdiv($charged, (string) $qty, 10);
        }

        return ['mrp_unit_price' => $mrp, 'mrp_selling_unit_price' => $selling, 'mrp_base_unit_price' => $baseMrp];
    }

    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            $sale = Sale::whereKey($line->sale_id)->lockForUpdate()->first();
            if (!$sale || $sale->pos_workflow !== 'restaurant'
                || !in_array((int) $sale->sale_status, [5, 6], true)
                || !\Illuminate\Support\Facades\Schema::hasColumn('product_sales', 'kitchen_context')) {
                return;
            }
            $line->kitchen_context = self::issuedKitchenContext($sale, Product::find($line->product_id));
        });
        static::updating(function (self $line): void {
            if ($line->isDirty('kitchen_context')) {
                throw new \LogicException('Issued kitchen context is immutable.');
            }
            if ($line->isDirty('restaurant_consumption')) {
                throw new \LogicException('Original restaurant consumption is immutable.');
            }
        });
    }

    public static function issuedKitchenContext(Sale $sale, ?Product $product = null): array
    {
        return [
            'table_id' => $sale->table_id,
            'table' => \Illuminate\Support\Facades\DB::table('tables')->where('id', $sale->table_id)->value('name'),
            'service_id' => $sale->service_id,
            'service' => \Illuminate\Support\Facades\DB::table('services')->where('id', $sale->service_id)->value('name'),
            'waiter_id' => $sale->waiter_id,
            'warehouse_id' => $sale->warehouse_id,
            'issued_at' => now()->toIso8601String(),
        ] + ($product ? app(\App\Services\RestaurantKitchenRoutingService::class)->snapshot($product) : []);
    }
	protected $table = 'product_sales';
    protected $fillable =[
        "sale_id", "product_id", "product_batch_id", "variant_id", "product_variant_id", 'imei_number', "qty", "return_qty", "sale_unit_id", "net_unit_price", "discount", "tax_rate", "tax", "total", "is_packing", "is_delivered","topping_id", "kitchen_status", "receipt_pricing_snapshot", "mrp_unit_price", "mrp_selling_unit_price", "mrp_base_unit_price"
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function modifiers()
    {
        return $this->hasMany(\Modules\Restaurant\Entities\ProductSaleModifier::class, 'product_sale_id');
    }
}
