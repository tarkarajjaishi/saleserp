<?php

namespace Modules\Ecommerce\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Services\Payments\Contracts\WebhookPaymentProviderAdapter;
use Modules\Ecommerce\Services\Payments\PaymentProviderRegistry;
use Modules\Ecommerce\Services\Payments\ProviderCreationException;
use Modules\Ecommerce\Services\StorefrontPaymentService;

class PaymentController extends Controller
{
    public function initiate(
        string $provider,
        PaymentProviderRegistry $registry,
        StorefrontPaymentService $payments
    ) {
        $attempt = $this->attempt($provider, $payments);

        if ($attempt->provider_reference && $attempt->creation_state !== StorefrontPaymentService::CREATION_CREATED) {
            throw ValidationException::withMessages([
                'payment' => __('db.Payment creation requires reconciliation; do not submit another charge'),
            ]);
        }
        if ($attempt->creation_state === StorefrontPaymentService::CREATION_CREATED) {
            $resume = $payments->providerSetup($attempt);
            if ($resume && ($resume['provider_reference'] ?? null) === $attempt->provider_reference) {
                return response()->json($resume);
            }
            throw ValidationException::withMessages(['payment' => __('db.Payment checkout recovery data is unavailable')]);
        }

        $attempt = $payments->reserveProviderCreation($attempt->public_id);
        try {
            $result = $registry->adapter($attempt->provider)->initiate($attempt);
        } catch (ProviderCreationException $exception) {
            if ($exception->outcomeUnknown) {
                $payments->requireProviderCreationRecovery($attempt->public_id, $exception->getMessage());
            } else {
                $payments->releaseProviderCreation($attempt->public_id, $exception->getMessage());
            }
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        } catch (ValidationException $exception) {
            $payments->releaseProviderCreation($attempt->public_id, $exception->getMessage());
            throw $exception;
        } catch (\Throwable $exception) {
            $payments->requireProviderCreationRecovery($attempt->public_id, $exception->getMessage());
            throw ValidationException::withMessages([
                'payment' => __('db.Payment creation requires reconciliation; do not submit another charge'),
            ]);
        }

        try {
            $payments->completeProviderCreation($attempt->public_id, $result['provider_reference'], $result);
        } catch (\Throwable $exception) {
            // The provider accepted the create. The already-committed reservation
            // prevents another create call even when response persistence fails.
            $payments->requireProviderCreationRecovery($attempt->public_id, $exception->getMessage());
            throw ValidationException::withMessages([
                'payment' => __('db.Payment creation requires reconciliation; do not submit another charge'),
            ]);
        }

        // Keep a session copy for compatibility; the encrypted database copy
        // is authoritative for crash/restart recovery.
        if (!empty($result['redirect_url'])) {
            session(['ecommerce_payment_provider_setup.' . $attempt->public_id => $result]);
        }

        return response()->json($result);
    }

    public function complete(
        Request $request,
        string $provider,
        PaymentProviderRegistry $registry,
        StorefrontPaymentService $payments
    ) {
        $attempt = $this->attempt($provider, $payments);
        $verified = $registry->adapter($attempt->provider)->verify($attempt, $request->all());
        $completed = $payments->completeVerified(
            $attempt->public_id,
            $verified['transaction_id'],
            $verified['amount'],
            $verified['currency'],
            $verified['evidence']
        );
        $payments->clearCartAfterVerifiedBrowserReturn($completed->public_id);
        session()->forget('ecommerce_payment_provider_setup.' . $completed->public_id);

        return response()->json([
            'success' => true,
            'redirect' => $this->successUrl($completed),
        ]);
    }

    /**
     * Server-to-server endpoint for hosted checkout providers. Browser return
     * parameters never reach this settlement path.
     */
    public function webhook(
        Request $request,
        string $provider,
        PaymentProviderRegistry $registry,
        StorefrontPaymentService $payments
    ) {
        $adapter = $registry->adapter($provider);
        if (!$adapter instanceof WebhookPaymentProviderAdapter) {
            abort(404);
        }

        $result = $adapter->webhook($request);
        $status = $result['status'] ?? 'ignored';
        $attempt = $result['attempt'] ?? null;

        if ($status === 'paid' && $attempt) {
            $payments->completeVerified(
                $attempt->public_id,
                (string) $result['transaction_id'],
                (float) $result['amount'],
                (string) $result['currency'],
                (array) $result['evidence']
            );
        } elseif ($status === 'failed' && $attempt && $attempt->state === StorefrontPaymentService::PENDING) {
            $payments->fail($attempt->public_id, (string) ($result['reason'] ?? 'Provider reported payment failure.'));
        }

        return response()->json(['status' => 'received']);
    }

    /**
     * Hosted checkout browser return. It is intentionally read-only: payment
     * settlement can only come from a verified server callback/status check.
     */
    public function hostedReturn(
        Request $request,
        string $provider,
        string $attempt,
        StorefrontPaymentService $payments,
        PaymentProviderRegistry $registry
    ) {
        $paymentAttempt = $payments->read($attempt);
        abort_unless($paymentAttempt->provider === strtolower($provider), 404);

        // OPay explicitly provides a signed server-side status inquiry. On the
        // browser return, use it once as a recovery path in case the callback
        // is delayed. Paymob Oman remains webhook-authoritative as required by
        // its transaction callback guidance.
        if (
            $paymentAttempt->state === StorefrontPaymentService::PENDING
            && $paymentAttempt->provider === 'opay'
            && !$request->boolean('cancelled')
        ) {
            try {
                $verified = $registry->adapter('opay')->verify($paymentAttempt, []);
                $paymentAttempt = $payments->completeVerified(
                    $paymentAttempt->public_id,
                    $verified['transaction_id'],
                    $verified['amount'],
                    $verified['currency'],
                    $verified['evidence']
                );
            } catch (ValidationException $exception) {
                // A pending/failed provider status must not be inferred from
                // browser parameters. The callback/status path will settle it.
            }
        }

        if ($paymentAttempt->state === StorefrontPaymentService::PAID) {
            $payments->clearCartAfterVerifiedBrowserReturn($paymentAttempt->public_id);
            session()->forget('ecommerce_payment_provider_setup.' . $paymentAttempt->public_id);
            return redirect()->to($this->successUrl($paymentAttempt));
        }

        return view('ecommerce::frontend.payment-pending', [
            'attempt' => $paymentAttempt,
            'cancelled' => $request->boolean('cancelled'),
            'statusUrl' => route('ecommerce.payment.status', [
                'provider' => $paymentAttempt->provider,
                'attempt' => $paymentAttempt->public_id,
            ]),
        ]);
    }

    public function status(
        string $provider,
        string $attempt,
        StorefrontPaymentService $payments
    ) {
        $paymentAttempt = $payments->read($attempt);
        abort_unless($paymentAttempt->provider === strtolower($provider), 404);

        $sessionSaleId = (int) session('ecommerce_payment_sale_id');
        if ($sessionSaleId && $sessionSaleId !== (int) $paymentAttempt->sale_id) {
            abort(403);
        }

        $payload = ['state' => $paymentAttempt->state];
        if ($paymentAttempt->state === StorefrontPaymentService::PAID) {
            $payments->clearCartAfterVerifiedBrowserReturn($paymentAttempt->public_id);
            session()->forget('ecommerce_payment_provider_setup.' . $paymentAttempt->public_id);
            $payload['redirect'] = $this->successUrl($paymentAttempt);
        }

        return response()->json($payload);
    }

    public function retry(
        string $provider,
        PaymentProviderRegistry $registry,
        StorefrontPaymentService $payments
    ) {
        $attempt = $this->attempt($provider, $payments);
        if ($attempt->state !== StorefrontPaymentService::FAILED) {
            throw ValidationException::withMessages(['payment' => __('db.Only failed payments can be retried')]);
        }

        // Ensure the provider still has a certified adapter before creating the
        // next attempt for the same already-created ecommerce order.
        $registry->adapter($attempt->provider);
        $newAttempt = $payments->start($attempt->sale_id, $attempt->provider);
        session([
            'ecommerce_payment_attempt' => $newAttempt->public_id,
            'ecommerce_payment_sale_id' => $newAttempt->sale_id,
        ]);
        session()->forget('ecommerce_payment_provider_setup.' . $attempt->public_id);

        return redirect()->route('online.payment');
    }

    private function attempt(string $provider, StorefrontPaymentService $payments)
    {
        $publicId = (string) session('ecommerce_payment_attempt');
        abort_if($publicId === '', 404);
        $attempt = $payments->read($publicId);
        abort_unless((int) session('ecommerce_payment_sale_id') === (int) $attempt->sale_id, 403);
        abort_unless($attempt->provider === strtolower($provider), 404);
        return $attempt;
    }

    private function successUrl($attempt): string
    {
        $sale = \App\Models\Sale::findOrFail($attempt->sale_id);
        return route('order.success', $sale->reference_no);
    }
}
