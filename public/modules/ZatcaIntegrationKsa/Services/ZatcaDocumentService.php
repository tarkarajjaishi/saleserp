<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Sale;
use App\Models\Returns;
use Corecave\Zatca\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\ZatcaIntegrationKsa\Contracts\ZatcaEngine;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaEgsUnit;
use RuntimeException;

class ZatcaDocumentService
{
    private const INITIAL_HASH = 'NWZlY2ViNjZmZmMzNmY3Y2QzOTAzNmQ5MmUyOWZjNjBlOTA4ODNlMTNkNjUwNWQ2Njc0N2ZhZDc2YzM4OWQ1MA==';

    private ?string $lastProcessingError = null;

    public function __construct(
        private readonly ZatcaModeService $mode,
        private readonly ZatcaSaleSnapshotFactory $snapshots,
        private readonly ZatcaEngine $engine
    ) {
    }

    public function createAndSubmitSale(Sale $sale): ?ZatcaDocument
    {
        $this->lastProcessingError = null;
        if (! $this->mode->isPhase2() || ! in_array((int) $sale->sale_status, [1, 5], true)) {
            return null;
        }

        try {
            return $this->processingLock((int) $sale->warehouse_id)
                ->block((int) config('zatcaintegrationksa.processing_lock_wait_seconds', 120), function () use ($sale): ZatcaDocument {
                $document = $this->createForSale($sale);

                return $this->submit($document);
            });
        } catch (\Throwable $exception) {
            $this->lastProcessingError = $exception->getMessage();
            Log::error('ZATCA Phase 2 sale processing failed', [
                'sale_id' => $sale->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return Schema::hasTable('zatca_ksa_documents') ? ZatcaDocument::query()
                ->where('source_type', 'sale')
                ->where('source_id', $sale->getKey())
                ->first() : null;
        }
    }

    public function createAndSubmitReturn(Returns $return): ?ZatcaDocument
    {
        $this->lastProcessingError = null;
        if (! $this->mode->isPhase2()) {
            return null;
        }

        try {
            return $this->processingLock((int) $return->warehouse_id)
                ->block((int) config('zatcaintegrationksa.processing_lock_wait_seconds', 120), function () use ($return): ZatcaDocument {
                $document = $this->createForReturn($return);

                return $this->submit($document);
            });
        } catch (\Throwable $exception) {
            $this->lastProcessingError = $exception->getMessage();
            Log::error('ZATCA Phase 2 return processing failed', [
                'return_id' => $return->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return Schema::hasTable('zatca_ksa_documents') ? ZatcaDocument::query()
                ->where('source_type', 'return')
                ->where('source_id', $return->getKey())
                ->first() : null;
        }
    }

    public function createForSale(Sale $sale): ZatcaDocument
    {
        $existing = ZatcaDocument::query()
            ->where('source_type', 'sale')
            ->where('source_id', $sale->getKey())
            ->first();
        if ($existing) {
            return $existing;
        }

        $snapshot = $this->snapshots->make($sale);

        return DB::transaction(function () use ($sale, $snapshot): ZatcaDocument {
            $egs = ZatcaEgsUnit::query()
                ->where('warehouse_id', $sale->warehouse_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $egs || ! $egs->isProductionReady()) {
                throw new RuntimeException('No production-ready ZATCA EGS is configured for this warehouse.');
            }
            if ($egs->activation_at === null || $egs->activation_at->isFuture()) {
                throw new RuntimeException('The warehouse EGS has not reached its scheduled activation time.');
            }

            $blocking = $egs->documents()
                ->whereNull('invoice_hash')
                ->whereIn('status', ['pending', 'signing', 'retryable_failure'])
                ->oldest('icv')
                ->first();
            if ($blocking) {
                throw new RuntimeException("ZATCA hash-chain processing is waiting for document {$blocking->invoice_number}. Resolve it before issuing another invoice.");
            }

            $icv = (int) $egs->current_icv + 1;
            $egs->update(['current_icv' => $icv]);

            return ZatcaDocument::query()->create([
                'uuid' => (string) Str::uuid(),
                'egs_unit_id' => $egs->getKey(),
                'warehouse_id' => $sale->warehouse_id,
                'source_type' => 'sale',
                'source_id' => $sale->getKey(),
                'invoice_number' => $sale->reference_no,
                'document_type' => 'invoice',
                'invoice_subtype' => $snapshot['invoice_subtype'],
                'environment' => $egs->environment,
                'icv' => $icv,
                'previous_hash' => $egs->previous_invoice_hash ?: self::INITIAL_HASH,
                'status' => 'pending',
                'snapshot' => $snapshot,
            ]);
        }, 3);
    }

    public function createForReturn(Returns $return): ZatcaDocument
    {
        $existing = ZatcaDocument::query()
            ->where('source_type', 'return')
            ->where('source_id', $return->getKey())
            ->first();
        if ($existing) {
            return $existing;
        }

        $snapshot = $this->snapshots->makeReturn($return);

        return DB::transaction(function () use ($return, $snapshot): ZatcaDocument {
            $egs = ZatcaEgsUnit::query()
                ->where('warehouse_id', $return->warehouse_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            if (! $egs || ! $egs->isProductionReady()) {
                throw new RuntimeException('No production-ready ZATCA EGS is configured for the return warehouse.');
            }
            if (($snapshot['original_environment'] ?? null) !== $egs->environment) {
                throw new RuntimeException('The return and its original fiscal invoice must use the same ZATCA environment.');
            }
            if ($egs->activation_at === null || $egs->activation_at->isFuture()) {
                throw new RuntimeException('The warehouse EGS has not reached its scheduled activation time.');
            }

            $blocking = $egs->documents()
                ->whereNull('invoice_hash')
                ->whereIn('status', ['pending', 'signing', 'retryable_failure'])
                ->oldest('icv')
                ->first();
            if ($blocking) {
                throw new RuntimeException("ZATCA hash-chain processing is waiting for document {$blocking->invoice_number}.");
            }

            $icv = (int) $egs->current_icv + 1;
            $egs->update(['current_icv' => $icv]);

            return ZatcaDocument::query()->create([
                'uuid' => (string) Str::uuid(),
                'egs_unit_id' => $egs->getKey(),
                'warehouse_id' => $return->warehouse_id,
                'source_type' => 'return',
                'source_id' => $return->getKey(),
                'invoice_number' => $return->reference_no,
                'document_type' => 'credit_note',
                'invoice_subtype' => $snapshot['invoice_subtype'],
                'environment' => $egs->environment,
                'icv' => $icv,
                'previous_hash' => $egs->previous_invoice_hash ?: self::INITIAL_HASH,
                'status' => 'pending',
                'snapshot' => $snapshot,
            ]);
        }, 3);
    }

    public function submit(ZatcaDocument $document): ZatcaDocument
    {
        if ($document->isAccepted()) {
            return $document;
        }
        if ($document->status === 'rejected') {
            return $document;
        }

        try {
            // Count the whole processing attempt, including signing failures and
            // worker exits before transport, so automated retries remain bounded.
            $document->refresh()->increment('attempts');
            $egs = $document->egsUnit;
            if (blank($document->signed_xml)) {
                $document->update(['status' => 'signing']);
                $signed = $this->engine->signDocument($document, $egs);

                DB::transaction(function () use ($document, $egs, $signed): void {
                    $lockedEgs = ZatcaEgsUnit::query()->lockForUpdate()->findOrFail($egs->getKey());
                    $document->update([
                        'unsigned_xml' => $signed['unsignedXml'],
                        'signed_xml' => $signed['signedXml'],
                        'invoice_hash' => $signed['hash'],
                        'qr_code' => $signed['qrCode'],
                        'status' => 'signed',
                        'last_error' => null,
                    ]);
                    $lockedEgs->update(['previous_invoice_hash' => $signed['hash']]);
                });
            }

            $document->update(['status' => 'submitting', 'submitted_at' => now()]);
            $result = $this->engine->submitDocument($document->fresh(), $egs->fresh());
            $warnings = $result['warnings'] ?? [];
            // Keep the legal outcome canonical. Warnings are stored separately
            // and rendered as "Reported/Cleared with warnings" in the UI.
            $status = $result['status'];

            $document->update([
                'status' => $status,
                'signed_xml' => $result['signed_xml'],
                'cleared_xml' => $result['cleared_xml'],
                'qr_code' => $result['qr_code'],
                'zatca_response' => $this->withoutSecrets($result['response']),
                'warnings' => $warnings,
                'errors' => $result['errors'] ?? [],
                'last_error' => $result['accepted'] ? null : 'ZATCA rejected the document. Review the validation errors in the document log.',
                'accepted_at' => $result['accepted'] ? now() : null,
            ]);
        } catch (\Throwable $exception) {
            $code = $exception instanceof ApiException ? $exception->getCode() : 0;
            $retryable = $code === 0 || $code === 429 || $code >= 500;
            $document->update([
                'status' => $retryable ? 'retryable_failure' : 'rejected',
                'errors' => $exception instanceof ApiException ? $exception->getZatcaErrors() : [],
                'warnings' => $exception instanceof ApiException ? $exception->getZatcaWarnings() : [],
                'last_error' => Str::limit($exception->getMessage(), 2000, ''),
            ]);
            report($exception);
        }

        return $document->fresh();
    }

    public function retryDocument(ZatcaDocument $document, bool $automatic = false): ZatcaDocument
    {
        return $this->processingLock((int) $document->warehouse_id)->block(
            (int) config('zatcaintegrationksa.processing_lock_wait_seconds', 120),
            function () use ($document, $automatic): ZatcaDocument {
                $current = $document->fresh();
                if (!$current) { throw new RuntimeException('The fiscal document is no longer available.'); }
                // Another worker may have processed this candidate while this
                // worker waited for the lock. Do not bypass backoff or the cap.
                if ($automatic && !(new ZatcaRetryPolicy)->eligible($current)) { return $current; }
                return $this->submit($current);
            }
        );
    }

    public function lastProcessingError(): ?string
    {
        return $this->lastProcessingError;
    }

    private function withoutSecrets(array $response): array
    {
        unset($response['binarySecurityToken'], $response['secret']);

        return $response;
    }

    private function processingLock(int $warehouseId): \Illuminate\Contracts\Cache\Lock
    {
        $database = (string) DB::connection()->getDatabaseName();

        return (new ZatcaProcessingLock)->forWarehouse($database, $warehouseId);
    }
}
