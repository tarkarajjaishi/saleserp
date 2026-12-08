<?php
namespace Modules\Woocommerce\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Woocommerce\Models\{WoocommerceSetting,WooP0Order,WoocommerceSyncLog};
use Modules\Woocommerce\Contracts\WooCommerceClientFactory;
use Modules\Woocommerce\Services\P0\{WooP0Policy,WooOrderProcessor,WooStockPublisher,WooReconciliation};

class WooP0Controller extends Controller
{
    private function setting(): WoocommerceSetting
    {
        abort_if(config('database.connections.saleprosaas_landlord'),422,'P0 single-business profile required.');
        abort_unless(app(\App\Services\WarehouseAccessService::class)->isGlobal(auth()->user()),403);
        return WoocommerceSetting::latest()->firstOrFail();
    }
    private function audit(string $operation,array $ids): void
    {
        WoocommerceSyncLog::create(['sync_type'=>'p0','operation'=>$operation,'records'=>json_encode($ids),'synced_by'=>auth()->id()]);
    }
    public function index()
    {
        $setting=$this->setting();$profile=DB::table('woo_p0_profiles')->where('setting_id',$setting->id)->first();
        $orders=WooP0Order::where('setting_id',$setting->id)->latest('updated_at')->paginate(30);
        $maps=DB::table('woo_p0_product_maps')->where('setting_id',$setting->id)->get();
        $stock=DB::table('woo_p0_stock')->whereIn('mapping_id',$maps->pluck('id'))->get();
        $scans=DB::table('woo_p0_scans')->where('setting_id',$setting->id)->latest('id')->limit(10)->get();
        $receiptCounts=DB::table('woocommerce_webhook_receipts')->where('woocommerce_setting_id',$setting->id)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
        $blocked=WooP0Order::where('setting_id',$setting->id)->where('state','!=','committed')->count();
        $health=!$profile?->enabled || !$setting->sync_enabled?'DISABLED':($profile->probe_state==='failed'?'FAILED':'DEGRADED');
        if ($health==='DEGRADED' && !$blocked && $profile->probe_at && \Carbon\Carbon::parse($profile->probe_at)->gt(now()->subMinutes(15)) && $profile->heartbeat_at && \Carbon\Carbon::parse($profile->heartbeat_at)->gt(now()->subMinutes(2))
            && !$stock->contains(fn($s)=>$s->generation>$s->published_generation) && ($receiptCounts['processed']??0)>0 && $scans->first()?->state==='complete') $health='CONNECTED';
        return view('woocommerce::p0',compact('setting','profile','orders','maps','stock','scans','receiptCounts','blocked','health'));
    }
    public function configure(Request $request,WooP0Policy $policy)
    {
        $setting=$this->setting();
        $data=$request->validate(['actor_id'=>'required|integer|exists:users,id','expected_version'=>'required|integer|min:0','cutover_at'=>'required|date_format:Y-m-d\TH:i','cod_credit_limit'=>'required|numeric|min:0|max:999999999','reason'=>'required|string|max:191']);
        DB::transaction(function() use($setting,$request,$data,$policy) {
            $setting=WoocommerceSetting::lockForUpdate()->findOrFail($setting->id);
            $old=DB::table('woo_p0_profiles')->where('setting_id',$setting->id)->lockForUpdate()->first();
            abort_if((int)($old->version??0)!==(int)$data['expected_version'],409,'Configuration changed. Reload and compare before saving.');
            $cutover=\Carbon\CarbonImmutable::parse($data['cutover_at'],'UTC')->format('Y-m-d H:i:s');
            if ($old && WooP0Order::where('setting_id',$setting->id)->exists()) abort_if((int)$old->actor_id!==(int)$data['actor_id'] || $old->cutover_at!==$cutover,422,'Actor/cutover changes need reviewed migration of existing identities.');
            $profile=(object)['actor_id'=>$data['actor_id'],'allow_customer_creation'=>$request->boolean('allow_customer_creation')];$policy->actor($setting,$profile);
            if ($request->boolean('enabled')) abort_unless($setting->sync_enabled && !$setting->webhook_revoked_at && $old?->probe_state==='ok' && $old?->probe_at && \Carbon\Carbon::parse($old->probe_at)->gt(now()->subMinutes(15)),422,'Probe the connection and enable authenticated intake first.');
            if ($request->boolean('enabled') && $request->boolean('stock_enabled')) {
                $maps=DB::table('woo_p0_product_maps')->where('setting_id',$setting->id)->where('enabled',true);
                abort_unless($request->boolean('quiet_window_reviewed') && (clone $maps)->exists() && !(clone $maps)->whereNull('baseline_reviewed_at')->exists(),422,'Review stock baseline and open orders during a controlled checkout quiet window before enabling publication.');
            }
            DB::table('woo_p0_profiles')->updateOrInsert(['setting_id'=>$setting->id],['actor_id'=>$data['actor_id'],'cutover_at'=>$cutover,'cod_credit_limit'=>$data['cod_credit_limit'],
                'allow_customer_creation'=>$request->boolean('allow_customer_creation'),'enabled'=>$request->boolean('enabled'),'stock_enabled'=>$request->boolean('stock_enabled'),'version'=>($old->version??0)+1,'created_at'=>$old->created_at??now(),'updated_at'=>now()]);
            $this->audit('configure',['setting_id'=>$setting->id,'reason'=>$data['reason']]);
        });return back()->with('message','P0 configuration saved. Existing imports are not rewritten.');
    }
    public function probe(WooCommerceClientFactory $factory)
    {
        $setting=$this->setting();abort_unless(DB::table('woo_p0_profiles')->where('setting_id',$setting->id)->exists(),422);
        try { $client=$factory->make($setting);$client->get('orders',['per_page'=>1]);$client->get('products',['per_page'=>1]);$state='ok'; }
        catch(\Throwable) { $state='failed'; }
        DB::table('woo_p0_profiles')->where('setting_id',$setting->id)->update(['probe_at'=>now(),'probe_state'=>$state,'updated_at'=>now()]);
        $this->audit('read_probe',['setting_id'=>$setting->id,'state'=>$state]);return back()->with('message','Read probe '.$state.'. Read access does not certify stock write access.');
    }
    public function mapping(Request $request,WooP0Policy $policy,WooCommerceClientFactory $factory)
    {
        $setting=$this->setting();$data=$request->validate(['remote_product_id'=>'required|integer|min:1','remote_variation_id'=>'required|integer|min:0','product_id'=>'required|integer|min:1',
            'product_variant_id'=>'required|integer|min:0','unit_id'=>'required|integer|min:1','remote_sku'=>'required|string|max:191','safety_buffer'=>'required|integer|min:0','reason'=>'required|string|max:191']);
        $variant=$data['product_variant_id']?\App\Models\ProductVariant::findOrFail($data['product_variant_id']):null;
        $map=(object)($data+['setting_id'=>$setting->id,'warehouse_id'=>$setting->warehouse_id,'variant_id'=>$variant?->variant_id??0,'enabled'=>true]);
        [$product,$localVariant]=$policy->local($map);
        abort_unless(($localVariant?->item_code??$product->code)===$map->remote_sku,422,'Explicit local and remote SKU identity must agree.');
        $remote=WooP0Policy::array($factory->make($setting)->get($policy->resource($map)));$policy->remote($map,$remote);
        DB::transaction(function() use($map,$remote,$data,$request) {
            WoocommerceSetting::whereKey($map->setting_id)->lockForUpdate()->firstOrFail();
            $attributes=(array)$map;unset($attributes['reason']);
            $id=DB::table('woo_p0_product_maps')->insertGetId($attributes+['observed_remote_qty'=>$remote['stock_quantity'],'baseline_reviewed_at'=>$request->boolean('baseline_reviewed')?now():null,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('woo_p0_stock')->insert(['mapping_id'=>$id,'generation'=>1,'created_at'=>now(),'updated_at'=>now()]);$this->audit('mapping_approved',['mapping_id'=>$id,'reason'=>$data['reason']]);
        });return back()->with('message','Explicit mapping approved. No catalog fields were edited.');
    }
    public function retry(Request $request,WooOrderProcessor $orders)
    {
        $setting=$this->setting();$data=$request->validate(['order_id'=>'required|integer|min:1','reason'=>'required|string|max:191']);
        WooP0Order::where('setting_id',$setting->id)->where('remote_id',$data['order_id'])->whereNull('claim')->update(['attempts'=>0,'next_attempt_at'=>null]);
        $result=$orders->process($setting->id,$data['order_id']);$this->audit('order_retry',['order_id'=>$data['order_id'],'state'=>$result->state,'reason'=>$data['reason']]);
        return back()->with('message','Business state: '.$result->state.' / '.$result->code);
    }
    public function baseline(Request $request,WooCommerceClientFactory $factory,WooP0Policy $policy)
    {
        $setting=$this->setting();
        $data=$request->validate(['mapping_id'=>'required|integer|min:1','expected_version'=>'required|integer|min:1','quiet_window_reviewed'=>'accepted','reason'=>'required|string|max:191']);
        $map=DB::table('woo_p0_product_maps')->where('id',$data['mapping_id'])->where('setting_id',$setting->id)->first();abort_unless($map,404);
        $profile=DB::table('woo_p0_profiles')->where('setting_id',$setting->id)->first();abort_unless($profile && !$profile->stock_enabled,422,'Pause stock publication before reviewing a baseline.');
        $key=substr('woo-stock:'.hash('sha256',DB::connection()->getDatabaseName().':'.$map->id),0,64);
        abort_if(DB::selectOne('SELECT IS_USED_LOCK(?) AS owner',[$key])->owner!==null,409,'Wait for the active publisher to finish before reviewing the baseline.');
        $policy->local($map);$remote=WooP0Policy::array($factory->make($setting)->get($policy->resource($map)));$policy->remote($map,$remote);
        DB::transaction(function() use($setting,$data,$map,$remote) {
            WoocommerceSetting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
            $profile=DB::table('woo_p0_profiles')->where('setting_id',$setting->id)->lockForUpdate()->first();abort_if($profile->stock_enabled,409,'Configuration changed.');
            $current=DB::table('woo_p0_product_maps')->where('id',$map->id)->lockForUpdate()->first();
            abort_if((int)$current->version!==(int)$data['expected_version'],409,'Mapping changed. Reload before review.');
            $work=DB::table('woo_p0_stock')->where('mapping_id',$map->id)->lockForUpdate()->first();
            abort_if($work?->claim && $work?->lease_until && \Carbon\Carbon::parse($work->lease_until)->isFuture(),409,'Publication still in progress.');
            DB::table('woo_p0_product_maps')->where('id',$map->id)->update(['version'=>$current->version+1,'observed_remote_qty'=>$remote['stock_quantity'],'baseline_reviewed_at'=>now(),'updated_at'=>now()]);
            DB::table('woo_p0_stock')->where('mapping_id',$map->id)->update(['generation'=>DB::raw('generation+1'),'state'=>'pending','code'=>null,'claim'=>null,'lease_until'=>null,'attempts'=>0,'next_attempt_at'=>null,'updated_at'=>now()]);
            $this->audit('baseline_reviewed',['mapping_id'=>$map->id,'remote_qty'=>$remote['stock_quantity'],'reason'=>$data['reason']]);
        });
        return back()->with('message','Reviewed remote baseline recorded. Local stock was not changed. Catch-up remains required before publication.');
    }
    public function scan(Request $request,WooReconciliation $reconcile)
    {
        $setting=$this->setting();$request->validate(['scan_id'=>'nullable|integer|min:1']);
        $scan=$reconcile->scan($setting->id,$request->integer('scan_id')?:null,1);return back()->with('message','Scan '.$scan->id.': '.$scan->state.'. Business outcomes are listed separately.');
    }
    public function stock(Request $request,WooStockPublisher $publisher)
    {
        $setting=$this->setting();$data=$request->validate(['mapping_id'=>'required|integer|min:1','reason'=>'required|string|max:191']);
        abort_unless(DB::table('woo_p0_product_maps')->where('id',$data['mapping_id'])->where('setting_id',$setting->id)->exists(),404);
        DB::table('woo_p0_stock')->where('mapping_id',$data['mapping_id'])->whereNull('claim')->update(['attempts'=>0,'next_attempt_at'=>null]);
        $result=$publisher->publish($data['mapping_id']);$this->audit('stock_retry',['mapping_id'=>$data['mapping_id'],'state'=>$result->state,'reason'=>$data['reason']]);
        return back()->with('message','Stock publication: '.$result->state.' / '.$result->code);
    }
}
