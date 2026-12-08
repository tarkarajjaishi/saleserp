<?php
namespace Modules\Woocommerce\Services\P0;

use Illuminate\Support\Facades\DB;
use Modules\Woocommerce\Contracts\WooCommerceClientFactory;
use Modules\Woocommerce\Models\WoocommerceSetting;

final class WooReconciliation
{
    public function __construct(private WooCommerceClientFactory $clients,private WooP0Policy $policy,private WooOrderProcessor $orders) {}
    public function scan(int $settingId,?int $scanId=null,int $maxPages=10): object
    {
        $key='woo-scan:'.hash('sha256',DB::connection()->getDatabaseName().':'.$settingId);
        $key=substr($key,0,64);
        if (!(int)DB::selectOne('SELECT GET_LOCK(?,0) AS acquired',[$key])->acquired) return (object)['id'=>$scanId,'state'=>'incomplete','code'=>'scan_busy'];
        try { return $this->run($settingId,$scanId,max(1,min(10,$maxPages))); }
        finally { DB::selectOne('SELECT RELEASE_LOCK(?) AS released',[$key]); }
    }
    private function run(int $settingId,?int $scanId,int $maxPages): object
    {
        $setting=WoocommerceSetting::findOrFail($settingId);$profile=$this->policy->profile($setting);
        if (!$scanId) $scanId=DB::table('woo_p0_scans')->insertGetId(['setting_id'=>$settingId,'state'=>'running','created_at'=>now(),'updated_at'=>now()]);
        $scan=DB::table('woo_p0_scans')->where('id',$scanId)->where('setting_id',$settingId)->first();abort_unless($scan,404);
        if ($scan->state==='complete') return $scan;
        try {
            $client=$this->clients->make($setting);
            for ($n=0;$n<$maxPages;$n++) {
                $page=WooP0Policy::array($client->get('orders',['per_page'=>100,'page'=>$scan->next_page,'orderby'=>'id','order'=>'asc','status'=>'any','dates_are_gmt'=>true,'after'=>\Carbon\CarbonImmutable::parse($profile->cutover_at,'UTC')->subSecond()->format('Y-m-d\TH:i:s')]));
                if (!array_is_list($page)) throw new \RuntimeException('Unexpected page');
                foreach ($page as $order) $this->orders->process($settingId,(int)($order['id']??0));
                $complete=count($page)<100;
                DB::table('woo_p0_scans')->where('id',$scanId)->update(['state'=>$complete?'complete':'running','next_page'=>$scan->next_page+1,
                    'observed_count'=>$scan->observed_count+count($page),'completed_at'=>$complete?now():null,'code'=>null,'updated_at'=>now()]);
                $scan=DB::table('woo_p0_scans')->find($scanId);
                if ($complete) return $scan;
            }
            DB::table('woo_p0_scans')->where('id',$scanId)->update(['state'=>'incomplete','code'=>'page_budget_reached','updated_at'=>now()]);
        } catch (\Throwable) { DB::table('woo_p0_scans')->where('id',$scanId)->update(['state'=>'incomplete','code'=>'remote_page_failure','updated_at'=>now()]); }
        return DB::table('woo_p0_scans')->find($scanId);
    }
}
