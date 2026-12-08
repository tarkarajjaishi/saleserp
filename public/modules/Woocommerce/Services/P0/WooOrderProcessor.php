<?php
namespace Modules\Woocommerce\Services\P0;

use App\Models\{Currency,Sale};
use App\Services\Commands\SaleCommandService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Woocommerce\Contracts\WooCommerceClientFactory;
use Modules\Woocommerce\Exceptions\WooP0Blocked;
use Modules\Woocommerce\Models\{WoocommerceSetting,WooP0Order};

final class WooOrderProcessor
{
    public function __construct(private WooCommerceClientFactory $clients,private WooP0Policy $policy,private WooCustomerResolver $customers,private SaleCommandService $commands) {}

    public function process(int $settingId,int $remoteId,?int $receiptId=null,?string $receiptClaim=null): WooP0Order
    {
        if (DB::transactionLevel()>(app()->runningUnitTests()?1:0)) throw new \LogicException('Fetch Woo evidence outside a business/retried transaction.');
        if ($remoteId<1) throw new WooP0Blocked('order_identity_invalid');
        DB::table('woo_p0_orders')->insertOrIgnore(['setting_id'=>$settingId,'remote_id'=>$remoteId,'state'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        $claim=(string)Str::uuid();
        $row=DB::transaction(function() use($settingId,$remoteId,$claim) {
            $row=WooP0Order::where('setting_id',$settingId)->where('remote_id',$remoteId)->lockForUpdate()->firstOrFail();
            if (($row->claim && $row->lease_until?->isFuture()) || $row->next_attempt_at?->isFuture() || ($row->attempts>=5 && in_array($row->state,['processing','retryable'],true))) return $row;
            $row->update(['claim'=>$claim,'lease_until'=>now()->addMinutes(3),'attempts'=>$row->attempts+1,'state'=>'processing','code'=>null,'message'=>null]);return $row;
        });
        if ($row->claim!==$claim) return $row;
        $source=null;$modified=null;
        try {
            $setting=WoocommerceSetting::findOrFail($settingId);$profile=$this->policy->profile($setting);
            $client=$this->clients->make($setting);
            $source=WooP0Policy::array($client->get('orders/'.$remoteId));
            if ((int)($source['id']??0)!==$remoteId) throw new WooP0Blocked('remote_order_identity_mismatch','conflict');
            $source=$this->snapshot($source);
            $modified=$this->timestamp($source['date_modified_gmt']??null);
            if (!empty($source['refunds'])) throw new WooP0Blocked($row->sale_id?'lifecycle_change_requires_review':'refund_contract_unavailable',$row->sale_id?'conflict':'blocked');
            $economic=$source;unset($economic['status'],$economic['date_created_gmt'],$economic['date_modified_gmt']);
            $hash=hash('sha256',json_encode($this->canonical($economic),JSON_THROW_ON_ERROR));
            $businessHash=$this->businessHash($source);
            $remoteProducts=[];
            if (!$row->sale_id) {
                $kind=$this->eligibility($source,$profile);
                if ($kind==='external') app(WooExternalCollection::class)->input($setting,$source);
                foreach ($source['line_items']??[] as $line) {
                    $map=$this->mapping($setting,$line);
                    $remoteProducts[$map->id]=WooP0Policy::array($client->get($this->policy->resource($map)));
                    $this->policy->remote($map,$remoteProducts[$map->id]);
                }
            }
            return DB::transaction(function() use($row,$claim,$settingId,$remoteId,$source,$hash,$businessHash,$modified,$remoteProducts,$profile,$receiptId,$receiptClaim) {
                $setting=WoocommerceSetting::lockForUpdate()->findOrFail($settingId);
                $currentProfile=DB::table('woo_p0_profiles')->where('setting_id',$settingId)->lockForUpdate()->first();
                $this->policy->profile($setting);
                if ((int)$currentProfile->version!==(int)$profile->version) throw new WooP0Blocked('configuration_changed');
                $locked=WooP0Order::lockForUpdate()->findOrFail($row->id);
                if ($locked->claim!==$claim || !$locked->lease_until?->isFuture()) throw new WooP0Blocked('lease_lost','retryable');
                if ($receiptId && !DB::table('woocommerce_webhook_receipts')->where('id',$receiptId)->where('recovery_claim',$receiptClaim)->where('status','processing')->lockForUpdate()->exists()) throw new WooP0Blocked('receipt_claim_lost','retryable');
                $actor=$this->policy->actor($setting,$currentProfile);
                if ($locked->source_modified_at && $modified->lt($locked->source_modified_at)) throw new WooP0Blocked('remote_snapshot_older','conflict');
                $collection=app(WooExternalCollection::class);
                if ($locked->sale_id) {
                    $sale=Sale::whereKey($locked->sale_id)->lockForUpdate()->first();
                    if (!$sale || $sale->voided_at || (int)$sale->sale_status!==1) throw new WooP0Blocked('result_missing','conflict');
                    if ((int)$sale->warehouse_id!==(int)$setting->warehouse_id || (int)$sale->customer_id!==(int)$locked->customer_id ||
                        bccomp((string)$sale->grand_total,$this->decimal($source['total']??null),4)!==0 ||
                        Currency::find($sale->currency_id)?->code!==($source['currency']??'')) throw new WooP0Blocked('local_sale_changed_requires_review','conflict');
                    $originalHash=$locked->business_hash?:$this->businessHash($locked->snapshot??[]);
                    if (!hash_equals($originalHash,$businessHash) || !empty($source['refunds']) || !in_array($source['status'],['processing','completed','on-hold'],true)) throw new WooP0Blocked('lifecycle_change_requires_review','conflict');
                    if (!$locked->payment_result && bccomp((string)$sale->paid_amount,'0',4)>0) throw new WooP0Blocked('local_collection_requires_review','conflict');
                    $kind=$this->eligibility($source,$currentProfile);
                    $code='replayed';
                    if ($kind==='external') {
                        $wasRecognized=(bool)$locked->payment_result;
                        $collection->recognize($setting,$locked,$collection->input($setting,$source),$actor);
                        $locked->payment_state='reported_collected';
                        $code=$wasRecognized?'replayed':'payment_recognized';
                    } elseif ($locked->payment_result) throw new WooP0Blocked('payment_evidence_conflict','conflict');
                    else $locked->payment_state='unpaid';
                    $locked->fill(['state'=>'committed','code'=>$code,'claim'=>null,'lease_until'=>null,'attempts'=>0,'next_attempt_at'=>null,
                        'business_hash'=>$businessHash,'latest_snapshot'=>$source,'source_modified_at'=>$modified,'observed_at'=>now()])->save();return $locked;
                }
                if (Sale::withTrashed()->where('woocommerce_order_id',$remoteId)->exists()) throw new WooP0Blocked('legacy_sale_requires_adoption','conflict');
                $kind=$this->eligibility($source,$currentProfile);
                $customer=$this->customers->resolve($setting,$currentProfile,$source,$kind==='cod');
                $intent=$this->intent($setting,$source,$customer->id,$remoteProducts);
                $result=$kind==='external'
                    ?$collection->recognize($setting,$locked,$collection->input($setting,$source),$actor,$intent)
                    :$this->commands->execute($intent,$actor,'woocommerce','connection:'.$setting->id,'order:'.$remoteId);
                $sale=Sale::findOrFail($result['sale_id']);
                $result+=['grand_total'=>(string)$sale->grand_total,'reference'=>$sale->reference_no];
                $dp=(int)(\App\Models\GeneralSetting::latest()->value('decimal')??2);
                if (bccomp((string)$result['grand_total'],(string)$source['total'],$dp)!==0) throw new WooP0Blocked('canonical_total_mismatch');
                $savedLines=DB::table('product_sales')->where('sale_id',$result['sale_id'])->orderBy('id')->get();
                foreach ($savedLines as $i=>$savedLine) {
                    if (bccomp((string)$savedLine->tax,(string)($source['line_items'][$i]['total_tax']??0),$dp)!==0) throw new WooP0Blocked('canonical_tax_mismatch');
                }
                // The result/identity/stock-trigger outbox and customer mapping share this outer commit.
                $locked->fill(['state'=>'committed','code'=>'created','claim'=>null,'lease_until'=>null,'attempts'=>0,'next_attempt_at'=>null,
                    'snapshot'=>$source,'latest_snapshot'=>$source,'economic_hash'=>$hash,'business_hash'=>$businessHash,
                    'payment_state'=>$kind==='external'?'reported_collected':'unpaid','settlement_state'=>'unverified',
                    'source_modified_at'=>$modified,'observed_at'=>now(),'sale_id'=>$result['sale_id'],'customer_id'=>$customer->id,'result'=>$result])->save();
                return $locked;
            });
        } catch (\Throwable $e) {
            $state=$e instanceof WooP0Blocked?$e->state:($e instanceof \App\Exceptions\IdempotencyConflictException?'conflict':($e instanceof \App\Exceptions\SaleValidationException || $e instanceof \Illuminate\Validation\ValidationException?'blocked':'retryable'));
            $code=$e instanceof WooP0Blocked?$e->reason:($state==='conflict'?'command_conflict':($state==='blocked'?'canonical_sale_rejected':'provider_or_processing_failure'));
            if ($e instanceof \Illuminate\Validation\ValidationException && isset($e->errors()['external_collection'][0])) $code=$e->errors()['external_collection'][0];
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $e->getStatusCode()===403) { $state='blocked';$code='financial_authorization_denied'; }
            DB::transaction(function () use($row,$claim,$state,$code,$source,$modified) {
                $saved=WooP0Order::whereKey($row->id)->where('claim',$claim)->lockForUpdate()->first();
                if (!$saved) return;
                $saved->fill(['state'=>$state,'code'=>$code,'message'=>'Review configuration, source order and contract capability before retry.','claim'=>null,'lease_until'=>null,'next_attempt_at'=>$state==='retryable'?now()->addSeconds(30):null]);
                $saved->payment_state=$saved->payment_result?'reported_collected_review':(in_array($code,['awaiting_external_payment','awaiting_eligibility'],true)?'awaiting_payment':'review_required');
                if (isset($source)) $saved->fill(['latest_snapshot'=>$source,'observed_at'=>now()]);
                if (!$saved->sale_id && isset($source)) $saved->fill(['snapshot'=>$source,'source_modified_at'=>!$saved->source_modified_at || $modified?->gte($saved->source_modified_at)?$modified:$saved->source_modified_at]);
                $saved->save();
            });
            return $row->fresh();
        }
    }

    private function eligibility(array $s,object $profile): string
    {
        if ($this->timestamp($s['date_created_gmt']??null)->lt(CarbonImmutable::parse($profile->cutover_at,'UTC'))) throw new WooP0Blocked('pre_cutover_review');
        if (!empty($s['refunds'])) throw new WooP0Blocked('refund_contract_unavailable');
        if (!empty($s['unsupported_metadata'])) throw new WooP0Blocked('installment_or_subscription_unsupported');
        if (in_array($s['status']??'', ['cancelled','refunded','failed','trash'],true)) throw new WooP0Blocked('noneligible_order_status');
        if (($s['status']??'')==='pending') throw new WooP0Blocked('awaiting_eligibility');
        if (!in_array($s['status']??'',['processing','completed','on-hold'],true)) throw new WooP0Blocked('unsupported_order_status');
        if (!empty($s['fee_lines']) || (float)($s['shipping_tax']??0)!==0.0) throw new WooP0Blocked('fees_or_taxed_shipping_unsupported');
        if ($this->money($s['total']??null)<=0) throw new WooP0Blocked('positive_order_total_required');
        if (($s['payment_method']??'')==='cod') {
            if (!empty($s['date_paid_gmt']) || !empty($s['transaction_id'])) throw new WooP0Blocked('cod_collection_requires_review');
            return 'cod';
        }
        if (empty($s['date_paid_gmt']) && empty($s['transaction_id'])) throw new WooP0Blocked('awaiting_external_payment');
        if (empty($s['transaction_id'])) throw new WooP0Blocked('external_payment_reference_required');
        if (empty($s['date_paid_gmt']) || !in_array($s['status'],['processing','completed'],true)) throw new WooP0Blocked('external_payment_evidence_incomplete');
        if ($this->timestamp($s['date_paid_gmt'])->gt(CarbonImmutable::now('UTC')->addMinutes(5))) throw new WooP0Blocked('external_payment_evidence_incomplete');
        return 'external';
    }

    private function businessHash(array $source): string
    {
        unset($source['status'],$source['date_created_gmt'],$source['date_modified_gmt'],$source['payment_method'],$source['date_paid_gmt'],$source['transaction_id']);
        return hash('sha256',json_encode($this->canonical($source),JSON_THROW_ON_ERROR));
    }
    private function mapping(WoocommerceSetting $setting,array $line): object
    {
        $map=DB::table('woo_p0_product_maps')->where('setting_id',$setting->id)->where('remote_product_id',$line['product_id']??0)->where('remote_variation_id',$line['variation_id']??0)->first();
        if (!$map || !$map->enabled || (int)$map->warehouse_id!==(int)$setting->warehouse_id) throw new WooP0Blocked('product_mapping_required');
        return $map;
    }
    private function intent(WoocommerceSetting $setting,array $s,int $customerId,array $remote): array
    {
        $base=app(\App\Services\Accounting\CurrencyNormalizationService::class)->getBaseCurrencyId();
        $currency=Currency::find($base);
        if (!$currency || ($s['currency']??'')!==$currency->code) throw new WooP0Blocked('fx_unsupported');
        $lines=$s['line_items']??[];
        if (!$lines || count($lines)>100 || count(array_unique(array_column($lines,'id')))!==count($lines)) throw new WooP0Blocked('line_identity_invalid');
        $intent=['customer_id'=>$customerId,'warehouse_id'=>(int)$setting->warehouse_id,'biller_id'=>(int)$setting->biller_id,'currency_id'=>$base,'exchange_rate'=>'1',
            'shipping_cost'=>(string)($s['shipping_total']??'0'),'order_discount'=>'0','payments'=>[],'lines'=>[]];
        $sum='0';$taxSum='0';
        foreach ($lines as $line) {
            if (!preg_match('/^[1-9][0-9]*$/',(string)($line['quantity']??'')) || (int)($line['id']??0)<1) throw new WooP0Blocked('integer_quantity_required');
            $map=$this->mapping($setting,$line);[$product,$variant,$unit,$stock]=$this->policy->local($map);
            $this->policy->remote($map,$remote[$map->id]??[]);
            if (($line['sku']??'')!==$map->remote_sku || ($variant?->item_code??$product->code)!==$map->remote_sku) throw new WooP0Blocked('sku_identity_mismatch','conflict');
            $net=$this->decimal($line['total']??null);$tax=$this->decimal($line['total_tax']??'0');
            $qty=(string)$line['quantity'];$gross=bcadd($net,$tax,4);
            $taxRows=array_values(array_filter($line['taxes']??[],fn($t)=>bccomp((string)($t['total']??0),'0',4)!==0));
            if (count($taxRows)>1) throw new WooP0Blocked('compound_tax_unsupported');
            if (bccomp($tax,'0',4)>0) {
                $localTax=$product->tax;
                if (!$localTax || !$localTax->is_active || (int)$localTax->woocommerce_tax_id!==(int)($taxRows[0]['id']??0)) throw new WooP0Blocked('tax_mapping_required');
                $accounting=\App\Models\AccountingConfig::find(1);
                if ($accounting?->sales_tax_policy_version!=='tax_split_v2' || !$accounting?->sales_tax_policy_effective_at || $accounting->sales_tax_policy_effective_at->isFuture()) throw new WooP0Blocked('tax_split_policy_required');
            }
            $intent['lines'][]=['product_id'=>$product->id,'product_code'=>$variant?->item_code??$product->code,'variant_id'=>$variant?->variant_id,
                'unit'=>$unit->unit_name,'quantity'=>$qty,'net_unit_price'=>bcdiv($net,$qty,4),'subtotal'=>$gross,'discount'=>'0'];
            $sum=bcadd($sum,$gross,4);$taxSum=bcadd($taxSum,$tax,4);
        }
        if (bccomp(bcadd($sum,$intent['shipping_cost'],4),$this->decimal($s['total']??null),4)!==0 || bccomp($taxSum,$this->decimal($s['total_tax']??'0'),4)!==0) throw new WooP0Blocked('source_total_mismatch');
        return $intent;
    }
    private function decimal(mixed $value): string
    {
        if (!is_scalar($value) || !preg_match('/^\d{1,12}(\.\d{1,4})?$/',(string)$value)) throw new WooP0Blocked('money_precision_unsupported');
        return bcadd((string)$value,'0',4);
    }
    private function money(mixed $value): float { return (float)$this->decimal($value); }
    private function timestamp(mixed $value): CarbonImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/',$value)) throw new WooP0Blocked('utc_timestamp_required');
        return CarbonImmutable::parse($value,'UTC');
    }
    private function snapshot(array $source): array
    {
        $s=array_intersect_key($source,array_flip(['id','customer_id','status','date_created_gmt','date_modified_gmt','currency','payment_method','date_paid_gmt','transaction_id','total','total_tax','shipping_total','shipping_tax','refunds','fee_lines']));
        foreach (['billing','shipping'] as $type) $s[$type]=array_intersect_key($source[$type]??[],array_flip(['first_name','last_name','email','phone','address_1','address_2','city','state','postcode','country']));
        $s['line_items']=array_map(fn($line)=>array_intersect_key($line,array_flip(['id','product_id','variation_id','sku','quantity','subtotal','total','subtotal_tax','total_tax','taxes'])),$source['line_items']??[]);
        $metadata=$source['meta_data']??[];
        foreach ($source['line_items']??[] as $line) $metadata=array_merge($metadata,$line['meta_data']??[]);
        $s['unsupported_metadata']=(bool)array_filter($metadata,fn($meta)=>preg_match('/deposit|installment|subscription/i',(string)($meta['key']??'')));
        usort($s['line_items'],fn($a,$b)=>($a['id']??0)<=>($b['id']??0));
        return $s;
    }

    private function canonical(array $value): array
    {
        if (!array_is_list($value)) ksort($value);
        foreach ($value as $key=>&$item) {
            if (is_array($item)) $item=$this->canonical($item);
            elseif (in_array($key,['total','total_tax','subtotal','subtotal_tax','shipping_total','shipping_tax'],true)) $item=$this->decimal($item);
        }
        return $value;
    }
}
