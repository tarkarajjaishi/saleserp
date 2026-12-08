<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Carbon\CarbonInterface;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;

/** One policy for candidate selection and the recheck under the warehouse lock. */
class ZatcaRetryPolicy
{
    public const STATUSES = ['pending', 'signing', 'signed', 'submitting', 'retryable_failure'];

    public function maxAttempts(): int { return max(1, (int) config('zatcaintegrationksa.retry.max_attempts', 12)); }
    public function minimumDelay(): int { return max(1, (int) config('zatcaintegrationksa.retry.minimum_delay_seconds', 60)); }
    public function staleSeconds(): int { return max(1, (int) config('zatcaintegrationksa.retry.stale_after_seconds', 300)); }

    public function eligible(ZatcaDocument $document, ?CarbonInterface $at = null): bool
    {
        if (!in_array($document->status, self::STATUSES, true) || $document->attempts >= $this->maxAttempts()
            || $document->updated_at === null) { return false; }
        $delay = $this->staleSeconds();
        if ($document->status === 'retryable_failure') {
            $maximum = max($this->minimumDelay(), (int) config('zatcaintegrationksa.retry.maximum_delay_seconds', 21600));
            $delay = min($this->minimumDelay() * (2 ** min(max((int) $document->attempts - 1, 0), 10)), $maximum);
        }
        return $document->updated_at->lte(($at ?? now())->copy()->subSeconds($delay));
    }
}
