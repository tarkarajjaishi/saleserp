<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringInvoiceInstallmentRule extends Model
{
    protected $fillable = ['sequence', 'amount_type', 'amount_value', 'due_offset_months', 'due_offset_days'];

    public function recurringInvoice()
    {
        return $this->belongsTo(RecurringInvoice::class);
    }
}
