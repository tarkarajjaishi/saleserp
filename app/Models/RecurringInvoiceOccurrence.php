<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringInvoiceOccurrence extends Model
{
    protected $fillable = ['recurring_invoice_id', 'billing_date', 'service_period_start', 'service_period_end', 'sale_id', 'generated_by', 'status', 'error'];
    protected $casts = ['billing_date' => 'date', 'service_period_start' => 'date', 'service_period_end' => 'date'];
    public function recurringInvoice() { return $this->belongsTo(RecurringInvoice::class); }
    public function sale() { return $this->belongsTo(Sale::class); }
    public function generator() { return $this->belongsTo(User::class, 'generated_by'); }
}
