<?php
namespace Modules\Woocommerce\Services\P0;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Woocommerce\Contracts\WooCommerceClientFactory;
use Modules\Woocommerce\Exceptions\WooP0Blocked;
use Modules\Woocommerce\Models\WoocommerceSetting;

final class WooStockPublisher
{
    public function __construct(private WooCommerceClientFactory $clients,private WooP0Policy $policy,private WooReconciliation $reconcile) {}
    public function publish(int $mappingId): object
    {
        $key=substr('woo-stock:'.hash('sha256',DB::connection()->getDatabaseName().':'.$mappingId),0,64);
        if (!(int)DB::selectOne('SELECT GET_LOCK(?,0) AS acquired',[$key])->acquired) return (object)['state'=>'pending','code'=>'publisher_busy'];
        try { return $this->run($mappingId); }
        finally { DB::selectOne('SELECT RELEASE_LOCK(?) AS released',[$key]); }
    }
    private function run(int $mappingId): object
    {
        // Test fixtures may own one ambient rollback transaction; business transactions may not publish.
        if (DB::transactionLevel() > (app()->runningUnitTests() ? 1 : 0)) throw new \LogicException('Stock publication must run after the local transaction commits.');
        $claim=(string)Str::uuid();$map=DB::table('woo_p0_product_maps')->find($mappingId);abort_unless($map,404);
        DB::table('woo_p0_stock')->insertOrIgnore(['mapping_id'=>$mappingId,'generation'=>1,'state'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        $work=DB::transaction(function() use($mappingId,$claim) {
            $work=DB::table('woo_p0_stock')->where('mapping_id',$mappingId)->lockForUpdate()->first();
            if (($work->claim && $work->lease_until && \Carbon\Carbon::parse($work->lease_until)->isFuture()) || $work->attempts>=5 || ($work->next_attempt_at && \Carbon\Carbon::parse($work->next_attempt_at)->isFuture())) return $work;
            DB::table('woo_p0_stock')->where('mapping_id',$mappingId)->update(['claim'=>$claim,'lease_until'=>now()->addMinutes(5),'state'=>'publishing','attempts'=>$work->attempts+1,'updated_at'=>now()]);
            $work->claim=$claim;return $work;
        });
        if ($work->claim!==$claim) return $work;
        try {
            $setting=WoocommerceSetting::findOrFail($map->setting_id);$profile=$this->policy->profile($setting);$this->policy->actor($setting,$profile);
            if (!$profile->stock_enabled || !$map->baseline_reviewed_at) throw new WooP0Blocked('stock_baseline_required');
            $scan=$this->reconcile->scan($setting->id);
            if ($scan->state!=='complete') throw new WooP0Blocked('catchup_incomplete');
            // Conservative whole-connection gate: unknown or unimported demand freezes publication.
            if (DB::table('woo_p0_orders')->where('setting_id',$setting->id)->where('state','!=','committed')->exists()) throw new WooP0Blocked('unresolved_order_demand');
            $map=DB::table('woo_p0_product_maps')->find($mappingId);[$product,$variant,$unit,$stock]=$this->policy->local($map);
            $latest=DB::table('woo_p0_stock')->where('mapping_id',$mappingId)->first();
            if ($latest->claim!==$claim) throw new WooP0Blocked('stock_lease_lost','retryable');
            $generation=$latest->generation;$target=max(0,(int)floor((float)$stock->qty)-(int)$map->safety_buffer);
            $client=$this->clients->make($setting);$resource=$this->policy->resource($map);
            $remote=WooP0Policy::array($client->get($resource));$this->policy->remote($map,$remote);$observed=(int)$remote['stock_quantity'];
            $lastAttempt=$latest->target_qty;
            if ($observed!==$target && $observed!==(int)$map->observed_remote_qty && !($latest->code==='remote_outcome_unknown' && $lastAttempt!==null && $observed===(int)$lastAttempt)) throw new WooP0Blocked('stock_divergence_requires_review');
            $setting->refresh();$freshProfile=$this->policy->profile($setting);
            if (!$freshProfile->stock_enabled || $freshProfile->version!==$profile->version) throw new WooP0Blocked('configuration_changed');
            DB::table('woo_p0_stock')->where('mapping_id',$mappingId)->where('claim',$claim)->update(['target_qty'=>$target,'observed_qty'=>$observed,'code'=>'remote_outcome_unknown','updated_at'=>now()]);
            if ($observed!==$target) $client->put($resource,['stock_quantity'=>$target]);
            $verified=WooP0Policy::array($client->get($resource));$this->policy->remote($map,$verified);
            if ((int)$verified['stock_quantity']!==$target) throw new WooP0Blocked('stock_readback_divergence');
            DB::transaction(function() use($map,$claim,$generation,$target) {
                $locked=DB::table('woo_p0_stock')->where('mapping_id',$map->id)->lockForUpdate()->first();
                if ($locked->claim!==$claim) return;
                DB::table('woo_p0_product_maps')->where('id',$map->id)->where('version',$map->version)->update(['observed_remote_qty'=>$target,'updated_at'=>now()]);
                DB::table('woo_p0_stock')->where('mapping_id',$map->id)->update(['published_generation'=>$generation,'state'=>$locked->generation==$generation?'verified':'pending','code'=>null,'claim'=>null,'lease_until'=>null,'attempts'=>0,'next_attempt_at'=>null,'observed_qty'=>$target,'verified_at'=>now(),'updated_at'=>now()]);
            });
        } catch (\Throwable $e) {
            DB::table('woo_p0_stock')->where('mapping_id',$mappingId)->where('claim',$claim)->update(['state'=>$e instanceof WooP0Blocked?'blocked':'retryable','code'=>$e instanceof WooP0Blocked?$e->reason:'remote_outcome_unknown','claim'=>null,'lease_until'=>null,'next_attempt_at'=>$e instanceof WooP0Blocked?null:now()->addSeconds(30),'updated_at'=>now()]);
        }
        return DB::table('woo_p0_stock')->where('mapping_id',$mappingId)->first();
    }
}
