<?php

namespace App\Services\Commands;

use App\Exceptions\IdempotencyConflictException;
use App\Models\{Account, Biller, Customer, Sale, User, Warehouse};
use App\Services\Domain\{SaleDomainService, TaxCalculationService};
use App\Services\WarehouseAccessService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{Auth, DB, Schema, Validator};
use Illuminate\Validation\ValidationException;

final class SaleCommandService
{
    public function __construct(private SaleDomainService $domain) {}

    /** Existing web transport/notifications stay in their adapter; preserve legacy replay identities. */
    public function createWebSale(array $data, User $actor): Sale
    {
        return $this->domain->createSale($data, $actor);
    }

    public function authorize(User $actor, int $warehouseId): void
    {
        abort_unless($actor->is_active && !$actor->is_deleted && $actor->can('sales-add'), 403);
        $access = app(WarehouseAccessService::class);
        abort_unless($access->isGlobal($actor) || $access->hasValidWarehouseAssignment($actor), 403);
        $access->authorizeWarehouse($warehouseId, $actor);
    }

    /**
     * Read-only checkout quote. Returns server-reconciled product/variant/unit,
     * customer group, discount and tax estimates, never a payment or sale.
     * Creation still revalidates all rules, stock, tax and prices atomically.
     */
    public function preview(array $input, User $actor): array
    {
        $data = CreateSaleCommand::normalize($input);
        $this->authorize($actor, $data['warehouse_id']);
        $this->assertMobileFiscalSupport();
        $legacy = CreateSaleCommand::legacy($data);
        $precision = max(2, min(4, (int) (\App\Models\GeneralSetting::latest()->value('decimal') ?: 2)));
        $quote = app(TaxCalculationService::class)->reconcileSaleTotals($legacy, $precision, $actor);
        $lines = [];
        foreach ($data['lines'] as $i => $line) {
            $lines[] = [
                'product_id' => $line['product_id'], 'product_code' => $line['product_code'],
                'quantity' => $line['quantity'], 'unit' => $line['unit'],
                'net_unit_price' => (string) ($quote['net_unit_price'][$i] ?? ''),
                'tax_rate' => (string) ($quote['tax_rate'][$i] ?? '0'),
                'tax_method' => (int) ($quote['tax_method'][$i] ?? 1),
                'tax' => (string) ($quote['tax'][$i] ?? '0'),
                'subtotal' => (string) ($quote['subtotal'][$i] ?? '0'),
            ];
        }
        return [
            'status' => 'estimate', 'warehouse_id' => $data['warehouse_id'],
            'currency_id' => $data['currency_id'], 'lines' => $lines,
            'total_price' => (string) ($quote['total_price'] ?? '0'),
            'total_tax' => (string) ($quote['total_tax'] ?? '0'),
            'order_discount' => (string) ($quote['order_discount'] ?? '0'),
            'shipping_cost' => (string) ($quote['shipping_cost'] ?? '0'),
            'grand_total' => (string) ($quote['grand_total'] ?? '0'),
            'price_edit_allowed' => (int) $actor->role_id === 1 || $actor->can('price_edit_in_sale'),
            'disclaimer' => 'Estimate only. Final SalePro tax, stock, permissions and totals are checked at commit.',
        ];
    }

    private function assertMobileFiscalSupport(): void
    {
        if (app(\App\Services\ZatcaIntegrationService::class)->isPhase2Configured() ||
            (bool) \App\Models\GeneralSetting::latest()->value('is_india_gst_enabled')) {
            throw ValidationException::withMessages([
                'command' => 'This fiscal configuration requires SalePro web checkout; mobile version 1 cannot issue compliant invoices.',
            ]);
        }
    }

    /** Source is trusted adapter configuration (api principal or persisted Woo connection), never DTO input. */
    public function identity(string $channel, string $source, string $key): string
    {
        Validator::make(compact('channel','source','key'), [
            'channel'=>'required|in:api,woocommerce', 'source'=>'required|string|max:191', 'key'=>'required|string|max:191',
        ])->validate();
        return hash('sha256', json_encode(['sale.create.v1', $channel, $source, $key], JSON_THROW_ON_ERROR));
    }

    public function execute(array $input, User $actor, string $channel, string $source, string $key, ?string $expectedGrandTotal = null, ?string $payloadHash = null): array
    {
        $data = CreateSaleCommand::normalize($input);
        $this->authorize($actor, $data['warehouse_id']);
        // New mobile receipts bind the raw body; older API clients retain their
        // normalized-intent idempotency contract until they adopt the hash header.
        if ($channel === 'api' && $payloadHash !== null) {
            if (!preg_match('/^[a-f0-9]{64}$/D', $payloadHash)) {
                throw ValidationException::withMessages(['payload_hash' => 'The immutable sale body hash is invalid.']);
            }
            if (!Schema::hasTable('sale_command_receipts') ||
                !Schema::hasColumn('sale_command_receipts', 'payload_hash')) {
                throw ValidationException::withMessages(['command' => 'Apply the sale payload-binding receipt migration before enabling mobile checkout.']);
            }
        }
        $identity = $this->identity($channel, $source, $key);
        // SaaS command receipts and business writes must use the initialized
        // tenant database. There is no silent fallback to landlord tables.
        if (config('database.connections.saleprosaas_landlord')) {
            abort_unless(function_exists('tenant') && tenant(), 404);
            if (!\Illuminate\Support\Facades\Schema::hasTable('sale_command_receipts')) {
                throw ValidationException::withMessages([
                    'command' => 'Tenant sale-command receipt migration is required before mobile checkout.',
                ]);
            }
        }
        $fingerprint = hash('sha256', json_encode([$actor->id, $data], JSON_THROW_ON_ERROR));
        $existing = DB::table('sale_command_receipts')->where('identity', $identity)->first();
        if ($existing) return $this->replay($existing, $actor, $fingerprint, $payloadHash);

        // The domain transaction remains tenant-local when tenancy middleware is active.
        // Fiscal checkout requires the statutory workflow; do not create a
        // seemingly ordinary mobile receipt in an unsupported tax region.
        $this->assertMobileFiscalSupport();
        foreach ([Customer::class=>'customer_id', Biller::class=>'biller_id', Warehouse::class=>'warehouse_id', \App\Models\Currency::class=>'currency_id'] as $model=>$field) {
            if (!$model::whereKey($data[$field])->where('is_active', true)->exists()) throw ValidationException::withMessages([$field=>'An active record is required.']);
        }
        foreach ($data['payments'] as $payment) {
            if (!Account::whereKey($payment['account_id'])->where('is_active', true)->where('is_payment', true)->exists()) throw ValidationException::withMessages(['payments'=>'An active payment account is required.']);
            if (!app(WarehouseAccessService::class)->isGlobal($actor) && (int) $actor->account_id !== $payment['account_id']) abort(403);
        }
        $previous = Auth::user();
        $previousStockPolicy = config('without_stock');
        config(['without_stock'=>\App\Models\GeneralSetting::latest()->value('without_stock') ?? 'no']);
        Auth::setUser($actor);
        try {
            try {
                return DB::transaction(function () use ($data,$actor,$identity,$fingerprint,$expectedGrandTotal,$payloadHash) {
                    // Unique identity serializes competing commands before any commercial side effect.
                    $receiptRow = ['identity'=>$identity,'fingerprint'=>$fingerprint,
                        'actor_id'=>$actor->id,'warehouse_id'=>$data['warehouse_id'],
                        'created_at'=>now(),'updated_at'=>now()];
                    if ($payloadHash !== null) $receiptRow['payload_hash'] = $payloadHash;
                    DB::table('sale_command_receipts')->insert($receiptRow);
                    $payload = CreateSaleCommand::legacy($data);
                    $payload['idempotency_key'] = hash('sha256','command-v1:'.$identity);
                    $sale = $this->domain->createSale($payload, $actor, true);
                    $sale->refresh();
                    // A catalog/tax/customer-group change between quote and POST
                    // must not silently charge a different amount. Throwing here
                    // rolls back the sale, stock, payments and journal entries.
                    // Replays of an already committed key are resolved earlier.
                    if ($expectedGrandTotal !== null &&
                        bccomp((string) $sale->grand_total, $expectedGrandTotal, 4) !== 0) {
                        throw ValidationException::withMessages([
                            'quote' => 'The sale amount changed since the quote. Refresh prices and confirm again.',
                        ]);
                    }
                    $paymentIds = $sale->payments()->orderBy('id')->pluck('id')->all();
                    $result = ['version'=>1,'command_id'=>$identity,'sale_id'=>$sale->id,'reference'=>$sale->reference_no,
                        'warehouse_id'=>(int)$sale->warehouse_id,'currency_id'=>(int)$sale->currency_id,
                        'grand_total'=>(string)$sale->grand_total,'paid_amount'=>(string)$sale->paid_amount,
                        'payment_status'=>(int)$sale->payment_status,
                        'payment_ids'=>$paymentIds,
                        'line_ids'=>DB::table('product_sales')->where('sale_id',$sale->id)->orderBy('id')->pluck('id')->all(),
                        'journal_ids'=>DB::table('journal_entries')->where(function ($query) use ($sale,$paymentIds) {
                            $query->where(fn($q)=>$q->where('source_type',Sale::class)->where('source_id',$sale->id))
                                ->orWhere(fn($q)=>$q->where('source_type',\App\Models\Payment::class)->whereIn('source_id',$paymentIds));
                        })->orderBy('id')->pluck('id')->all()];
                    DB::table('sale_command_receipts')->where('identity',$identity)->update(['sale_id'=>$sale->id,'result'=>json_encode($result,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
                    return $result + ['outcome'=>'created'];
                });
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) throw $e;
                $winner = DB::table('sale_command_receipts')->where('identity',$identity)->first();
                if (!$winner) throw $e;
                return $this->replay($winner,$actor,$fingerprint,$payloadHash);
            }
        } finally {
            config(['without_stock'=>$previousStockPolicy]);
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }

    private function replay(object $receipt, User $actor, string $fingerprint, ?string $payloadHash = null): array
    {
        $this->assertPayloadIdentity($receipt, $payloadHash);
        if ((int)$receipt->actor_id !== (int)$actor->id || !hash_equals($receipt->fingerprint,$fingerprint)) throw new IdempotencyConflictException('Command identity already has different intent.');
        $this->authorize($actor,(int)$receipt->warehouse_id);
        abort_unless($receipt->result !== null, 503);
        return json_decode($receipt->result,true,512,JSON_THROW_ON_ERROR) + ['outcome'=>'replayed'];
    }

    /** Never confirm a mobile receipt for a different cart, even if its key was reused.
     * Old pre-migration receipts with no hash are not automatically reconciled;
     * operators must review those legacy transactions independently.
     */
    private function assertPayloadIdentity(object $receipt, ?string $payloadHash): void
    {
        if ($payloadHash === null) {
            if ($receipt->payload_hash ?? null) {
                throw new IdempotencyConflictException('A hashed sale command requires its original payload hash.');
            }
            return;
        }
        $stored = $receipt->payload_hash ?? null;
        if (!is_string($stored) || !preg_match('/^[a-f0-9]{64}$/D', $payloadHash) ||
            !hash_equals($stored, $payloadHash)) {
            throw new IdempotencyConflictException('Sale command key belongs to another payload or a legacy receipt requiring manual review.');
        }
    }

    public function lookup(string $identity, User $actor, ?string $payloadHash = null): array
    {
        if (config('database.connections.saleprosaas_landlord')) {
            abort_unless(function_exists('tenant') && tenant(), 404);
        }
        $receipt = DB::table('sale_command_receipts')->where('identity',$identity)->where('actor_id',$actor->id)->first();
        abort_unless($receipt,404);
        $this->assertPayloadIdentity($receipt, $payloadHash);
        $this->authorize($actor,(int)$receipt->warehouse_id);
        abort_unless($receipt->result !== null, 503);
        return json_decode($receipt->result,true,512,JSON_THROW_ON_ERROR) + ['outcome'=>'committed'];
    }
}
