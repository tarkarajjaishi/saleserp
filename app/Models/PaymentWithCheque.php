<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentWithCheque extends Model
{
    protected $table = 'payment_with_cheque';

    public const STATUSES = [
        'pending' => 'Pending',
        'received' => 'Received',
        'dispatched' => 'Dispatched',
        'submitted_to_bank' => 'Submitted to bank',
        'cleared' => 'Cleared from bank',
        'bounced' => 'Bounced / Returned',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = ['payment_id', 'cheque_no', 'due_date'];

    protected $casts = [
        'due_date' => 'date',
        'cleared_at' => 'datetime',
        'original_amount' => 'decimal:4',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function statusHistory()
    {
        return $this->hasMany(ChequeStatusHistory::class, 'payment_with_cheque_id')->orderByDesc('id');
    }
}
