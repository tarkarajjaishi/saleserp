<?php

namespace Modules\Woocommerce\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Modules\Woocommerce\Models\WooCommerceWebhookReceipt;

class ProcessWooCommerceWebhookReceipt implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public function __construct(public readonly int $receiptId, public readonly string $claim) {}

    public function uniqueId(): string
    {
        return (string) $this->receiptId;
    }

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function middleware(): array
    {
        $receipt = WooCommerceWebhookReceipt::query()->find($this->receiptId);
        $key = $receipt ? implode(':', [$receipt->woocommerce_setting_id, $receipt->topic, $receipt->external_entity_id ?: 'none']) : 'missing:'.$this->receiptId;
        return [(new WithoutOverlapping('woocommerce-webhook:'.$key))->releaseAfter(30)->expireAfter(300)];
    }

    public function handle(): void
    {
        $updated = WooCommerceWebhookReceipt::query()
            ->whereKey($this->receiptId)
            ->where('recovery_claim', $this->claim)
            ->where('status', 'queued')
            ->update([
            'status' => 'processing',
            'attempt_count' => \DB::raw('attempt_count + 1'),
            'last_attempted_at' => now(),
            'processing_heartbeat_at' => now(),
        ]);
        if (!$updated) return;
        $receipt=WooCommerceWebhookReceipt::findOrFail($this->receiptId);
        if ($receipt->event==='deleted' || !ctype_digit((string)$receipt->external_entity_id)) {
            $receipt->update(['status'=>'failed_terminal','failure_code'=>'deleted_order_requires_review','failure_message'=>'No automated cancellation or replacement sale is authorized.','recovery_claim'=>null]);
            if (ctype_digit((string)$receipt->external_entity_id) && (int)$receipt->external_entity_id>0) \DB::transaction(function() use($receipt) {
                \Modules\Woocommerce\Models\WoocommerceSetting::whereKey($receipt->woocommerce_setting_id)->lockForUpdate()->firstOrFail();
                \DB::table('woo_p0_orders')->insertOrIgnore(['setting_id'=>$receipt->woocommerce_setting_id,'remote_id'=>$receipt->external_entity_id,'state'=>'conflict','created_at'=>now(),'updated_at'=>now()]);
                \Modules\Woocommerce\Models\WooP0Order::where('setting_id',$receipt->woocommerce_setting_id)->where('remote_id',$receipt->external_entity_id)->lockForUpdate()->firstOrFail()
                    ->update(['state'=>'conflict','code'=>'deleted_order_requires_review','claim'=>null,'lease_until'=>null]);
            });
            return;
        }
        $order=app(\Modules\Woocommerce\Services\P0\WooOrderProcessor::class)->process((int)$receipt->woocommerce_setting_id,(int)$receipt->external_entity_id,$receipt->id,$this->claim);
        $retry=in_array($order->state,['processing','pending','retryable'],true);
        WooCommerceWebhookReceipt::whereKey($receipt->id)->where('recovery_claim',$this->claim)->update([
            'status'=>$order->state==='committed'?'processed':($retry?'failed_retryable':'failed_terminal'),
            'failure_code'=>$order->state==='committed'?null:($order->code??'business_processing_in_progress'),
            'failure_message'=>$order->state==='committed'?null:'See Woo P0 business activity for order '.$order->remote_id.'.',
            'processed_at'=>$order->state==='committed'?now():null,'recovery_claim'=>null,'recovery_claimed_at'=>null,
            'next_attempt_at'=>$retry?now()->addSeconds(30):null,'processing_heartbeat_at'=>now(),
        ]);
    }

    public function failed(?\Throwable $exception): void
    {
        WooCommerceWebhookReceipt::query()->whereKey($this->receiptId)->where('recovery_claim', $this->claim)->update([
            'status' => 'failed_terminal',
            'failure_code' => 'processing_attempts_exhausted',
            'failure_message' => 'Webhook processing exhausted its bounded retry policy.',
            'processing_heartbeat_at' => null,
        ]);
    }
}
