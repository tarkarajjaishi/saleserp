<?php
namespace Modules\Woocommerce\Services\P0;

use App\Models\{Payment,Sale,User};
use App\Services\Commands\ExternalCollectionCommandService;
use Illuminate\Support\Facades\DB;
use Modules\Woocommerce\Exceptions\WooP0Blocked;
use Modules\Woocommerce\Models\{WoocommerceSetting,WooP0Order};

/** Evidence adaptation and reconciliation only. A2 owns every financial write. */
final class WooExternalCollection
{
    public function input(WoocommerceSetting $setting,array $source): array
    {
        $policy=config('external_collections.sources',[])['connection:'.$setting->id]??[];
        if (($policy['enabled']??false)!==true) throw new WooP0Blocked('external_collection_configuration_required');
        if (!in_array($source['payment_method'],$policy['providers']??[],true)) throw new WooP0Blocked('external_provider_not_approved');
        $base=app(\App\Services\Accounting\CurrencyNormalizationService::class)->getBaseCurrencyId();
        if (($source['currency']??'')!==\App\Models\Currency::find($base)?->code) throw new WooP0Blocked('fx_unsupported');
        if (!preg_match('/^\d{1,12}(\.\d{1,4})?$/',(string)$source['total'])) throw new WooP0Blocked('money_precision_unsupported');
        return ['provider'=>$source['payment_method'],'order_reference'=>(string)$source['id'],
            'payment_reference'=>(string)$source['transaction_id'],'currency_id'=>$base,'amount'=>bcadd((string)$source['total'],'0',4),
            'state'=>'reported_collected','evidence_sha256'=>hash('sha256',json_encode($source,JSON_THROW_ON_ERROR))];
    }

    public function fingerprint(array $input): string
    {
        unset($input['evidence_sha256']);ksort($input);
        return hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));
    }

    public function recognize(WoocommerceSetting $setting,WooP0Order $order,array $input,User $actor,?array $saleIntent=null): array
    {
        $hash=$this->fingerprint($input);
        if ($order->payment_result) {
            if (!hash_equals((string)$order->payment_hash,$hash)) throw new WooP0Blocked('payment_evidence_conflict','conflict');
            $result=app(ExternalCollectionCommandService::class)->lookup($order->payment_result['command_id'],$actor);
            $this->current($result,$order);
            return $result;
        }
        $input += $saleIntent===null?['sale_id'=>(int)$order->sale_id]:['sale'=>$saleIntent];
        $result=app(ExternalCollectionCommandService::class)->execute($input,$actor,'connection:'.$setting->id);
        $order->fill(['payment_hash'=>$hash,'payment_intent'=>$input,'payment_result'=>$result,
            'payment_state'=>'reported_collected','settlement_state'=>'unverified']);
        return $result;
    }

    private function current(array $result,WooP0Order $order): void
    {
        $receipt=DB::table('external_collection_receipts')->where('identity',$result['command_id'])->first();
        $payment=Payment::whereKey($result['payment_id'])->lockForUpdate()->first();
        $sale=Sale::whereKey($order->sale_id)->lockForUpdate()->first();
        if (!$receipt || !$payment || !$sale || $sale->voided_at || (int)$sale->sale_status!==1 ||
            bccomp((string)$sale->paid_amount,$result['amount'],4) || bccomp((string)$sale->grand_total,$result['amount'],4) ||
            (int)$payment->sale_id!==(int)$order->sale_id || (int)$payment->account_id!==(int)$receipt->account_id ||
            $payment->paying_method!=='External collection' || $payment->accounting_status!=='posted' ||
            (int)$payment->currency_id!==(int)$result['currency_id'] || bccomp((string)$payment->exchange_rate,'1',8) ||
            bccomp((string)$payment->amount,$result['amount'],4) || DB::table('returns')->where('sale_id',$sale->id)->exists() ||
            DB::table('journal_entries')->whereIn('related_journal_entry_id',$result['journal_ids'])->exists() ||
            DB::table('journal_entries')->whereIn('id',$result['journal_ids'])->count()!==count($result['journal_ids'])) {
            throw new WooP0Blocked('recognized_payment_requires_review','conflict');
        }
    }
}
