<?php

namespace App\Services;

use App\Models\{Payment, PendingCollection, Sale, User};
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Illuminate\Validation\ValidationException;

/** Caller holds the sale lock; intent and canonical posting commit together. */
class SalePaymentIntentService
{
    public function run(Sale $sale, array $data, ?User $user, callable $post): array
    {
        if (!DB::transactionLevel()) throw new \LogicException('Payment intents require a transaction.');
        $raw = $data['idempotency_key'] ?? null;
        // Existing integrations without an intent key retain independent-payment
        // semantics. The ordinary payment form supplies a fresh key per intent.
        if ($raw === null || $raw === '') return $post();
        if (!is_string($raw) || strlen($raw) > 191 || trim($raw) === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Use a non-empty payment intent key of at most 191 bytes.']);
        }
        $scope = ['sale_id' => (int) $sale->id, 'user_id' => (int) ($user?->id ?? 0), 'key_hash' => hash('sha256', trim($raw))];
        $fingerprint = $this->fingerprint($sale, $data);
        $existing = DB::table('sale_payment_intents')->where($scope)->lockForUpdate()->first();
        if ($existing) {
            if (!hash_equals($existing->fingerprint, $fingerprint)) {
                throw new ConflictHttpException('This payment intent key was already used with different payment details.');
            }
            $result = json_decode($existing->result, true, flags: JSON_THROW_ON_ERROR);
            if ($existing->payment_id) {
                $payment = Payment::whereKey($existing->payment_id)->where('sale_id', $sale->id)->first();
                if (!$payment || in_array($payment->accounting_status, ['reversed', 'voided'], true)) {
                    throw new ConflictHttpException('The original payment was removed or reversed. Start a new authorized payment intent.');
                }
                $result['payment'] = $payment;
            } elseif ($existing->pending_collection_id) {
                $pending = PendingCollection::whereKey($existing->pending_collection_id)->where('sale_id', $sale->id)->first();
                if (!$pending || in_array($pending->status, ['rejected', 'reversed'], true)) {
                    throw new ConflictHttpException('The original collection is no longer active. Start a new authorized payment intent.');
                }
            }
            return $result;
        }
        $result = $post();
        $stored = $result;
        unset($stored['payment']);
        DB::table('sale_payment_intents')->insert($scope + [
            'fingerprint' => $fingerprint, 'payment_id' => $result['payment_id'] ?? null,
            'pending_collection_id' => $result['pending_collection_id'] ?? null,
            'result' => json_encode($stored, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $result;
    }

    private function fingerprint(Sale $sale, array $data): string
    {
        $integrity = app(SalePaymentIntegrity::class);
        $amount = $integrity->money($data['amount'] ?? 0);
        $tendered = $integrity->money($data['paying_amount'] ?? $amount);
        $baseCurrencyId = app(\App\Services\Accounting\CurrencyNormalizationService::class)->getBaseCurrencyId();
        $currencyId = (int) ($data['currency_id'] ?? $sale->currency_id ?? $baseCurrencyId);
        $exchangeRate = $data['exchange_rate'] ?? $sale->exchange_rate;
        if ($currencyId === $baseCurrencyId && ($exchangeRate === null || $exchangeRate === '')) {
            $exchangeRate = '1.00000000';
        }
        $document = $data['document'] ?? null;
        if ($document instanceof \Illuminate\Http\UploadedFile) $document = hash_file('sha256', $document->getRealPath());
        $intent = ['sale' => (int) $sale->id, 'warehouse' => (int) $sale->warehouse_id,
            'amount' => $amount, 'tendered' => $tendered,
            'change' => $integrity->money($data['change'] ?? bcsub($tendered, $amount, 4)),
            'method' => strtolower(trim((string) ($data['paid_by_id'] ?? $data['paying_method'] ?? '1'))),
            'currency' => $currencyId,
            'rate' => app(TransactionExchangeRate::class)->validate($exchangeRate),
            'payment_at' => isset($data['payment_at']) ? normalize_to_sql_datetime($data['payment_at']) : null,
            'document' => $data['document_hash'] ?? $document,
            'print_receipt' => (int) ($data['print_receipt'] ?? 0),
        ];
        foreach (['account_id', 'gift_card_id', 'installment_id', 'service_job_id', 'used_points'] as $field) $intent[$field] = (int) ($data[$field] ?? 0);
        foreach (['cheque_no', 'cheque_due_date', 'payment_note', 'payment_receiver', 'tender_reference', 'payment_reference', 'stripeToken'] as $field) $intent[$field] = (string) ($data[$field] ?? '');
        return hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR));
    }
}
