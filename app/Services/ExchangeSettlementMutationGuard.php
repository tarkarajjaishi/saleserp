<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Validation\ValidationException;

class ExchangeSettlementMutationGuard
{
    public function assertIndependentPaymentMutationAllowed(Payment $payment): void
    {
        if ($payment->sale_exchange_id !== null
            || in_array($payment->paying_method, ['Exchange Refund', 'Exchange Receipt'], true)) {
            throw ValidationException::withMessages([
                'payment' => 'An exchange settlement cannot be edited, deleted, or reversed independently of its exchange.',
            ]);
        }
    }
}
