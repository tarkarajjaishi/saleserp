<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Returns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** Recover only committed fiscal request records, never guess from ordinary returns. */
class ZatcaReturnDispatchRecovery
{
    public function run(int $limit): array
    {
        if (!Schema::hasTable('zatca_return_requests') || !app(ZatcaModeService::class)->isPhase2()) {
            return ['attempted' => 0, 'documents_created' => 0, 'needs_attention' => 0];
        }
        $limit = max(1, min($limit, 500));
        $max = max(1, (int) config('zatcaintegrationksa.retry.max_attempts', 12));
        $minimum = max(1, (int) config('zatcaintegrationksa.retry.minimum_delay_seconds', 60));
        $maximum = max($minimum, (int) config('zatcaintegrationksa.retry.maximum_delay_seconds', 21600));
        $stale = now()->subSeconds(max(1, (int) config('zatcaintegrationksa.retry.stale_after_seconds', 300)));
        $candidates = $this->missing()->where('r.created_at', '<=', $stale)->where('r.recovery_attempts', '<', $max)
            ->orderBy('r.id')->limit(min($limit * 4, 1000))->get(['r.*']);
        $attempted = $created = 0;
        foreach ($candidates as $candidate) {
            if ($attempted >= $limit) { break; }
            $delay = min($minimum * (2 ** min(max((int) $candidate->recovery_attempts - 1, 0), 10)), $maximum);
            if ($candidate->recovery_attempted_at && \Carbon\Carbon::parse($candidate->recovery_attempted_at)->gt(now()->subSeconds($delay))) { continue; }
            // Claim by compare-and-update: overlapping commands cannot claim the same
            // attempt. Existing per-warehouse document locks still serialize signing.
            $claim = DB::table('zatca_return_requests')->where('id', $candidate->id)
                ->where('recovery_attempts', $candidate->recovery_attempts)
                ->update(['recovery_attempts' => $candidate->recovery_attempts + 1, 'recovery_attempted_at' => now()]);
            if (!$claim) { continue; }
            $attempted++;
            try {
                $return = Returns::find($candidate->return_id);
                if (!$return || (int) $return->sale_id !== (int) $candidate->sale_id) {
                    throw new \RuntimeException('Committed fiscal return is unavailable or has inconsistent source identity.');
                }
                $document = app(ZatcaDocumentService::class)->createAndSubmitReturn($return);
                if ($document !== null) { $created++; }
            } catch (\Throwable $exception) {
                // No credentials, payloads or buyer details in recovery diagnostics.
                Log::warning('ZATCA committed return requires dispatch recovery review', ['return_id' => $candidate->return_id, 'exception' => get_class($exception)]);
            }
        }
        $attention = $this->missing()->where('r.created_at', '<=', $stale)->count();
        return ['attempted' => $attempted, 'documents_created' => $created, 'needs_attention' => $attention];
    }

    private function missing(): \Illuminate\Database\Query\Builder
    {
        return DB::table('zatca_return_requests as r')->whereNotNull('r.return_id')
            ->whereNotExists(fn ($query) => $query->selectRaw(1)->from('zatca_ksa_documents as d')
                ->where('d.source_type', 'return')->whereColumn('d.source_id', 'r.return_id'));
    }
}
