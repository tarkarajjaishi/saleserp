<?php

namespace Modules\Ecommerce\Services\Payments;

use App\Services\Payment\MpesaService;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Entities\EcommercePaymentAttempt;
use Modules\Ecommerce\Services\Payments\Contracts\PaymentProviderAdapter;

class MpesaPaymentAdapter implements PaymentProviderAdapter
{
    public function __construct(
        private PaymentProviderCredentials $credentials,
        private MpesaService $mpesa
    ) {
    }

    public function provider(): string
    {
        return 'mpesa';
    }

    public function initiate(EcommercePaymentAttempt $attempt): array
    {
        // Enforces active + explicitly enabled ecommerce channel before Daraja.
        $this->credentials->get('Mpesa');
        return $this->mpesa->initiateEcommerce($attempt);
    }

    public function verify(EcommercePaymentAttempt $attempt, array $payload): array
    {
        throw ValidationException::withMessages([
            'payment' => __('db.M-Pesa payment is awaiting verified Daraja confirmation'),
        ]);
    }
}
