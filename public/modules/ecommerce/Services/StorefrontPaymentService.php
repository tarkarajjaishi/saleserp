<?php

namespace Modules\Ecommerce\Services;

use App\Models\Account;
use App\Models\Currency;
use App\Models\Payment;
use App\Models\Sale;
use App\Services\AccountingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Entities\EcommercePaymentAttempt;

class StorefrontPaymentService
{
    public function __construct(private AccountingService $accounting)
    {
    }
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const CREATION_READY = 'ready';
    public const CREATION_CREATING = 'creating';
    public const CREATION_CREATED = 'created';
    public const CREATION_RECOVERY = 'needs_recovery';

    /**
     * Only providers with a completed initiation and verified-completion path
     * are exposed by the storefront payment foundation.
     */
    private const CAPABILITIES = [
        'paypal' => ['label' => 'PayPal', 'initiation' => true, 'verified_completion' => true, 'currencies' => ['AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD']],
        'stripe' => ['label' => 'Stripe', 'initiation' => true, 'verified_completion' => true, 'currencies' => []],
        'razorpay' => ['label' => 'Razorpay', 'initiation' => true, 'verified_completion' => true, 'currencies' => ['INR']],
        'opay' => ['label' => 'OPay', 'initiation' => true, 'verified_completion' => true, 'currencies' => ['NGN']],
        'paymoboman' => ['label' => 'Paymob Oman', 'initiation' => true, 'verified_completion' => true, 'currencies' => ['OMR']],
        'paystack' => ['label' => 'Paystack', 'initiation' => true, 'verified_completion' => false, 'currencies' => ['GHS', 'NGN', 'USD', 'ZAR', 'KES']],
        'mollie' => ['label' => 'Mollie', 'initiation' => true, 'verified_completion' => false, 'currencies' => ['EUR']],
        'xendit' => ['label' => 'Xendit', 'initiation' => true, 'verified_completion' => false, 'currencies' => ['IDR', 'PHP']],
        'mpesa' => ['label' => 'Mpesa', 'initiation' => true, 'verified_completion' => true, 'currencies' => ['KES']],
        'mtnmomo' => ['label' => 'MtnMoMo', 'initiation' => false, 'verified_completion' => false, 'currencies' => []],
        'payhere' => ['label' => 'PayHere', 'initiation' => false, 'verified_completion' => false, 'currencies' => ['LKR']],
        'bkash' => ['label' => 'bkash', 'initiation' => false, 'verified_completion' => false, 'currencies' => ['BDT']],
        'sslcommerz' => ['label' => 'sslcommerz', 'initiation' => false, 'verified_completion' => false, 'currencies' => ['BDT']],
        'pesapal' => ['label' => 'Pesapal', 'initiation' => false, 'verified_completion' => false, 'currencies' => []],
        'moneipoint' => ['label' => 'Moneipoint', 'initiation' => false, 'verified_completion' => false, 'currencies' => ['NGN']],
    ];

    public function capabilities(): array
    {
        return self::CAPABILITIES;
    }

    public function exposedProviderNames(?string $currencyCode = null): array
    {
        $currencyCode = $currencyCode !== null ? strtoupper($currencyCode) : null;

        return collect(self::CAPABILITIES)
            ->filter(function (array $capability) use ($currencyCode) {
                if (!$capability['initiation'] || !$capability['verified_completion']) {
                    return false;
                }

                if ($currencyCode === null || empty($capability['currencies'])) {
                    return true;
                }

                return in_array($currencyCode, $capability['currencies'], true);
            })
            ->pluck('label')
            ->values()
            ->all();
    }

    public function validateProvider(string $provider, ?string $currencyCode = null): void
    {
        $key = $this->providerKey($provider);
        if ($currencyCode !== null) {
            $this->assertCurrencySupported($key, strtoupper($currencyCode));
        }
    }

    public function start(int $saleId, string $provider): EcommercePaymentAttempt
    {
        app(\App\Services\ZatcaIntegrationService::class)->assertStorefrontCheckoutAvailable();
        $key = $this->providerKey($provider);

        return DB::transaction(function () use ($saleId, $key) {
            $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
            $this->assertPayable($sale);

            $currency = Currency::findOrFail($sale->currency_id);
            $code = strtoupper((string) $currency->code);
            $this->assertCurrencySupported($key, $code);
            $idempotencyKey = "ecommerce-sale:{$sale->id}:{$key}";
            $minorUnit = $this->minorUnit($code);
            $providerAmount = bcadd((string) $sale->grand_total, '0', $minorUnit);

            if (bccomp($providerAmount, (string) $sale->grand_total, max(4, $minorUnit)) !== 0) {
                throw ValidationException::withMessages([
                    'amount' => __('db.Order amount cannot be represented in the payment currency'),
                ]);
            }

            $attempts = EcommercePaymentAttempt::query()
                ->where('sale_id', $sale->id)
                ->where('provider', $key)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $latest = $attempts->first();
            if ($latest && $latest->state !== self::FAILED) {
                return $latest;
            }

            $attemptNumber = $attempts->count() + 1;
            if ($attemptNumber > 1) {
                $idempotencyKey .= ':retry:' . $attemptNumber;
            }

            return EcommercePaymentAttempt::create([
                'idempotency_key' => $idempotencyKey,
                'public_id' => (string) Str::uuid(),
                'sale_id' => $sale->id,
                'provider' => $key,
                'expected_amount' => $providerAmount,
                'currency_id' => $currency->id,
                'currency_code' => $code,
                'exchange_rate' => (float) ($sale->exchange_rate ?: 1),
                'provider_amount' => $providerAmount,
                'minor_unit' => $minorUnit,
                'state' => self::PENDING,
            ]);
        }, 3);
    }

    public function read(string $publicId): EcommercePaymentAttempt
    {
        return EcommercePaymentAttempt::where('public_id', $publicId)->firstOrFail();
    }

    public function recordManualQrProof(int $saleId, string $proofFile): EcommercePaymentAttempt
    {
        app(\App\Services\ZatcaIntegrationService::class)->assertStorefrontCheckoutAvailable();

        return DB::transaction(function () use ($saleId, $proofFile) {
            $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
            if ($sale->payment_mode !== 'qr_code') {
                throw ValidationException::withMessages([
                    'payment_mode' => __('db.Invalid payment method'),
                ]);
            }

            $currency = Currency::findOrFail($sale->currency_id);
            $code = strtoupper((string) $currency->code);
            $minorUnit = $this->minorUnit($code);

            $attempt = EcommercePaymentAttempt::where('sale_id', $sale->id)
                ->where('provider', 'qr_code')
                ->lockForUpdate()
                ->first();

            if (!$attempt) {
                $attempt = new EcommercePaymentAttempt([
                    'idempotency_key' => "ecommerce-sale:{$sale->id}:qr_code",
                    'public_id' => (string) Str::uuid(),
                    'sale_id' => $sale->id,
                    'provider' => 'qr_code',
                ]);
            }

            $attempt->fill([
                'expected_amount' => $sale->grand_total,
                'currency_id' => $currency->id,
                'currency_code' => $code,
                'exchange_rate' => (float) ($sale->exchange_rate ?: 1),
                'provider_amount' => $sale->grand_total,
                'minor_unit' => $minorUnit,
                'state' => self::PENDING,
                'verification_data' => [
                    'payment_proof' => $proofFile,
                    'submitted_at' => now()->toIso8601String(),
                    'verified' => false,
                ],
            ]);
            $attempt->save();

            return $attempt;
        }, 3);
    }

    public function recordProviderReference(string $publicId, string $reference): EcommercePaymentAttempt
    {
        return DB::transaction(function () use ($publicId, $reference) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->state !== self::PENDING) {
                throw ValidationException::withMessages(['payment' => __('db.Payment attempt is not pending')]);
            }
            if ($attempt->provider_reference && !hash_equals($attempt->provider_reference, $reference)) {
                throw ValidationException::withMessages(['payment' => __('db.Payment provider reference cannot be changed')]);
            }
            if (!$attempt->provider_reference) {
                $attempt->update(['provider_reference' => $reference]);
            }
            return $attempt->fresh();
        }, 3);
    }

    public function reserveProviderCreation(string $publicId): EcommercePaymentAttempt
    {
        return DB::transaction(function () use ($publicId) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->state !== self::PENDING) {
                throw ValidationException::withMessages(['payment' => __('db.Payment attempt is not pending')]);
            }
            if ($attempt->creation_state === self::CREATION_CREATED) {
                return $attempt;
            }
            if (in_array($attempt->creation_state, [self::CREATION_CREATING, self::CREATION_RECOVERY], true)) {
                throw ValidationException::withMessages([
                    'payment' => __('db.Payment creation requires reconciliation; do not submit another charge'),
                ]);
            }
            $attempt->update([
                'creation_state' => self::CREATION_CREATING,
                'creation_started_at' => now(),
                'creation_recovery_reason' => null,
            ]);
            return $attempt->fresh();
        }, 3);
    }

    public function completeProviderCreation(string $publicId, string $reference, array $setup): EcommercePaymentAttempt
    {
        return DB::transaction(function () use ($publicId, $reference, $setup) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->state !== self::PENDING || $attempt->creation_state !== self::CREATION_CREATING) {
                throw ValidationException::withMessages(['payment' => __('db.Payment creation is not reserved')]);
            }
            if ($attempt->provider_reference && !hash_equals((string) $attempt->provider_reference, $reference)) {
                throw ValidationException::withMessages(['payment' => __('db.Payment provider reference cannot be changed')]);
            }
            $attempt->update([
                'provider_reference' => $reference,
                'provider_checkout_data' => Crypt::encryptString(json_encode($setup, JSON_THROW_ON_ERROR)),
                'creation_state' => self::CREATION_CREATED,
                'creation_completed_at' => now(),
                'creation_recovery_reason' => null,
            ]);
            return $attempt->fresh();
        }, 3);
    }

    public function releaseProviderCreation(string $publicId, string $reason): void
    {
        DB::transaction(function () use ($publicId, $reason) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->creation_state === self::CREATION_CREATING && !$attempt->provider_reference) {
                $attempt->update([
                    'creation_state' => self::CREATION_READY,
                    'creation_started_at' => null,
                    'creation_recovery_reason' => Str::limit($reason, 1000, ''),
                ]);
            }
        }, 3);
    }

    public function requireProviderCreationRecovery(string $publicId, string $reason): void
    {
        EcommercePaymentAttempt::where('public_id', $publicId)
            ->where('creation_state', self::CREATION_CREATING)
            ->update([
                'creation_state' => self::CREATION_RECOVERY,
                'creation_recovery_reason' => Str::limit($reason, 1000, ''),
                'updated_at' => now(),
            ]);
    }

    public function providerSetup(EcommercePaymentAttempt $attempt): ?array
    {
        if ($attempt->creation_state !== self::CREATION_CREATED || !$attempt->provider_checkout_data) {
            return null;
        }
        try {
            $decoded = json_decode(Crypt::decryptString($attempt->provider_checkout_data), true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }

    public function recoverProviderCreation(
        string $publicId,
        string $providerReference,
        string $redirectUrl,
        string $operatorNote
    ): EcommercePaymentAttempt {
        return DB::transaction(function () use ($publicId, $providerReference, $redirectUrl, $operatorNote) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->state !== self::PENDING || $attempt->creation_state !== self::CREATION_RECOVERY) {
                throw ValidationException::withMessages(['payment' => 'Only a pending creation-recovery attempt can be resumed.']);
            }
            $host = strtolower((string) parse_url($redirectUrl, PHP_URL_HOST));
            $valid = match ($attempt->provider) {
                'opay' => hash_equals('ECOM-' . str_replace('-', '', $attempt->public_id), $providerReference)
                    && ($host === 'sandboxcashier.opaycheckout.com' || str_ends_with($host, '.opaycheckout.com')),
                'paymoboman' => preg_match('/^[0-9]{1,30}$/', $providerReference) === 1
                    && $host === 'oman.paymob.com',
                default => false,
            };
            if (!$valid || !str_starts_with($redirectUrl, 'https://')) {
                throw ValidationException::withMessages(['payment' => 'Provider recovery reference or checkout URL is invalid.']);
            }
            $setup = ['provider_reference' => $providerReference, 'redirect_url' => $redirectUrl, 'recovered' => true];
            $attempt->update([
                'provider_reference' => $providerReference,
                'provider_checkout_data' => Crypt::encryptString(json_encode($setup, JSON_THROW_ON_ERROR)),
                'creation_state' => self::CREATION_CREATED,
                'creation_completed_at' => now(),
                'creation_recovery_reason' => Str::limit('Operator recovery: ' . $operatorNote, 1000, ''),
            ]);
            return $attempt->fresh();
        }, 3);
    }

    /**
     * Recover the ecommerce-side link from the durable M-Pesa reservation.
     * Daraja can confirm the STK request before the controller persists its
     * returned setup; the linked reservation is authoritative in that case.
     */
    public function recoverMpesaProviderCreation(string $publicId, string $checkoutId): EcommercePaymentAttempt
    {
        return DB::transaction(function () use ($publicId, $checkoutId) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->provider !== 'mpesa' || $attempt->state !== self::PENDING) {
                throw ValidationException::withMessages(['payment' => __('db.M-Pesa ecommerce linkage is invalid')]);
            }

            $reservation = DB::table('mpesa_payment_attempts')
                ->where('ecommerce_payment_attempt_id', $attempt->id)
                ->where('checkout_request_id', $checkoutId)
                ->lockForUpdate()
                ->first();
            if (!$reservation || str_starts_with($checkoutId, 'LOCAL-')) {
                throw ValidationException::withMessages(['payment' => __('db.M-Pesa ecommerce linkage is invalid')]);
            }

            if ($attempt->creation_state === self::CREATION_CREATED) {
                if (!hash_equals((string) $attempt->provider_reference, $checkoutId)) {
                    throw ValidationException::withMessages(['payment' => __('db.Payment provider reference cannot be changed')]);
                }
                return $attempt;
            }
            if (!in_array($attempt->creation_state, [self::CREATION_CREATING, self::CREATION_RECOVERY], true)) {
                throw ValidationException::withMessages(['payment' => __('db.Payment creation is not reserved')]);
            }

            $setup = [
                'provider_reference' => $checkoutId,
                'CheckoutRequestID' => $checkoutId,
                'status_url' => route('ecommerce.payment.status', [
                    'provider' => 'mpesa', 'attempt' => $attempt->public_id,
                ]),
                'message' => __('db.STK Push sent; approve it once and wait for confirmation'),
                'recovered' => true,
            ];
            $attempt->update([
                'provider_reference' => $checkoutId,
                'provider_checkout_data' => Crypt::encryptString(json_encode($setup, JSON_THROW_ON_ERROR)),
                'creation_state' => self::CREATION_CREATED,
                'creation_completed_at' => now(),
                'creation_recovery_reason' => 'Recovered from the linked durable M-Pesa reservation.',
            ]);

            return $attempt->fresh();
        }, 3);
    }

    public function abandonProviderCreation(string $publicId, string $operatorNote): EcommercePaymentAttempt
    {
        return DB::transaction(function () use ($publicId, $operatorNote) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->state !== self::PENDING || $attempt->creation_state !== self::CREATION_RECOVERY) {
                throw ValidationException::withMessages(['payment' => 'Only a pending creation-recovery attempt can be abandoned.']);
            }
            $attempt->update([
                'state' => self::FAILED,
                'failure_reason' => Str::limit('Provider confirmed absent; operator abandoned reservation: ' . $operatorNote, 1000, ''),
                'failed_at' => now(),
            ]);
            return $attempt->fresh();
        }, 3);
    }

    public function completeVerified(
        string $publicId,
        string $providerTransactionId,
        string|int|float $verifiedAmount,
        string $verifiedCurrency,
        array $verificationData
    ): EcommercePaymentAttempt {
        if (($verificationData['verified'] ?? false) !== true) {
            throw ValidationException::withMessages(['payment' => __('db.Provider verification is required')]);
        }

        return DB::transaction(function () use (
            $publicId, $providerTransactionId, $verifiedAmount, $verifiedCurrency, $verificationData
        ) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->first();
            if (!$attempt) {
                // New storefront checkout is forbidden in Phase 2, while a
                // callback for an already-reserved pre-existing attempt must
                // remain completable after a configuration change.
                app(\App\Services\ZatcaIntegrationService::class)->assertStorefrontCheckoutAvailable();
                throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)
                    ->setModel(EcommercePaymentAttempt::class, [$publicId]);
            }
            $sale = Sale::whereKey($attempt->sale_id)->lockForUpdate()->firstOrFail();

            if ($attempt->state === self::PAID) {
                if (hash_equals((string) $attempt->provider_transaction_id, $providerTransactionId)) {
                    return $attempt;
                }
                throw ValidationException::withMessages(['payment' => __('db.Payment attempt is already complete')]);
            }
            if ($attempt->state !== self::PENDING) {
                throw ValidationException::withMessages(['payment' => __('db.Payment attempt is not pending')]);
            }
            $this->assertPayable($sale);
            if (!is_numeric($verifiedAmount)
                || bccomp((string) $verifiedAmount, (string) $attempt->provider_amount, (int) $attempt->minor_unit) !== 0) {
                throw ValidationException::withMessages(['amount' => __('db.Payment amount does not match order')]);
            }
            if (strtoupper($verifiedCurrency) !== $attempt->currency_code) {
                throw ValidationException::withMessages(['currency' => __('db.Payment currency does not match order')]);
            }

            $account = Account::where('is_default', 1)->firstOrFail();
            $payment = Payment::create([
                'payment_reference' => 'ecom-pay-' . $attempt->public_id,
                'user_id' => $sale->user_id,
                'sale_id' => $sale->id,
                'account_id' => $account->id,
                'amount' => $attempt->expected_amount,
                'currency_id' => $attempt->currency_id,
                'exchange_rate' => $attempt->exchange_rate,
                'change' => 0,
                'paying_method' => self::CAPABILITIES[$attempt->provider]['label'],
            ]);

            $accountingResult = $this->accounting->recordPayment($payment, 'ecommerce_payment_created');
            if (!$accountingResult->success) {
                throw ValidationException::withMessages([
                    'accounting' => $accountingResult->error ?: __('db.Accounting posting failed'),
                ]);
            }

            $attempt->update([
                'payment_id' => $payment->id,
                'provider_transaction_id' => $providerTransactionId,
                'state' => self::PAID,
                'verification_data' => $verificationData,
                'verified_at' => now(),
            ]);
            $sale->update(['paid_amount' => $attempt->expected_amount, 'payment_status' => 4]);

            return $attempt->fresh();
        }, 3);
    }

    public function fail(string $publicId, string $reason): EcommercePaymentAttempt
    {
        return DB::transaction(function () use ($publicId, $reason) {
            $attempt = EcommercePaymentAttempt::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($attempt->state === self::PAID) {
                throw ValidationException::withMessages(['payment' => __('db.Paid payment cannot be failed')]);
            }
            if ($attempt->state === self::PENDING) {
                $attempt->update([
                    'state' => self::FAILED,
                    'failure_reason' => Str::limit($reason, 1000, ''),
                    'failed_at' => now(),
                ]);
            }
            return $attempt->fresh();
        }, 3);
    }

    public function clearCartAfterVerifiedBrowserReturn(string $publicId): bool
    {
        $attempt = $this->read($publicId);
        if ($attempt->state !== self::PAID || (int) session('ecommerce_payment_sale_id') !== (int) $attempt->sale_id) {
            return false;
        }
        session()->forget(['cart', 'total_qty', 'subTotal', 'ecommerce_payment_attempt', 'ecommerce_payment_sale_id']);
        return true;
    }

    private function providerKey(string $provider): string
    {
        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', $provider));
        if (!isset(self::CAPABILITIES[$key]) || !self::CAPABILITIES[$key]['initiation']) {
            throw ValidationException::withMessages(['payment_mode' => __('db.Payment provider is unavailable')]);
        }
        return $key;
    }

    private function assertCurrencySupported(string $provider, string $currency): void
    {
        $supported = self::CAPABILITIES[$provider]['currencies'];
        if ($supported && !in_array($currency, $supported, true)) {
            throw ValidationException::withMessages(['payment_mode' => __('db.Payment provider does not support order currency')]);
        }
    }

    private function assertPayable(Sale $sale): void
    {
        if ($sale->sale_type !== 'online' || (int) $sale->sale_status === 3 ||
            (int) $sale->payment_status === 4 || (float) $sale->paid_amount > 0 ||
            (float) $sale->grand_total <= 0) {
            throw ValidationException::withMessages(['payment' => __('db.Order is not payable')]);
        }
    }

    private function minorUnit(string $currency): int
    {
        if (in_array($currency, ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true)) {
            return 0;
        }
        if (in_array($currency, ['BHD', 'JOD', 'KWD', 'OMR', 'TND'], true)) {
            return 3;
        }
        return 2;
    }
}
