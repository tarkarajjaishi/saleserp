<?php

namespace App\Services;

use App\Models\ProductExchange;
use App\Models\Product_Sale;
use App\Models\Unit;

class SaleReturnQuantityService
{
    /** Exchange rows persist base quantities; return rows use the original sale unit. */
    public function exchangedQuantity(Product_Sale $line): float
    {
        $baseQuantity = (float) ProductExchange::where('source_product_sale_id', $line->id)
            ->where('type', 'returned')->sum('qty');
        $unit = Unit::find($line->sale_unit_id);
        if ($unit && (float) $unit->operation_value > 0) {
            return $unit->operator === '*'
                ? $baseQuantity / (float) $unit->operation_value
                : $baseQuantity * (float) $unit->operation_value;
        }
        return $baseQuantity;
    }
}
