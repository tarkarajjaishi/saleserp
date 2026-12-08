<?php

namespace App\Services\Commands;

use App\Exceptions\IdempotencyConflictException;
use App\Models\{Account, AccountingAccount, AccountingConfig, AccountMapping, Biller, Currency, Customer, Payment, Sale, User, Warehouse};
use App\Services\{CollectionApprovalService, SalePaymentIntegrity, WarehouseAccessService, ZatcaIntegrationService};
use App\Services\Domain\SaleDomainService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{Auth, DB, Validator};
use Illuminate\Validation\ValidationException;

/** Single-store, authenticated-adapter recognition; never a bank settlement command. */
final class ExternalCollectionCommandService
{
    private function reject(string $code): never
    {
        throw ValidationException::withMessages(['external_collection' => $code]);
    }

    private function normalize(array $input): array
    {
        $allowed = ['provider','order_reference','payment_reference','currency_id','amount','state','evidence_sha256','sale_id','sale'];
        if (array_diff(array_keys($input), $allowed)) $this->reject('unknown_fields');
        $data = Validator::make($input, [
            'provider'=>'required|string|max:100|regex:/^[a-z0-9_-]+$/',
            'order_reference'=>'required|string|max:191|regex:/^\S(?:.*\S)?$/',
            'payment_reference'=>'required|string|max:191|regex:/^\S(?:.*\S)?$/',
            'currency_id'=>'required|integer|min:1',
            'amount'=>['required','regex:/^\d{1,12}(\.\d{1,4})?$/','gt:0'],
            'state'=>'required|in:reported_collected',
            'evidence_sha256'=>'required|regex:/^[a-f0-9]{64}$/',
            'sale_id'=>'sometimes|required|integer|min:1', 'sale'=>'sometimes|required|array',
        ])->validate();
        if (isset($data['sale_id']) === isset($data['sale'])) $this->reject('exactly_one_sale_target_required');
        $data['amount'] = bcadd((string)$data['amount'], '0', 4);
        $data['currency_id'] = (int)$data['currency_id'];
        if (isset($data['sale_id'])) $data['sale_id'] = (int)$data['sale_id'];
        if (isset($data['sale'])) {
            $data['sale'] = CreateSaleCommand::normalize($data['sale']);
            if ($data['sale']['payments'] || $data['sale']['cash_register_id']) $this->reject('mixed_tender_or_register_unsupported');
        }
        ksort($data);
        return $data;
    }

    private function policy(string $source, User $actor): array
    {
        Validator::make(['source'=>$source], ['source'=>'required|regex:/^connection:[1-9][0-9]*$/|max:191'])->validate();
        $policy = config('external_collections.sources', [])[$source] ?? [];
        if (($policy['enabled'] ?? false) !== true) $this->reject('source_disabled');
        foreach (['actor_id','warehouse_id','account_id','accounting_account_id','currency_id'] as $field) {
            if (!isset($policy[$field]) || !filter_var($policy[$field], FILTER_VALIDATE_INT) || $policy[$field] < 1) $this->reject('source_configuration_incomplete');
            $policy[$field] = (int)$policy[$field];
        }
        abort_unless((int)$actor->id === $policy['actor_id'] && $actor->can('sale-payment-add'), 403);
        app(SaleCommandService::class)->authorize($actor, $policy['warehouse_id']);
        if (!app(WarehouseAccessService::class)->isGlobal($actor)) abort_unless((int)$actor->account_id === $policy['account_id'], 403);
        return $policy;
    }

    public function execute(array $input, User $actor, string $source): array
    {
        $data = $this->normalize($input);
        $policy = $this->policy($source, $actor);
        if (config('database.connections.saleprosaas_landlord')) $this->reject('tenant_unsupported');
        if (app(ZatcaIntegrationService::class)->isPhase2Configured()) $this->reject('fiscal_phase2_unsupported');
        $identity = hash('sha256', json_encode(['external.collection.v1',$source,$data['provider'],$data['payment_reference']], JSON_THROW_ON_ERROR));
        $orderIdentity = hash('sha256', json_encode([$source,$data['order_reference']], JSON_THROW_ON_ERROR));
        $economic = $data;
        unset($economic['evidence_sha256']);
        $fingerprint = hash('sha256', json_encode([$actor->id,$economic], JSON_THROW_ON_ERROR));
        $existing = DB::table('external_collection_receipts')->where('identity',$identity)->first();
        if ($existing) return $this->replay($existing, $actor, $fingerprint);

        $previous = Auth::user();
        $stockPolicy = config('without_stock');
        Auth::setUser($actor);
        config(['without_stock'=>\App\Models\GeneralSetting::latest()->value('without_stock') ?? 'no']);
        try {
            try {
                return DB::transaction(function () use ($data,$actor,$source,$policy,$identity,$orderIdentity,$fingerprint) {
                    // Reserve external identity before touching commercial rows. Unique order fences split capture.
                    DB::table('external_collection_receipts')->insert([
                        'identity'=>$identity,'order_identity'=>$orderIdentity,'fingerprint'=>$fingerprint,
                        'source'=>$source,'provider'=>$data['provider'],'order_reference'=>$data['order_reference'],
                        'payment_reference'=>$data['payment_reference'],'evidence_sha256'=>$data['evidence_sha256'],
                        'actor_id'=>$actor->id,'warehouse_id'=>$policy['warehouse_id'],'account_id'=>$policy['account_id'],
                        'accounting_account_id'=>$policy['accounting_account_id'],'currency_id'=>$data['currency_id'],
                        'amount'=>$data['amount'],'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    $this->validatePosting($policy,$data,$actor);
                    $domain = app(SaleDomainService::class);
                    $note = 'Externally reported collection; bank/provider settlement unverified. Receipt '.$identity;
                    if (isset($data['sale'])) {
                        $priorSaleIdentity = app(SaleCommandService::class)->identity('woocommerce',$source,'order:'.$data['order_reference']);
                        if (DB::table('sale_command_receipts')->where('identity',$priorSaleIdentity)->exists()) $this->reject('existing_order_requires_sale_id');
                        $intent = $data['sale'];
                        if ($intent['warehouse_id'] !== $policy['warehouse_id'] || $intent['currency_id'] !== $data['currency_id'] || bccomp($intent['exchange_rate'],'1',8)) $this->reject('sale_scope_or_currency_mismatch');
                        foreach ([Customer::class=>'customer_id',Biller::class=>'biller_id',Warehouse::class=>'warehouse_id',Currency::class=>'currency_id'] as $model=>$field) {
                            if (!$model::whereKey($intent[$field])->where('is_active',true)->exists()) $this->reject('inactive_sale_record');
                        }
                        $payload = CreateSaleCommand::legacy($intent);
                        $payload['paid_amount'] = $payload['paying_amount'] = [$data['amount']];
                        $payload['paying_method'] = [ReportedCollectionPosting::METHOD];
                        $payload['account_id'] = [$policy['account_id']];
                        $payload['payment_note'] = $note;
                        $payload['idempotency_key'] = hash('sha256','external-collection:'.$identity);
                        $sale = ReportedCollectionPosting::run(fn()=>$domain->createSale($payload,$actor,true));
                        if (bccomp((string)$sale->grand_total,$data['amount'],4)) $this->reject('full_authoritative_total_required');
                        $payment = $sale->payments()->sole();
                    } else {
                        $sale = app(SalePaymentIntegrity::class)->lockSale($data['sale_id']);
                        $saleIdentity = app(SaleCommandService::class)->identity('woocommerce',$source,'order:'.$data['order_reference']);
                        if (!DB::table('sale_command_receipts')->where('identity',$saleIdentity)->where('sale_id',$sale->id)->where('actor_id',$actor->id)->exists()) $this->reject('source_order_sale_mismatch');
                        if ((int)$sale->warehouse_id !== $policy['warehouse_id'] || (int)$sale->currency_id !== $data['currency_id'] || bccomp((string)$sale->exchange_rate,'1',8)) $this->reject('sale_scope_or_currency_mismatch');
                        if ((int)$sale->sale_status !== 1 || $sale->voided_at || DB::table('returns')->where('sale_id',$sale->id)->exists()) $this->reject('sale_not_collectable');
                        $payment = ReportedCollectionPosting::run(fn()=>$domain->addSalePayment([
                            'sale_id'=>$sale->id,'amount'=>$data['amount'],'paying_amount'=>$data['amount'],
                            'paid_by_id'=>ReportedCollectionPosting::METHOD,'account_id'=>$policy['account_id'],
                            'currency_id'=>$data['currency_id'],'exchange_rate'=>'1','payment_note'=>$note,
                        ],$actor));
                    }
                    $sale->refresh();
                    if (bccomp((string)$payment->amount,$data['amount'],4)) $this->reject('unsupported_currency_precision');
                    $journals = DB::table('journal_entries')->where('source_type',Payment::class)->where('source_id',$payment->id)->orderBy('id')->pluck('id')->all();
                    if (!$journals) $this->reject('accounting_post_required');
                    $result = ['version'=>1,'command_id'=>$identity,'sale_id'=>(int)$sale->id,'payment_id'=>(int)$payment->id,
                        'journal_ids'=>$journals,'source'=>$source,'provider'=>$data['provider'],
                        'order_reference'=>$data['order_reference'],'payment_reference'=>$data['payment_reference'],
                        'amount'=>$data['amount'],'currency_id'=>$data['currency_id'],
                        'collection_state'=>'reported_collected','settlement_state'=>'unverified',
                        'paid_amount'=>(string)$sale->paid_amount,'payment_status'=>(int)$sale->payment_status];
                    DB::table('external_collection_receipts')->where('identity',$identity)->update([
                        'sale_id'=>$sale->id,'payment_id'=>$payment->id,'result'=>json_encode($result,JSON_THROW_ON_ERROR),'updated_at'=>now(),
                    ]);
                    return $result + ['outcome'=>'created'];
                });
            } catch (QueryException $e) {
                if ((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e;
                $winner = DB::table('external_collection_receipts')->where('identity',$identity)->first();
                if ($winner) return $this->replay($winner,$actor,$fingerprint);
                if (DB::table('external_collection_receipts')->where('order_identity',$orderIdentity)->exists()) throw new IdempotencyConflictException('Order already has another external collection.');
                throw $e;
            }
        } finally {
            config(['without_stock'=>$stockPolicy]);
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }

    private function validatePosting(array $policy, array $data, User $actor): void
    {
        // Lock mutable financial configuration for the duration of canonical posting.
        $config = AccountingConfig::whereKey(1)->lockForUpdate()->first();
        if (!$config || !$config->enabled || $config->status !== 'active') $this->reject('active_accounting_required');
        \App\Models\GeneralSetting::orderBy('id')->lockForUpdate()->get();
        if (app(CollectionApprovalService::class)->approvalRequiredFor($actor)) $this->reject('collection_approval_required');
        if (!in_array($data['provider'],$policy['providers'] ?? [],true)) $this->reject('provider_not_approved');
        $base = (int)\App\Models\GeneralSetting::latest()->value('currency');
        if ($base !== app(\App\Services\Accounting\CurrencyNormalizationService::class)->getBaseCurrencyId()) $this->reject('base_currency_configuration_mismatch');
        if ($data['currency_id'] !== $policy['currency_id'] || $data['currency_id'] !== $base) $this->reject('base_currency_only');
        if (!Warehouse::whereKey($policy['warehouse_id'])->where('is_active',true)->exists() || !Currency::whereKey($base)->where('is_active',true)->exists()) $this->reject('inactive_sale_record');
        $account = Account::whereKey($policy['account_id'])->lockForUpdate()->first();
        $mappings = AccountMapping::where('mapped_type',Account::class)->where('mapped_id',$policy['account_id'])->lockForUpdate()->get();
        if ($mappings->count() !== 1) $this->reject('approved_clearing_mapping_required');
        $mapping = $mappings->first();
        $ledger = AccountingAccount::whereKey($policy['accounting_account_id'])->lockForUpdate()->first();
        if (!$account || !$account->is_active || !$account->is_payment || (int)$mapping->accounting_account_id !== $policy['accounting_account_id'] || !$ledger || !$ledger->is_active || $ledger->account_type !== 'asset' || $ledger->is_cash_account || $ledger->is_control_account) $this->reject('approved_clearing_mapping_required');
    }

    private function replay(object $receipt, User $actor, string $fingerprint): array
    {
        if ((int)$receipt->actor_id !== (int)$actor->id || !hash_equals($receipt->fingerprint,$fingerprint)) throw new IdempotencyConflictException('External payment identity already has different intent.');
        app(SaleCommandService::class)->authorize($actor,(int)$receipt->warehouse_id);
        return json_decode($receipt->result,true,512,JSON_THROW_ON_ERROR) + ['outcome'=>'replayed'];
    }

    public function lookup(string $identity, User $actor): array
    {
        $receipt = DB::table('external_collection_receipts')->where('identity',$identity)->where('actor_id',$actor->id)->first();
        abort_unless($receipt,404);
        $this->policy($receipt->source,$actor);
        app(SaleCommandService::class)->authorize($actor,(int)$receipt->warehouse_id);
        return json_decode($receipt->result,true,512,JSON_THROW_ON_ERROR) + ['outcome'=>'committed'];
    }
}
