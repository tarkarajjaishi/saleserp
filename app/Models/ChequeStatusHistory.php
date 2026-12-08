<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChequeStatusHistory extends Model
{
    protected $fillable = [
        'payment_with_cheque_id', 'from_status', 'to_status', 'note', 'bounce_reason', 'user_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cheque()
    {
        return $this->belongsTo(PaymentWithCheque::class, 'payment_with_cheque_id');
    }
}
