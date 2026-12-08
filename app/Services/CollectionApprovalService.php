<?php

namespace App\Services;

use App\Exceptions\SaleValidationException;
use App\Models\Account;
use App\Models\Customer;
use App\Models\GeneralSetting;
use App\Models\PendingCollection;
use App\Models\Sale;
use App\Models\User;
use App\Services\SalePaymentService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CollectionApprovalService
{
    public function __construct(
        protected SalePaymentService $paymentService,
        protected WarehouseAccessService $warehouseAccess
    ) {}

    /**
     * Intercept field collection payments and route to pending queue if approval is required.
     */
    public function interceptCollection(Request $request): array|false
    {
        // Only configured policy and the actor's bypass permission can bypass
        // interception. approve() invokes canonical posting directly after authorization.
        return $this->interceptPaymentData($request->all(), Auth::user());
    }

    /**
     * Array-based field collection interceptor used by every customer-payment entry point.
     * Pending collections are financially neutral until approval.
     */
    public function interceptPaymentData(array $data, ?User $user = null): array|false
    {
        $settings = GeneralSetting::first();
        if (!$settings || !(bool) $settings->is_payment_approval_required) {
            return false;
        }

        $user = $user ?? Auth::user();
        if ($user && $user->can('pending_collections-bypass')) {
            return false;
        }

        $stableCode = $this->stablePaymentCode($data['paid_by_id'] ?? $data['paying_method'] ?? 'cash');
        $eligibleOptions = array_values(array_filter(array_map(
            fn ($value) => $this->stablePaymentCode($value),
            explode(',', (string) ($settings->field_collection_payment_options ?? 'cash,cheque'))
        )));

        if (!in_array($stableCode, $eligibleOptions, true)) {
            throw new SaleValidationException(__('db.payment_method_not_permitted') ?: 'This payment method is not permitted for staff field collection. Please use an approved method.');
        }

        return DB::transaction(function () use ($data, $stableCode, $user) {
            $saleId = (int) ($data['sale_id'] ?? 0);
            $amount = (float) ($data['amount'] ?? 0);

            if ($saleId <= 0) {
                throw new SaleValidationException('A valid sale is required for field collection approval.');
            }
            if ($amount <= 0) {
                throw new SaleValidationException(__('db.amount_must_be_positive') ?: 'Amount must be positive.');
            }

            $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
            $customer = Customer::findOrFail($sale->customer_id);

            try {
                $this->warehouseAccess->authorizeWarehouse((int) $sale->warehouse_id);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                throw new SaleValidationException(__('db.warehouse_access_denied') ?: 'You do not have permission to collect for this warehouse.');
            }

            $accountId = (int) ($data['account_id'] ?? 0);
            $account = Account::whereKey($accountId)->where('is_active', true)->first();
            if (!$account) {
                throw new SaleValidationException(__('db.account_invalid_or_inactive') ?: 'Selected account is invalid or inactive.');
            }

            if (!app(ReceivableReconciliationService::class)->canCollect($sale)) throw new SaleValidationException('This sale cannot receive a collection.');
            return app(SalePaymentIntentService::class)->run($sale, $data, $user, function () use ($sale, $saleId, $data, $amount, $user, $account, $accountId, $customer, $stableCode) {
            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if ($idempotencyKey === '') {
                $idempotencyKey = (string) Str::uuid();
            }

            $existing = PendingCollection::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->sale_id !== (int) $sale->id || (int) $existing->collected_by !== (int) $user?->id || (int) $existing->account_id !== $accountId || bccomp((string) $existing->amount, (string) $amount, 4) !== 0 || strtolower($existing->paying_method) !== strtolower($this->displayPaymentMethod($stableCode))) {
                    throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Collection intent key belongs to different payment details.');
                }
                return [
                    'payment_created' => true,
                    'pending_collection' => true,
                    'pending_collection_id' => $existing->id,
                    'message' => __('db.collection_already_recorded') ?: 'Collection already recorded.',
                ];
            }

            $pendingAmount = PendingCollection::where('sale_id', $saleId)
                ->where('status', PendingCollection::STATUS_PENDING)
                ->lockForUpdate()
                ->sum('amount');

            $outstanding = round(app(ReceivableReconciliationService::class)->invoiceDue((int) $sale->id) - (float) $pendingAmount, 4);
            if (round($amount, 4) > $outstanding + 0.0001) {
                throw new SaleValidationException(__('db.amount_exceeds_due') ?: 'Amount plus existing pending collections exceeds the customer due balance.');
            }

            $payingMethodName = $this->displayPaymentMethod($stableCode);

            $pending = new PendingCollection();
            $pending->idempotency_key = $idempotencyKey;
            $pending->reference_no = 'pcol-' . now()->format('YmdHis') . '-' . strtolower(Str::random(6));
            $pending->customer_id = $customer->id;
            $pending->sale_id = $sale->id;
            $pending->warehouse_id = $sale->warehouse_id;
            $pending->account_id = $account->id;
            $pending->amount = $amount;
            $pending->paying_method = $payingMethodName;
            $pending->tender_reference = $data['cheque_no'] ?? $data['tender_reference'] ?? $data['payment_reference'] ?? null;
            $pending->cheque_due_date = $stableCode === 'cheque' ? ($data['cheque_due_date'] ?? null) : null;
            $pending->payment_note = $data['payment_note'] ?? null;
            $pending->collected_by = $user ? $user->id : (Auth::id() ?? 1);
            $pending->collected_at = now();
            $pending->collected_by_name = $user ? $user->name : optional(Auth::user())->name;
            if (array_key_exists('service_job_id', $data)) {
                $pending->service_job_id = $data['service_job_id'] ? (int) $data['service_job_id'] : null;
            }
            $pending->status = PendingCollection::STATUS_PENDING;
            $pending->save();

            return [
                'payment_created' => true,
                'pending_collection' => true,
                'pending_collection_id' => $pending->id,
                'message' => __('db.collection_recorded_as_pending') ?: 'Collection recorded as pending and awaits approval.',
                'print_receipt' => false,
                'installment' => false,
            ];
            });
        });
    }

    public function approvalRequiredFor(?User $user = null): bool
    {
        $settings = GeneralSetting::first();
        if (!$settings || !(bool) $settings->is_payment_approval_required) {
            return false;
        }

        $user = $user ?? Auth::user();
        return !($user && $user->can('pending_collections-bypass'));
    }

    private function stablePaymentCode(mixed $submittedMethod): string
    {
        $method = strtolower(trim((string) $submittedMethod));

        return match ($method) {
            '1', 'cash' => 'cash',
            '2', 'gift_card', 'gift card' => 'gift_card',
            '3', 'credit_card', 'credit card', 'card' => 'card',
            '4', 'cheque', 'check' => 'cheque',
            '5', 'paypal' => 'paypal',
            '6', 'deposit' => 'deposit',
            '7', 'points' => 'points',
            'mtn momo', 'mtn_momo', 'mtnmomo' => 'mtnmomo',
            'm-pesa', 'm_pesa', 'mpesa' => 'mpesa',
            default => $method,
        };
    }

    private function displayPaymentMethod(string $stableCode): string
    {
        return match ($stableCode) {
            'cash' => 'Cash',
            'cheque' => 'Cheque',
            'gift_card' => 'Gift Card',
            'card' => 'Credit Card',
            'paypal' => 'Paypal',
            'deposit' => 'Deposit',
            'points' => 'Points',
            'mtnmomo' => 'MTN MoMo',
            'mpesa' => 'M-Pesa',
            default => ucwords(str_replace(['_', '-'], ' ', $stableCode)),
        };
    }

    /**
     * Atomically approve a pending collection through the authoritative SalePaymentService.
     * Enforces exactly-once execution via lockForUpdate() and unique payments.pending_collection_id.
     *
     * @param int $id
     * @param int $approverId
     * @param string $approverName
     * @return array
     * @throws \Exception
     */
    public function approve(int $id, int $approverId, string $approverName): array
    {
        $saleId = PendingCollection::whereKey($id)->value('sale_id');
        return DB::transaction(function () use ($id, $approverId, $approverName, $saleId) {
            $sale = app(SalePaymentIntegrity::class)->lockSale((int) $saleId);
            $pending = PendingCollection::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($pending->status !== PendingCollection::STATUS_PENDING) {
                throw new \Exception(__('db.only_pending_can_be_approved') ?: 'Only pending collections can be approved.');
            }

            // Permission and Self-approval check
            $approver = Auth::user() ?? User::find($approverId);
            if (!$approver || !$approver->can('pending_collections-approve')) {
                throw new \Exception(__('db.not_permitted') ?: 'Unauthorized action.');
            }
            if ($pending->collected_by === $approverId && !$approver->can('pending_collections-self_approve')) {
                throw new \Exception(__('db.cannot_self_approve') ?: 'You do not have permission to approve your own collections.');
            }

            // Warehouse access check
            $this->warehouseAccess->authorizeWarehouse((int) $pending->warehouse_id);

            // Lock sale and re-check balance
            $sale = Sale::whereKey($pending->sale_id)->lockForUpdate()->firstOrFail();
            $otherReservations = PendingCollection::where('sale_id', $sale->id)->where('id', '!=', $pending->id)
                ->where('status', PendingCollection::STATUS_PENDING)->orderBy('id')->lockForUpdate()->get()->sum('amount');
            $outstanding = round(app(ReceivableReconciliationService::class)->invoiceDue((int) $sale->id) - $otherReservations, 4);
            if (round($pending->amount, 4) > $outstanding) {
                throw new \Exception(__('db.amount_exceeds_current_due') ?: 'Amount exceeds the current customer due balance. Cannot approve.');
            }

            $paidById = match (strtolower($pending->paying_method)) {
                'cash' => '1',
                'gift card' => '2',
                'credit card' => '3',
                'cheque' => '4',
                'paypal' => '5',
                'deposit' => '6',
                'points' => '7',
                'mtn momo', 'mtnmomo' => 'mtnmomo',
                'm-pesa', 'mpesa' => 'mpesa',
                default => strtolower($pending->paying_method),
            };

            $paymentData = [
                'sale_id' => $sale->id,
                'amount' => $pending->amount,
                'paying_amount' => $pending->amount,
                'change' => 0,
                'paid_by_id' => $paidById,
                'account_id' => $pending->account_id,
                'cheque_no' => $pending->tender_reference,
                'cheque_due_date' => $pending->cheque_due_date,
                'payment_note' => $pending->payment_note,
                'is_approval' => true,
                'service_job_id' => $pending->service_job_id ?? null,
            ];

            // Delegate to the authoritative payment lifecycle service
            // Passing pendingCollectionId enforces unique payments.pending_collection_id in the database!
            $result = $this->paymentService->createPayment(
                $paymentData,
                $approver,
                $pending->id
            );

            if (!empty($result['payment_id'])) {
                $pending->status = PendingCollection::STATUS_APPROVED;
                $pending->approved_by = $approverId;
                $pending->approved_at = now();
                $pending->approved_by_name = $approverName;
                $pending->payment_id = $result['payment_id'];
                $pending->save();

                if (!empty($pending->service_job_id) && class_exists(\Modules\Repair\Entities\ServiceJob::class)) {
                    $job = \Modules\Repair\Entities\ServiceJob::find($pending->service_job_id);
                    if ($job) {
                        $job->recalculateTotals();
                    }
                }

                return [
                    'success' => true,
                    'message' => __('db.collection_approved_successfully') ?: 'Collection approved successfully.',
                ];
            }

            throw new \Exception(__('db.failed_to_create_finalized_payment') ?: 'Failed to create finalized payment during approval.');
        });
    }

    /**
     * Atomically reject a pending collection with reason. Zero financial effect.
     *
     * @param int $id
     * @param int $rejectorId
     * @param string $rejectorName
     * @param string $reason
     * @return array
     * @throws \Exception
     */
    public function reject(int $id, int $rejectorId, string $rejectorName, string $reason): array
    {
        return DB::transaction(function () use ($id, $rejectorId, $rejectorName, $reason) {
            $pending = PendingCollection::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($pending->status !== PendingCollection::STATUS_PENDING) {
                throw new \Exception(__('db.only_pending_can_be_rejected') ?: 'Only pending collections can be rejected.');
            }

            $rejector = Auth::user() ?? User::find($rejectorId);
            if (!$rejector || !$rejector->can('pending_collections-reject')) {
                throw new \Exception(__('db.not_permitted') ?: 'Unauthorized action.');
            }

            $this->warehouseAccess->authorizeWarehouse((int) $pending->warehouse_id);

            $pending->status = PendingCollection::STATUS_REJECTED;
            $pending->rejected_by = $rejectorId;
            $pending->rejected_at = now();
            $pending->rejected_by_name = $rejectorName;
            $pending->rejection_reason = $reason;
            $pending->save();

            return [
                'success' => true,
                'message' => __('db.collection_rejected_successfully') ?: 'Collection rejected successfully.',
            ];
        });
    }

    /**
     * Atomically reverse an approved collection exactly once via SalePaymentService.
     * Preserves Payment row and links, reverses GL journals and balances.
     *
     * @param int $id
     * @param int $reverserId
     * @param string $reverserName
     * @param string $reason
     * @return array
     * @throws \Exception
     */
    public function reverse(int $id, int $reverserId, string $reverserName, string $reason): array
    {
        $saleId = PendingCollection::whereKey($id)->value('sale_id');
        return DB::transaction(function () use ($id, $reverserId, $reverserName, $reason, $saleId) {
            app(SalePaymentIntegrity::class)->lockSale((int) $saleId);
            $pending = PendingCollection::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($pending->status !== PendingCollection::STATUS_APPROVED) {
                throw new \Exception(__('db.only_approved_can_be_reversed') ?: 'Only approved collections can be reversed.');
            }

            if (!$pending->payment_id) {
                throw new \Exception(__('db.no_payment_linked') ?: 'No finalized payment linked to reverse.');
            }

            $reverser = Auth::user() ?? User::find($reverserId);
            if (!$reverser || !$reverser->can('pending_collections-reverse')) {
                throw new \Exception(__('db.not_permitted') ?: 'Unauthorized action.');
            }

            $this->warehouseAccess->authorizeWarehouse((int) $pending->warehouse_id);

            // Exactly-once reversal via SalePaymentService
            $reverser = Auth::user() ?? User::find($reverserId);
            $this->paymentService->reversePayment((int) $pending->payment_id, $reverser, $reason);

            // Update collection status ONLY after the reversal succeeds
            $pending->status = PendingCollection::STATUS_REVERSED;
            $pending->reversed_by = $reverserId;
            $pending->reversed_at = now();
            $pending->reversed_by_name = $reverserName;
            $pending->reversal_reason = $reason;
            $pending->save();

            return [
                'success' => true,
                'message' => __('db.collection_reversed_successfully') ?: 'Collection reversed successfully.',
            ];
        });
    }

    /**
     * Handover a pending collection to another user. Zero financial effect.
     *
     * @param int $id
     * @param int $handedOverTo
     * @param string $handedOverToName
     * @param string|null $notes
     * @return array
     * @throws \Exception
     */
    public function handover(int $id, int $handedOverTo, string $handedOverToName, ?string $notes): array
    {
        return DB::transaction(function () use ($id, $handedOverTo, $handedOverToName, $notes) {
            $pending = PendingCollection::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($pending->status !== PendingCollection::STATUS_PENDING) {
                throw new \Exception(__('db.only_pending_can_be_handed_over') ?: 'Only pending collections can be handed over.');
            }

            $this->warehouseAccess->authorizeWarehouse((int) $pending->warehouse_id);

            $pending->handed_over_to = $handedOverTo;
            $pending->handed_over_at = now();
            $pending->handed_over_to_name = $handedOverToName;
            if ($notes) {
                $pending->handover_notes = $notes;
            }
            $pending->save();

            return [
                'success' => true,
                'message' => __('db.collection_handed_over_successfully') ?: 'Collection handed over successfully.',
            ];
        });
    }
}
