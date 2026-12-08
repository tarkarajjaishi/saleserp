<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Sale;
use Illuminate\Support\Facades\Schema;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use RuntimeException;
use Salla\ZATCA\GenerateQrCode;
use Salla\ZATCA\Tags\InvoiceDate;
use Salla\ZATCA\Tags\InvoiceTaxAmount;
use Salla\ZATCA\Tags\InvoiceTotalAmount;
use Salla\ZATCA\Tags\Seller;
use Salla\ZATCA\Tags\TaxNumber;

class ZatcaQrResolver
{
    public function __construct(private readonly ZatcaModeService $mode)
    {
    }

    public function forSale(Sale $sale): string
    {
        return match ($this->mode->current()) {
            ZatcaModeService::PHASE_1 => $this->phase1($sale),
            ZatcaModeService::PHASE_2 => $this->phase2($sale),
            default => (string) $sale->reference_no,
        };
    }

    private function phase1(Sale $sale): string
    {
        return GenerateQrCode::fromArray([
            new Seller((string) config('company_name')),
            new TaxNumber((string) config('vat_registration_number')),
            new InvoiceDate($sale->created_at->format('Y-m-d\TH:i:s')),
            new InvoiceTotalAmount(number_format((float) $sale->grand_total, 4, '.', '')),
            new InvoiceTaxAmount(number_format((float) ($sale->total_tax + $sale->order_tax), 4, '.', '')),
        ])->toBase64();
    }

    private function phase2(Sale $sale): string
    {
        return $this->forFiscalSale($sale);
    }

    public function forFiscalSale(Sale $sale): string
    {
        if (! Schema::hasTable('zatca_ksa_documents')) {
            throw new RuntimeException('ZATCA Phase 2 is selected, but its database migration has not been installed.');
        }

        $document = ZatcaDocument::query()
            ->where('source_type', 'sale')
            ->where('source_id', $sale->getKey())
            ->latest('id')
            ->first();

        if (! $document) {
            throw new RuntimeException('No Phase 2 fiscal document exists for this sale.');
        }

        return $this->qrForDocument($document);
    }

    public function qrForDocument(ZatcaDocument $document): string
    {

        // Simplified/B2C invoices are signed and supplied to the buyer at issue
        // time, then reported within the allowed reporting window. A temporary
        // network failure must not discard their already-signed Phase 2 QR.
        $canPrint = $document->invoice_subtype === 'simplified'
            ? filled($document->signed_xml) && filled($document->qr_code) && $document->status !== 'rejected'
            : $document->isCleared() && filled($document->cleared_xml) && filled($document->qr_code);

        if (! $canPrint) {
            $detail = $document->last_error ? ' '.$document->last_error : '';
            throw new RuntimeException('This Phase 2 invoice is not ready to be issued or printed.'.$detail);
        }

        $xml = $document->invoice_subtype === 'simplified'
            ? $document->signed_xml : $document->cleared_xml;
        try {
            (new ZatcaQrIntegrity)->assertMatches($xml, $document->qr_code);
        } catch (RuntimeException $exception) {
            throw new RuntimeException('This Phase 2 invoice QR is not ready to be issued or printed.', 0, $exception);
        }

        return $document->qr_code;
    }
}
