<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Carbon\Carbon;
use Corecave\Zatca\Contracts\InvoiceInterface;
use Corecave\Zatca\Enums\VatCategory;
use Corecave\Zatca\Invoice\Invoice;
use InvalidArgumentException;

/** Keeps XML and QR monetary values on the same document-adjustment contract. */
class ZatcaAdjustedInvoice extends Invoice
{
    public function __construct(InvoiceInterface $source, private readonly array $adjustments)
    {
        if ($source->getCurrency() !== 'SAR' || $source->getHash() !== null) {
            throw new InvalidArgumentException('Adjustments require an unsigned SAR invoice.');
        }
        parent::__construct(
            $source->getUuid(), $source->getInvoiceNumber(), $source->getType(), $source->getSubType(),
            Carbon::instance($source->getIssueDate()), $source->getSeller(), $source->getIcv(),
            $source->getPreviousInvoiceHash(), $source->getBuyer(),
            $source->getSupplyDate() ? Carbon::instance($source->getSupplyDate()) : null,
            $source->getCurrency(), $source->getPaymentMethodEnum(), $source->getPaymentTerms(),
            $source->getOriginalInvoiceReference(), $source->getInstructionNote(), $source->getNotes()
        );
        foreach ($source->getLineItems() as $line) {
            $this->addLineItem(clone $line);
        }
        $this->amounts(); // Fail before XML generation on unsupported categories/data.
    }

    public function adjustments(): array { return $this->adjustments; }

    public function amounts(): array
    {
        $lines = [];
        foreach ($this->getLineItems() as $line) {
            if ($line->getVatCategory() !== VatCategory::STANDARD) {
                throw new InvalidArgumentException('Document adjustment support currently requires standard-rated lines.');
            }
            $lines[] = ['taxable_amount' => number_format($line->getSubtotal(), 2, '.', ''),
                'vat_rate' => number_format($line->getVatRate(), 2, '.', '')];
        }

        return (new ZatcaAdjustmentCalculator)->calculate($lines, $this->adjustments);
    }

    public function getTotalVat(): float { return (float) $this->amounts()['vat_total']; }
    public function getTotalWithVat(): float { return (float) $this->amounts()['tax_inclusive_amount']; }
    public function getTotalDiscount(): float { return (float) $this->amounts()['allowance_total']; }

    public function getVatBreakdown(): array
    {
        return array_map(static fn (array $group): array => [
            'category' => VatCategory::STANDARD, 'rate' => (float) $group['vat_rate'],
            'taxable_amount' => (float) $group['taxable_amount'], 'tax_amount' => (float) $group['vat_amount'],
            'exemption_reason' => null,
        ], $this->amounts()['vat_breakdown']);
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), ['document_adjustments' => $this->adjustments, 'document_totals' => $this->amounts()]);
    }
}
