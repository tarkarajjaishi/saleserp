<?php

namespace Modules\ZatcaIntegrationKsa\Console;

use Illuminate\Console\Command;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use Modules\ZatcaIntegrationKsa\Services\ZatcaDocumentService;
use Modules\ZatcaIntegrationKsa\Services\ZatcaHostingReadiness;
use Modules\ZatcaIntegrationKsa\Services\ZatcaRetryPolicy;

class RetryZatcaDocuments extends Command
{
    protected $signature = 'zatca:retry-pending {--limit= : Maximum documents to process}';

    protected $description = 'Retry due ZATCA documents in hash-chain order';

    public function handle(ZatcaDocumentService $documents): int
    {
        $limit = max(1, min(
            (int) ($this->option('limit') ?: config('zatcaintegrationksa.retry.batch_size', 50)),
            500
        ));
        $recovery = app(\Modules\ZatcaIntegrationKsa\Services\ZatcaReturnDispatchRecovery::class)->run($limit);
        if ($recovery['attempted'] > 0) {
            $this->info("Recovered {$recovery['documents_created']} fiscal return document(s) from {$recovery['attempted']} committed request(s).");
        }
        if ($recovery['needs_attention'] > 0) {
            $this->warn("{$recovery['needs_attention']} committed fiscal return(s) still have no ZATCA document. Inspect return-request recovery attempts and configuration; do not create another refund.");
        }
        // Recovery and ordinary retries share the command's processing budget.
        $limit = max(0, $limit - $recovery['attempted']);
        $policy = new ZatcaRetryPolicy;
        $staleBefore = now()->subSeconds($policy->staleSeconds());
        $retryBefore = now()->subSeconds($policy->minimumDelay());
        $maxAttempts = $policy->maxAttempts();

        $due = $limit === 0 ? collect() : ZatcaDocument::query()
            ->where('attempts', '<', $maxAttempts)
            ->where(function ($query) use ($staleBefore, $retryBefore): void {
                $query->where(function ($query) use ($retryBefore): void {
                    $query->where('status', 'retryable_failure')
                        ->where('updated_at', '<=', $retryBefore);
                })->orWhere(function ($query) use ($staleBefore): void {
                    // A worker may exit while signing, before XML is persisted.
                    // The warehouse lock serializes recovery with new invoices.
                    $query->whereIn('status', ['pending', 'signing', 'signed', 'submitting'])
                        ->where('updated_at', '<=', $staleBefore);
                });
            })
            ->orderBy('egs_unit_id')
            ->orderBy('icv')
            ->orderBy('id')
            // Scan past candidates still in exponential backoff: a fixed first
            // page must not indefinitely starve a due document in a later EGS.
            ->lazy(200)
            ->filter(fn (ZatcaDocument $document): bool => $policy->eligible($document))
            ->take($limit)->collect();

        $accepted = 0;
        foreach ($due as $document) {
            $result = $documents->retryDocument($document, automatic: true);
            if ($result->isAccepted()) {
                $accepted++;
            }
        }

        $this->info("Processed {$due->count()} ZATCA document(s); {$accepted} accepted.");
        $exhausted = ZatcaDocument::query()->whereIn('status', ZatcaRetryPolicy::STATUSES)
            ->where('attempts', '>=', $maxAttempts)->count();
        if ($exhausted > 0) {
            $this->warn("{$exhausted} ZATCA document(s) reached the automatic retry limit. Review the original documents; do not recreate their sales or refunds. An authorized manual retry is available after resolving the cause.");
        }

        if (! app(ZatcaHostingReadiness::class)->recordRetryCompletion()) {
            $this->warn('Retry processing completed, but the hosting dashboard heartbeat could not be saved. Check the configured ZATCA cache store.');
        }

        return self::SUCCESS;
    }
}
