<?php

namespace Modules\Ecommerce\Services\Payments\Contracts;

use Illuminate\Http\Request;

interface WebhookPaymentProviderAdapter
{
    /**
     * Verify a provider webhook and return a normalized payment result.
     *
     * Expected keys:
     * - status: paid|failed|pending|ignored
     * - attempt: EcommercePaymentAttempt|null
     * - transaction_id, amount, currency, evidence (for paid)
     * - reason (for failed)
     */
    public function webhook(Request $request): array;
}
