<?php

namespace App\Services\Payment;

use App\Models\ExternalService;
use App\Models\PosPaymentAttempt;
use App\Models\PosSetting;
use App\Http\Controllers\SaleController;
use App\Services\Domain\SaleDomainService;
use App\Services\Domain\ReceiptPricingSnapshotService;
use App\Services\Domain\TaxCalculationService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One durable POS attempt for each externally initiated provider payment. */
final class PosGatewayCheckoutService
{
    public function __construct(private PosGatewayProvider $provider) {}

    public function start(Request $request, string $gateway): JsonResponse
    {
        abort_unless(PosGatewayCatalog::label($gateway) && !in_array($gateway, ['razorpay', 'mpesa'], true), 404);
        $data = $request->validate([
            'checkout' => ['required', 'array'],
            'checkout.customer_id' => ['required', 'integer'],
            'checkout.warehouse_id' => ['required', 'integer'],
            'checkout.currency_id' => ['required', 'integer'],
            'checkout.grand_total' => ['required', 'numeric', 'gt:0'],
            'checkout.paid_amount' => ['required', 'array', 'size:1'],
            'checkout.paid_amount.0' => ['required', 'numeric', 'gt:0'],
            'checkout.paid_by_id' => ['required', 'array', 'size:1'],
            'customer_email' => ['nullable', 'email', 'max:191'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
        ]);
        $checkout = $data['checkout'];
        abort_unless($request->user()->is_active && !$request->user()->is_deleted
            && $request->user()->can('sales-add'), 403);
        app(WarehouseAccessService::class)->authorizeWarehouse((int) $checkout['warehouse_id'], $request->user());
        abort_unless(in_array((int) ($checkout['sale_status'] ?? 1), [1, 5], true)
            && !empty($checkout['product_id']) && is_array($checkout['product_id']), 422,
            'A finalized POS cart is required before gateway initiation.');
        // The sale controller applies warehouse and restaurant rules before
        // createSale(). Use its read-only normalizer here so both fingerprints
        // describe the same checkout.
        $checkout = app(SaleController::class)->prepareFiscalPreviewData($checkout);
        $checkout = app(ReceiptPricingSnapshotService::class)->normalizeData(
            $checkout, (int) (data_get(cache()->get('general_setting'), 'decimal', 2) ?? 2)
        );
        abort_unless(PosGatewayCatalog::gatewayForMethod((string) $checkout['paid_by_id'][0]) === $gateway, 422);
        abort_unless(DB::table('customers')->where('id', $checkout['customer_id'])->where('is_active', 1)->exists(), 422);
        abort_unless(DB::table('warehouses')->where('id', $checkout['warehouse_id'])->where('is_active', 1)->exists(), 422);
        $currency = strtoupper((string) DB::table('currencies')->where('id', $checkout['currency_id'])->where('is_active', 1)->value('code'));
        abort_unless($currency !== '', 422);
        $precision = (int) (data_get(cache()->get('general_setting'), 'decimal', 2) ?: 2);
        $quoted = app(TaxCalculationService::class)->reconcileSaleTotals($checkout, $precision, $request->user());
        $quotedTotal = (string) ($quoted['grand_total'] ?? '0');
        abort_unless(bccomp($quotedTotal, (string) ($checkout['grand_total'] ?? ''), 4) === 0
            && bccomp((string) $checkout['paid_amount'][0], $quotedTotal, 4) <= 0, 422,
            'POS price changed. Refresh the cart before requesting gateway payment.');

        $options = array_map('trim', explode(',', (string) PosSetting::latest()->value('payment_options')));
        abort_unless(in_array($gateway, $options, true), 403, 'This gateway is disabled in POS settings.');
        $service = ExternalService::where('name', PosGatewayCatalog::label($gateway))->where('type', 'payment')->first();
        $modules = json_decode((string) ($service->module_status ?? ''), true);
        abort_unless($service && (bool) $service->active && is_array($modules) && ($modules['pos'] ?? false) === true,
            403, 'This gateway is not active for POS.');

        $uuid = 'pos_' . Str::uuid();
        $checkout['payment_attempt_id'] = [$uuid];
        $fingerprint = app(SaleDomainService::class)->computeCanonicalRequestFingerprint($checkout, $request->user());
        $amount = (string) $checkout['paid_amount'][0];
        $minorPlaces = $currency === 'OMR' ? 3
            : (in_array(strtolower($currency), StripeService::ZERO_DECIMAL_CURRENCIES, true) ? 0 : 2);
        abort_unless(bccomp($amount, bcadd($amount, '0', $minorPlaces), 4) === 0, 422,
            'Payment amount has more decimal places than the currency supports.');
        $attempt = PosPaymentAttempt::create([
            'attempt_uuid' => $uuid,
            'gateway' => $gateway,
            'method' => $gateway,
            'expected_amount' => $amount,
            'currency' => $currency,
            'state' => 'initiated',
            'customer_id' => (int) $checkout['customer_id'],
            'warehouse_id' => (int) $checkout['warehouse_id'],
            'user_id' => (int) $request->user()->id,
            'sale_context' => ['fingerprint' => $fingerprint],
        ]);

        try {
            $setup = $this->provider->start($gateway, $attempt, $service, $request);
            $reference = (string) ($setup['order_id'] ?? '');
            if ($reference === '' || strlen($reference) > 100) {
                throw new \RuntimeException('Provider did not return a usable payment reference.');
            }
            $attempt->order_id = $reference;
            $attempt->state = 'pending';
            $attempt->save();
            return response()->json([
                'success' => true,
                'attempt_uuid' => $uuid,
                'order_id' => $reference,
                'qr_checkout_url' => $setup['checkout_url'] ?? null,
                'message' => $setup['message'] ?? 'Waiting for payment confirmation.',
            ]);
        } catch (\Throwable $e) {
            // A provider may have accepted the request before a timeout. Preserve
            // the attempt for reconciliation and never silently issue a retry.
            $attempt->failure_reason = 'Initiation outcome uncertain: ' . substr($e->getMessage(), 0, 200);
            $attempt->save();
            report($e);
            return response()->json(['success' => false,
                'message' => 'Payment initiation is uncertain. Check the gateway before trying again.'], 503);
        }
    }

    public function status(Request $request, string $gateway): JsonResponse
    {
        $request->validate(['attempt_uuid' => ['required', 'string', 'max:64']]);
        $attempt = PosPaymentAttempt::where('attempt_uuid', $request->attempt_uuid)
            ->where('gateway', $gateway)->where('user_id', $request->user()->id)->firstOrFail();
        if ($attempt->isVerified() || $attempt->isFinalized()) {
            return response()->json(['status' => 'success', 'attempt_uuid' => $attempt->attempt_uuid]);
        }
        if ($attempt->state === 'failed' || $attempt->state === 'cancelled') {
            return response()->json(['status' => $attempt->state]);
        }
        if (!$attempt->order_id) {
            return response()->json(['status' => 'pending', 'message' => 'Initiation requires reconciliation.']);
        }
        $service = ExternalService::where('name', PosGatewayCatalog::label($gateway))->where('type', 'payment')->firstOrFail();
        try {
            $result = $this->provider->status($gateway, $attempt, $service);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['status' => 'pending', 'message' => 'Provider confirmation is unavailable.'], 503);
        }
        if (($result['status'] ?? '') === 'success') {
            if (!isset($result['amount'], $result['currency'])
                || bccomp((string) $result['amount'], (string) $attempt->expected_amount, 4) !== 0
                || strtoupper((string) $result['currency']) !== strtoupper((string) $attempt->currency)) {
                DB::transaction(function () use ($attempt) {
                    $locked = PosPaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                    if ($locked->canBeVerified()) {
                        $locked->markFailed('Provider amount or currency mismatch.');
                    }
                });
                return response()->json(['status' => 'failed', 'message' => 'Provider amount or currency mismatch.'], 422);
            }
            DB::transaction(function () use ($attempt, $result) {
                $locked = PosPaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                if ($locked->canBeVerified()) {
                    $locked->markVerified((string) ($result['payment_id'] ?? $locked->order_id),
                        ['provider_status' => 'success']);
                }
            });
            $state = PosPaymentAttempt::whereKey($attempt->id)->value('state');
            return response()->json(['status' => in_array($state, ['verified', 'finalized'], true) ? 'success' : $state,
                'attempt_uuid' => $attempt->attempt_uuid]);
        }
        if (in_array($result['status'] ?? '', ['failed', 'cancelled'], true)) {
            DB::transaction(function () use ($attempt, $result) {
                $locked = PosPaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                if ($locked->canBeVerified()) {
                    $locked->markFailed((string) ($result['message'] ?? 'Provider payment failed.'));
                }
            });
            if (PosPaymentAttempt::whereKey($attempt->id)->value('state') === 'verified') {
                return response()->json(['status' => 'success', 'attempt_uuid' => $attempt->attempt_uuid]);
            }
        }
        return response()->json(['status' => $result['status'] ?? 'pending',
            'message' => $result['message'] ?? null]);
    }
}
