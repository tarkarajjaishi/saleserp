<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringInvoiceItem extends Model
{
    protected $fillable = ['recurring_invoice_id', 'product_id', 'quantity', 'unit_price', 'discount'];
    public function product() { return $this->belongsTo(Product::class); }
}
