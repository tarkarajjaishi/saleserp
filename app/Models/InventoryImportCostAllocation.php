<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryImportCostAllocation extends Model
{
    protected $fillable = [
        'source_type',
        'source_id',
        'source_line_key',
        'import_stock_layer_id',
        'warehouse_id',
        'product_id',
        'variant_id',
        'product_batch_id',
        'consumed_qty',
        'allocated_qty',
        'unit_cost',
        'total_cost',
        'goods_cost',
        'landed_cost',
    ];

    protected $casts = [
        'consumed_qty' => 'decimal:4',
        'allocated_qty' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'total_cost' => 'decimal:4',
        'goods_cost' => 'decimal:4',
        'landed_cost' => 'decimal:4',
    ];

    public function importStockLayer()
    {
        return $this->belongsTo(ImportStockLayer::class, 'import_stock_layer_id');
    }
}
