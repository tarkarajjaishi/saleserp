<?php

namespace App\Services\Commands;

use App\Exceptions\IdempotencyConflictException;
use App\Models\{Account, GeneralSetting, Payment, Product, ProductPurchase, Product_Sale, Purchase, Sale, Supplier, Unit, Warehouse};
use App\Services\{PaymentAccountService, PaymentService, PurchaseCalculationService, ReceivableReconciliationService, ReturnFinancialSummaryService, SalePaymentService, WarehouseAccessService};
use App\Services\Domain\{PurchaseDomainService, ReturnDomainService, ReturnPurchaseDomainService, TransferDomainService};
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{Auth, DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Small, allowlisted adapters to the SAME SalePro domain services used by the web UI.
 * All writes + their replay receipt commit in one tenant-local database transaction.
 * Never treat an offline draft or an unverified gateway identifier as payment.
 */
final class MobileBusinessCommandService
{
    public const KINDS = [
        'purchase.create.v1' => 'purchases-add',
        'sale.return.v1' => 'returns-add',
        'purchase.return.v1' => 'purchase-return-add',
        'stock.transfer.v1' => 'transfers-add',
        'sale.collection.v1' => 'sale-payment-add',
        'purchase.payment.v1' => 'purchase-payment-add',
    ];

    public function authorize(User $actor, string $kind, int $warehouseId, ?int $otherWarehouse = null): void
    {
        abort_unless(isset(self::KINDS[$kind]) && $actor->is_active && !$actor->is_deleted &&
            $actor->can(self::KINDS[$kind]), 403);
        $access = app(WarehouseAccessService::class);
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
        $access->authorizeWarehouse($warehouseId, $actor);
        if ($otherWarehouse !== null) $access->authorizeWarehouse($otherWarehouse, $actor);
    }

    public function identity(string $kind, User $actor, string $key): string
    {
        if (!isset(self::KINDS[$kind]) || strlen($key) < 16 || strlen($key) > 191 ||
            !preg_match('/^[a-zA-Z0-9._:-]+$/D', $key)) {
            throw ValidationException::withMessages(['key' => 'A valid immutable Idempotency-Key (16–191 characters) is required.']);
        }
        return hash('sha256', json_encode(['mobile.business.v1', $kind, $actor->id, $key], JSON_THROW_ON_ERROR));
    }

    public function execute(string $kind, array $intent, User $actor, string $key, string $payloadHash): array
    {
        $identity = $this->identity($kind, $actor, $key);
        // Fail closed before touching any receipt table or starting a transaction.
        // A landlord connection must never be selected for a mobile command.
        $this->assertReceiptConnection();
        // Only validated DTOs enter here; never fingerprint an unbounded arbitrary request object.
        $fingerprint = hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR));
        if (!preg_match('/^[a-f0-9]{64}$/D', $payloadHash)) {
            throw ValidationException::withMessages(['payload_hash' => 'Invalid immutable payload identity.']);
        }
        try {
            return DB::transaction(function () use ($kind, $intent, $actor, $identity, $fingerprint, $payloadHash) {
                $existing = DB::table('mobile_business_command_receipts')->where('identity', $identity)->lockForUpdate()->first();
                if ($existing) return $this->replay($existing, $actor, $kind, $fingerprint, $payloadHash);
                [$warehouseId, $otherId] = $this->warehouses($kind, $intent);
                $this->authorize($actor, $kind, $warehouseId, $otherId);
                // Unique key claimed *before* domain writes; nested domain transactions are saved in this transaction.
                DB::table('mobile_business_command_receipts')->insert([
                    'identity' => $identity, 'fingerprint' => $fingerprint,
                    'payload_hash' => $payloadHash, 'kind' => $kind,
                    'actor_id' => $actor->id, 'warehouse_id' => $warehouseId,
                    'secondary_warehouse_id' => $otherId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $previous = Auth::user();
                Auth::setUser($actor);
                try {
                    $result = match ($kind) {
                        'purchase.create.v1' => $this->createPurchase($intent, $actor),
                        'sale.return.v1' => $this->returnSale($intent, $actor),
                        'purchase.return.v1' => $this->returnPurchase($intent, $actor),
                        'stock.transfer.v1' => $this->transfer($intent, $actor),
                        'sale.collection.v1' => $this->collectSale($intent, $actor, $identity),
                        'purchase.payment.v1' => $this->payPurchase($intent, $actor),
                    };
                } finally {
                    $previous ? Auth::setUser($previous) : Auth::forgetUser();
                }
                $result = ['kind' => $kind, 'command_id' => $identity, 'status' => 'committed'] + $result;
                DB::table('mobile_business_command_receipts')->where('identity', $identity)
                    ->update(['result' => json_encode($result, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                return $result + ['outcome' => 'created'];
            }, 3);
        } catch (QueryException $e) {
            if (!in_array((int) ($e->errorInfo[1] ?? 0), [1062, 19], true)) throw $e;
            $winner = DB::table('mobile_business_command_receipts')->where('identity', $identity)->first();
            if (!$winner) throw $e;
            return $this->replay($winner, $actor, $kind, $fingerprint, $payloadHash);
        }
    }

    /** Resolve an uncertain POST with the *same* kind, user and original key; never generate a new key. */
    public function lookup(string $kind, User $actor, string $key, string $payloadHash): array
    {
        $identity = $this->identity($kind, $actor, $key);
        $this->assertReceiptConnection();
        $receipt = DB::table('mobile_business_command_receipts')->where('identity', $identity)->first();
        abort_unless($receipt && (int) $receipt->actor_id === (int) $actor->id, 404);
        $this->assertPayloadHash($receipt, $payloadHash);
        $this->authorize($actor, $kind, (int) $receipt->warehouse_id,
            $receipt->secondary_warehouse_id === null ? null : (int) $receipt->secondary_warehouse_id);
        abort_unless($receipt->result !== null, 503);
        return json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR) + ['outcome' => 'committed'];
    }

    private function assertReceiptConnection(): void
    {
        if (config('database.connections.saleprosaas_landlord')) {
            abort_unless(function_exists('tenant') && tenant(), 404);
        }
        if (!Schema::hasTable('mobile_business_command_receipts') ||
            !Schema::hasColumn('mobile_business_command_receipts', 'payload_hash')) {
            throw ValidationException::withMessages([
                'command' => 'Apply the tenant-local mobile receipt migrations before enabling business commands.',
            ]);
        }
    }

    private function assertPayloadHash(object $receipt, string $payloadHash): void
    {
        // Existing W3 receipts without a saved hash are intentionally not
        // eligible for blind mobile reconciliation. Resolve those manually.
        if (!is_string($receipt->payload_hash ?? null) ||
            !preg_match('/^[a-f0-9]{64}$/D', $payloadHash) ||
            !hash_equals($receipt->payload_hash, $payloadHash)) {
            throw new IdempotencyConflictException('Command key belongs to a different payload.');
        }
    }

    private function replay(object $receipt, User $actor, string $kind, string $fingerprint, string $payloadHash): array
    {
        $this->assertPayloadHash($receipt, $payloadHash);
        if ((int) $receipt->actor_id !== (int) $actor->id || $receipt->kind !== $kind ||
            !hash_equals($receipt->fingerprint, $fingerprint)) {
            throw new IdempotencyConflictException('This command key belongs to a different transaction.');
        }
        $this->authorize($actor, $kind, (int) $receipt->warehouse_id,
            $receipt->secondary_warehouse_id === null ? null : (int) $receipt->secondary_warehouse_id);
        abort_unless($receipt->result !== null, 503);
        return json_decode($receipt->result, true, 512, JSON_THROW_ON_ERROR) + ['outcome' => 'replayed'];
    }

    private function warehouses(string $kind, array $intent): array
    {
        if ($kind === 'stock.transfer.v1') {
            return [(int) $intent['from_warehouse_id'], (int) $intent['to_warehouse_id']];
        }
        if ($kind === 'purchase.create.v1') return [(int) $intent['warehouse_id'], null];
        $model = match ($kind) {
            'sale.return.v1', 'sale.collection.v1' => Sale::class,
            default => Purchase::class,
        };
        $id = (int) ($intent[$model === Sale::class ? 'sale_id' : 'purchase_id']);
        $doc = $model::whereKey($id)->firstOrFail();
        return [(int) $doc->warehouse_id, null];
    }

    private function createPurchase(array $intent, User $actor): array
    {
        abort_unless(Supplier::whereKey($intent['supplier_id'])->where('is_active', true)->exists(), 422);
        if ((bool) GeneralSetting::latest()->value('is_india_gst_enabled')) {
            throw ValidationException::withMessages(['purchase' => 'India GST-enabled purchases require the full SalePro GST workflow.']);
        }
        if (count(array_unique(array_column($intent['lines'], 'product_id'))) !== count($intent['lines'])) {
            throw ValidationException::withMessages(['lines' => 'Combine duplicate product entries into one purchase line.']);
        }
        $currencyId = (int) (GeneralSetting::latest()->value('currency') ?? 0);
        abort_unless($currencyId > 0 && Warehouse::whereKey($intent['warehouse_id'])->where('is_active', true)->exists(), 422);
        $data = [
            'supplier_id' => (int) $intent['supplier_id'], 'warehouse_id' => (int) $intent['warehouse_id'],
            'currency_id' => $currencyId, 'exchange_rate' => '1', 'status' => 1,
            'payment_status' => 2, 'order_discount' => '0', 'order_tax_rate' => '0',
            'shipping_cost' => '0', 'purchase_note' => $intent['note'] ?? '',
        ];
        $arrays = ['product_id','product_code','qty','recieved','purchase_unit','raw_unit_cost',
            'unit_discount','net_unit_price','net_unit_margin','net_unit_margin_type','tax_rate','imei_number'];
        foreach ($arrays as $column) $data[$column] = [];
        foreach ($intent['lines'] as $line) {
            $product = Product::whereKey($line['product_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            $this->plainProduct($product);
            $unit = Unit::findOrFail((int) ($product->purchase_unit_id ?: $product->unit_id));
            // Ordinary, fully received purchase. Tax and totals are derived by core pricing service.
            foreach ([
                'product_id' => $product->id, 'product_code' => $product->code,
                'qty' => $line['quantity'], 'recieved' => $line['quantity'], 'purchase_unit' => $unit->unit_name,
                'raw_unit_cost' => $line['unit_cost'], 'unit_discount' => '0',
                'net_unit_price' => $product->price ?? '0', 'net_unit_margin' => $product->profit_margin ?? '0',
                'net_unit_margin_type' => $product->profit_margin_type ?? 'flat',
                'tax_rate' => $product->tax_id && $product->tax && $product->tax->is_active ? $product->tax->rate : '0',
                'imei_number' => '',
            ] as $column => $value) $data[$column][] = $value;
        }
        $data = app(PurchaseCalculationService::class)->prepare($data);
        $purchase = app(PurchaseDomainService::class)->createPurchase($data, $actor);
        return ['purchase_id' => (int) $purchase->id, 'reference' => (string) $purchase->reference_no,
            'warehouse_id' => (int) $purchase->warehouse_id, 'grand_total' => (string) $purchase->grand_total,
            'paid_amount' => (string) $purchase->paid_amount];
    }

    private function returnSale(array $intent, User $actor): array
    {
        if ((bool) GeneralSetting::latest()->value('is_india_gst_enabled')) {
            throw ValidationException::withMessages(['sale_id' => 'India GST returns require the full SalePro workflow.']);
        }
        $sale = Sale::whereKey($intent['sale_id'])->lockForUpdate()->firstOrFail();
        if (!in_array((int) $sale->sale_status, [1, 4], true) || $sale->voided_at ||
            $sale->pos_workflow === 'restaurant' ||
            app(\App\Services\ZatcaIntegrationService::class)->isPhase2Configured()) {
            throw ValidationException::withMessages(['sale_id' => 'This invoice requires the full SalePro return workflow.']);
        }
        // Order-level discount/tax cannot safely be allocated by this compact mobile DTO.
        foreach (['order_discount', 'order_tax', 'coupon_discount'] as $field) {
            if (abs((float) ($sale->{$field} ?? 0)) > 0.000001) {
                throw ValidationException::withMessages(['sale_id' => 'This invoice requires the full SalePro return screen for order-level adjustments.']);
            }
        }
        $data = ['sale_id' => $sale->id, 'return_note' => $intent['note'] ?? '',
            'order_tax_rate' => 0, 'order_tax' => 0, 'refund' => 0];
        foreach (['product_sale_id','product_id','product_code','qty','sale_unit','net_unit_price','discount',
            'tax_rate','tax','subtotal','product_batch_id','imei_number'] as $col) $data[$col] = [];
        $sums = ['grand_total' => '0', 'total_discount' => '0', 'total_tax' => '0', 'total_price' => '0'];
        foreach ($intent['lines'] as $requested) {
            $line = Product_Sale::where('sale_id', $sale->id)->whereKey($requested['line_id'])->lockForUpdate()->firstOrFail();
            $product = Product::findOrFail($line->product_id);
            $this->plainProduct($product);
            abort_if($line->product_batch_id || $line->variant_id || $line->imei_number, 422);
            $unit = Unit::findOrFail((int) $line->sale_unit_id);
            $this->assertReturnQuantity((string) $requested['quantity'], (string) $line->qty);
            $proration = fn ($value) => $this->prorate($value, $requested['quantity'], $line->qty);
            foreach (['product_sale_id' => $line->id, 'product_id' => $product->id,
                'product_code' => $product->code, 'qty' => $requested['quantity'],
                'sale_unit' => $unit->unit_name, 'net_unit_price' => $line->net_unit_price,
                'discount' => $proration($line->discount), 'tax_rate' => $line->tax_rate,
                'tax' => $proration($line->tax), 'subtotal' => $proration($line->total),
                'product_batch_id' => null, 'imei_number' => '',
            ] as $column => $value) $data[$column][] = $value;
            $sums['grand_total'] = bcadd($sums['grand_total'], $proration($line->total), 4);
            $sums['total_price'] = bcadd($sums['total_price'], $proration($line->total), 4);
            $sums['total_discount'] = bcadd($sums['total_discount'], $proration($line->discount), 4);
            $sums['total_tax'] = bcadd($sums['total_tax'], $proration($line->tax), 4);
        }
        $data += $sums;
        $return = app(ReturnDomainService::class)->createReturn($data, $actor);
        return ['return_id' => (int) $return->id, 'reference' => (string) $return->reference_no,
            'warehouse_id' => (int) $return->warehouse_id, 'grand_total' => (string) $return->grand_total];
    }

    private function returnPurchase(array $intent, User $actor): array
    {
        if ((bool) GeneralSetting::latest()->value('is_india_gst_enabled')) {
            throw ValidationException::withMessages(['purchase_id' => 'India GST supplier returns require the full SalePro workflow.']);
        }
        $purchase = Purchase::whereKey($intent['purchase_id'])->lockForUpdate()->firstOrFail();
        if ($purchase->import_batch_id || abs((float) ($purchase->order_discount ?? 0)) > 0.000001 ||
            abs((float) ($purchase->order_tax ?? 0)) > 0.000001 ||
            abs((float) ($purchase->shipping_cost ?? 0)) > 0.000001) {
            throw ValidationException::withMessages(['purchase_id' => 'This purchase requires the full SalePro supplier return screen.']);
        }
        $data = ['purchase_id' => $purchase->id, 'return_note' => $intent['note'] ?? '',
            'refund_amount' => '0', 'order_tax_rate' => 0, 'order_tax' => 0,
            'item' => count($intent['lines']), 'total_qty' => '0',
            'total_discount' => '0', 'total_tax' => '0'];
        foreach (['is_return','product_purchase_id','product_id','product_code','qty','purchase_unit',
            'net_unit_cost','discount','tax_rate','tax','subtotal','product_batch_id','imei_number'] as $col) $data[$col] = [];
        $total = '0';
        foreach ($intent['lines'] as $requested) {
            $line = ProductPurchase::where('purchase_id', $purchase->id)->whereKey($requested['line_id'])->lockForUpdate()->firstOrFail();
            $product = Product::findOrFail($line->product_id);
            $this->plainProduct($product);
            abort_if($line->variant_id || $line->product_batch_id || $line->imei_number, 422);
            $unit = Unit::findOrFail((int) $line->purchase_unit_id);
            $this->assertReturnQuantity((string) $requested['quantity'], (string) $line->qty);
            $proration = fn ($value) => $this->prorate($value, $requested['quantity'], $line->qty);
            foreach (['is_return' => $line->id, 'product_purchase_id' => $line->id,
                'product_id' => $product->id, 'product_code' => $product->code,
                'qty' => $requested['quantity'], 'purchase_unit' => $unit->unit_name,
                'net_unit_cost' => $line->net_unit_cost, 'discount' => $proration($line->discount),
                'tax_rate' => $line->tax_rate, 'tax' => $proration($line->tax),
                'subtotal' => $proration($line->total), 'product_batch_id' => null, 'imei_number' => '',
            ] as $column => $value) $data[$column][] = $value;
            $total = bcadd($total, $proration($line->total), 4);
            $data['total_qty'] = bcadd($data['total_qty'], (string) $requested['quantity'], 4);
            $data['total_discount'] = bcadd($data['total_discount'], $proration($line->discount), 4);
            $data['total_tax'] = bcadd($data['total_tax'], $proration($line->tax), 4);
        }
        $data['grand_total'] = $total;
        $data['total_cost'] = $total;
        $return = app(ReturnPurchaseDomainService::class)->createPurchaseReturn($data, $actor);
        return ['return_id' => (int) $return->id, 'reference' => (string) $return->reference_no,
            'warehouse_id' => (int) $return->warehouse_id, 'grand_total' => (string) $return->grand_total];
    }

    private function transfer(array $intent, User $actor): array
    {
        if (count(array_unique(array_column($intent['lines'], 'product_id'))) !== count($intent['lines'])) {
            throw ValidationException::withMessages(['lines' => 'Combine duplicate product entries into one transfer line.']);
        }
        $from = (int) $intent['from_warehouse_id'];
        $to = (int) $intent['to_warehouse_id'];
        if ($from === $to || !Warehouse::whereKey($from)->where('is_active', true)->exists() ||
            !Warehouse::whereKey($to)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Select two different active warehouses.']);
        }
        $data = ['from_warehouse_id' => $from, 'to_warehouse_id' => $to,
            'status' => 1, 'note' => $intent['note'] ?? '', 'shipping_cost' => 0,
            'total_tax' => 0];
        foreach (['product_id','product_code','qty','purchase_unit','net_unit_cost','subtotal','tax_rate','tax'] as $c) $data[$c] = [];
        $total = '0'; $qty = '0';
        foreach ($intent['lines'] as $line) {
            $product = Product::whereKey($line['product_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            $this->plainProduct($product);
            $unit = Unit::findOrFail($product->unit_id);
            $cost = (string) ($product->cost ?? '0');
            $subtotal = bcmul($cost, (string) $line['quantity'], 4);
            foreach (['product_id' => $product->id, 'product_code' => $product->code,
                'qty' => $line['quantity'], 'purchase_unit' => $unit->unit_name,
                'net_unit_cost' => $cost, 'subtotal' => $subtotal, 'tax_rate' => 0, 'tax' => 0,
            ] as $c => $value) $data[$c][] = $value;
            $qty = bcadd($qty, (string) $line['quantity'], 6);
            $total = bcadd($total, $subtotal, 4);
        }
        $data += ['total_qty' => $qty, 'total_cost' => $total, 'grand_total' => $total];
        $transfer = app(TransferDomainService::class)->createTransfer($data, $actor);
        return ['transfer_id' => (int) $transfer->id, 'reference' => (string) $transfer->reference_no,
            'warehouse_id' => $from, 'to_warehouse_id' => $to, 'total_qty' => (string) $transfer->total_qty];
    }

    private function collectSale(array $intent, User $actor, string $identity): array
    {
        $sale = Sale::whereKey($intent['sale_id'])->lockForUpdate()->firstOrFail();
        $this->paymentAccount($intent['account_id'], $actor);
        $amount = (string) $intent['amount'];
        if (bccomp($amount, '0', 4) <= 0) throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        $receivables = app(ReceivableReconciliationService::class);
        if (!$receivables->canCollect($sale)) {
            throw ValidationException::withMessages(['sale_id' => 'This invoice cannot accept additional payment.']);
        }
        $due = $receivables->invoiceDue((int) $sale->id);
        if (bccomp($amount, (string) $due, 4) > 0) throw ValidationException::withMessages(['amount' => 'Collection exceeds the outstanding sale balance.']);
        $method = $intent['method'];
        $result = app(SalePaymentService::class)->createPayment([
            'sale_id' => $sale->id, 'amount' => $amount, 'paying_amount' => $amount,
            'change' => 0, 'currency_id' => $sale->currency_id, 'exchange_rate' => $sale->exchange_rate,
            'account_id' => $intent['account_id'], 'paid_by_id' => $method === 'cheque' ? '4' : '1',
            'cheque_no' => $intent['cheque_no'] ?? '', 'payment_note' => $intent['note'] ?? '',
            'idempotency_key' => 'mobile-v1:'.$identity,
        ], $actor);
        abort_unless(!empty($result['payment_id']), 422);
        return ['payment_id' => (int) $result['payment_id'], 'sale_id' => (int) $sale->id,
            'warehouse_id' => (int) $sale->warehouse_id, 'amount' => $amount];
    }

    private function payPurchase(array $intent, User $actor): array
    {
        $purchase = Purchase::whereKey($intent['purchase_id'])->lockForUpdate()->firstOrFail();
        $this->paymentAccount($intent['account_id'], $actor, true);
        // Supplier credit from previous returns reduces the remaining payable.
        // Reject a stale offline intent rather than silently overpaying on sync.
        $amount = (string) $intent['amount'];
        $summary = app(ReturnFinancialSummaryService::class)->forPurchase($purchase);
        $returnCredit = (string) max(0.0, (float) ($summary['return_due_offset'] ?? 0));
        $paid = (string) Payment::where('purchase_id', $purchase->id)
            ->whereNull('return_id')->whereNull('purchase_return_id')->sum('amount');
        $payable = bcsub(bcsub((string) $purchase->grand_total, $returnCredit, 4), $paid, 4);
        if (bccomp($amount, '0', 4) <= 0 || bccomp($amount, $payable, 4) > 0) {
            throw ValidationException::withMessages([
                'amount' => 'Payment exceeds current supplier payable, or there is no payable balance. Refresh the invoice.',
            ]);
        }
        $method = $intent['method'];
        $result = app(PaymentService::class)->payForPurchase([
            'purchase_id' => $purchase->id, 'amount' => $intent['amount'],
            'paying_amount' => $intent['amount'], 'account_id' => $intent['account_id'],
            'paid_by_id' => ['cash' => '1', 'cheque' => '4', 'bank' => '5'][$method],
            'cheque_no' => $intent['cheque_no'] ?? '', 'payment_note' => $intent['note'] ?? '',
        ]);
        abort_unless(!empty($result['status']) && !empty($result['data']->id), 422);
        return ['payment_id' => (int) $result['data']->id, 'purchase_id' => (int) $purchase->id,
            'warehouse_id' => (int) $purchase->warehouse_id, 'amount' => (string) $intent['amount']];
    }

    private function paymentAccount(int $id, User $actor, bool $supplier = false): void
    {
        $service = app(PaymentAccountService::class);
        $supplier ? $service->assertValidSupplierPaymentSourceId($id) : $service->assertValidId($id);
        abort_unless(Account::whereKey($id)->where('is_active', true)->where('is_payment', true)->exists(), 422);
        if (!app(WarehouseAccessService::class)->isGlobal($actor)) abort_unless((int) $actor->account_id === $id, 403);
    }

    private function plainProduct(Product $product): void
    {
        if ($product->type !== 'standard' || $product->is_variant || $product->is_batch || $product->is_imei ||
            $product->is_recipe) {
            throw ValidationException::withMessages(['lines' => 'Tracked, variant, batch, recipe and combo products require the full SalePro transaction screen.']);
        }
    }

    private function assertReturnQuantity(string $quantity, string $original): void
    {
        if (bccomp($quantity, '0', 6) <= 0 || bccomp($quantity, $original, 6) > 0) {
            throw ValidationException::withMessages(['lines' => 'Return quantity must be within the original line quantity.']);
        }
    }

    private function prorate(mixed $source, mixed $quantity, mixed $original): string
    {
        return bcmul((string) ($source ?? '0'), bcdiv((string) $quantity, (string) $original, 8), 4);
    }
}
