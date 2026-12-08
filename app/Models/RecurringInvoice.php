<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringInvoice extends Model
{
    protected $fillable = ['reference_no', 'customer_id', 'warehouse_id', 'biller_id', 'currency_id', 'created_by', 'description', 'notes', 'status', 'frequency', 'interval_count', 'start_date', 'first_invoice_date', 'next_invoice_date', 'end_date', 'max_occurrences', 'generated_count', 'due_days', 'automatic', 'exchange_rate', 'exchange_rate_mode', 'estimated_amount'];

    protected $casts = ['start_date' => 'date', 'first_invoice_date' => 'date', 'next_invoice_date' => 'date', 'end_date' => 'date', 'automatic' => 'boolean'];

    public function items() { return $this->hasMany(RecurringInvoiceItem::class); }
    public function occurrences() { return $this->hasMany(RecurringInvoiceOccurrence::class); }
    public function installmentRules() { return $this->hasMany(RecurringInvoiceInstallmentRule::class)->orderBy('sequence'); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function biller() { return $this->belongsTo(Biller::class); }
    public function currency() { return $this->belongsTo(Currency::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
