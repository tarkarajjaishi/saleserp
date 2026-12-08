<?php

namespace App\Console\Commands;

use App\Services\Payment\MpesaService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReconcileMpesaAttempts extends Command
{
    protected $signature = 'mpesa:reconcile {--checkout= : Specific CheckoutRequestID} {--limit=25 : Maximum attempts per run}';
    protected $description = 'Reconcile pending M-Pesa STK requests; successful results without receipt evidence require operator review.';

    public function handle(MpesaService $service): int
    {
        $limit = max(1, min(100, (int) $this->option('limit')));
        $inbox = DB::table('mpesa_callback_inbox')
            ->whereNull('processed_at')
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('mpesa_payment_attempts')
                    ->whereColumn('mpesa_payment_attempts.checkout_request_id', 'mpesa_callback_inbox.checkout_request_id');
            })
            ->orderBy('id')->limit($limit)->get();
        foreach ($inbox as $callback) {
            $payload = json_decode((string) $callback->payload, true);
            DB::table('mpesa_callback_inbox')->where('id', $callback->id)->update([
                'replay_attempts' => DB::raw('replay_attempts + 1'),
                'last_replayed_at' => now(),
                'updated_at' => now(),
            ]);
            if (is_array($payload)) {
                $service->callback(Request::create('/payment/callback/mpesa', 'POST', $payload));
            }
        }
        $query = DB::table('mpesa_payment_attempts')
            ->whereIn('status', ['pending', 'needs_review']);
        if ($this->option('checkout')) {
            $query->where('checkout_request_id', (string) $this->option('checkout'));
        } else {
            $query->where('created_at', '<=', now()->subMinutes(2))
                ->where(function ($q) {
                    $q->whereNull('last_queried_at')
                        ->orWhere('last_queried_at', '<=', now()->subMinutes(10));
                });
        }
        $counts = [];
        foreach ($query->orderBy('last_queried_at')->orderBy('id')->limit($limit)->pluck('checkout_request_id') as $checkoutId) {
            try {
                $status = $service->reconcilePending((string) $checkoutId);
                $counts[$status] = ($counts[$status] ?? 0) + 1;
            } catch (\Throwable $exception) {
                $counts['error'] = ($counts['error'] ?? 0) + 1;
                report($exception);
            }
        }
        $confirmedEcommerce = DB::table('mpesa_payment_attempts')
            ->where('status', 'confirmed')
            ->whereNotNull('ecommerce_payment_attempt_id')
            ->orderBy('id')->limit($limit)->pluck('checkout_request_id');
        foreach ($confirmedEcommerce as $checkoutId) {
            try {
                $status = $service->finalizeConfirmedEcommerce((string) $checkoutId);
                $counts[$status] = ($counts[$status] ?? 0) + 1;
            } catch (\Throwable $exception) {
                $counts['ecommerce_recovery_error'] = ($counts['ecommerce_recovery_error'] ?? 0) + 1;
                report($exception);
            }
        }
        $this->line(json_encode($counts));
        $needsReview = DB::table('mpesa_payment_attempts')->where('status', 'needs_review')->count();
        if ($needsReview) $this->warn($needsReview . ' confirmed STK queries need receipt-based operator reconciliation; do not re-charge customers.');
        return self::SUCCESS;
    }
}
