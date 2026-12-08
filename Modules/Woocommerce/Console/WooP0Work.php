<?php
namespace Modules\Woocommerce\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Woocommerce\Models\{WoocommerceSetting,WooCommerceWebhookReceipt,WooP0Order};
use Modules\Woocommerce\Services\P0\{WooOrderProcessor,WooStockPublisher,WooReconciliation};
use Modules\Woocommerce\Services\Webhooks\WebhookReceiptRecovery;

class WooP0Work extends Command
{
    protected $signature='woocommerce:p0-work {--limit=20}';
    protected $description='Recover bounded Woo P0 receipts, orders and committed stock publications';
    public function handle(WebhookReceiptRecovery $recovery,WooOrderProcessor $orders,WooStockPublisher $stock,WooReconciliation $reconcile,\Modules\Woocommerce\Contracts\WooCommerceClientFactory $factory): int
    {
        $limit=max(1,min(50,(int)$this->option('limit')));
        $recovery->markStaleProcessingRetryable();
        foreach (WooCommerceWebhookReceipt::whereIn('status',['received','failed_retryable'])->limit($limit)->get() as $receipt) $recovery->redispatch($receipt);
        foreach (DB::table('woo_p0_profiles')->where('enabled',true)->get() as $profile) {
            DB::table('woo_p0_profiles')->where('setting_id',$profile->setting_id)->update(['heartbeat_at'=>now()]);
            $setting=WoocommerceSetting::find($profile->setting_id);
            if (!$setting?->sync_enabled || $setting->webhook_revoked_at) continue;
            if (!$profile->probe_at || \Carbon\Carbon::parse($profile->probe_at)->lt(now()->subMinutes(5))) {
                try { $client=$factory->make($setting);$client->get('orders',['per_page'=>1]);$client->get('products',['per_page'=>1]);$probe='ok'; }
                catch (\Throwable) { $probe='failed'; }
                DB::table('woo_p0_profiles')->where('setting_id',$profile->setting_id)->update(['probe_at'=>now(),'probe_state'=>$probe]);
            }
            $unfinished=DB::table('woo_p0_scans')->where('setting_id',$profile->setting_id)->where('state','!=','complete')->latest('id')->first();
            try { $reconcile->scan($profile->setting_id,$unfinished?->id,1); } catch (\Throwable) { /* Probe/business states retain the failure; other connections remain bounded. */ }
            foreach (WooP0Order::where('setting_id',$profile->setting_id)->whereIn('state',['pending','retryable','processing'])->where('attempts','<',5)->limit($limit)->get() as $order) $orders->process($profile->setting_id,$order->remote_id);
            if ($profile->stock_enabled) {
                $ids=DB::table('woo_p0_stock as s')->join('woo_p0_product_maps as m','m.id','=','s.mapping_id')->where('m.setting_id',$profile->setting_id)
                    ->whereColumn('s.generation','>','s.published_generation')->where('s.attempts','<',5)->where('s.state','!=','blocked')->limit($limit)->pluck('m.id');
                foreach ($ids as $id) $stock->publish($id);
            }
        }
        $this->info('Bounded recovery pass completed; inspect business and publication states.');return self::SUCCESS;
    }
}
