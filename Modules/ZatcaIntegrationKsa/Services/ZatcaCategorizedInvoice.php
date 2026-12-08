<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Carbon\Carbon;
use Corecave\Zatca\Contracts\InvoiceInterface;
use Corecave\Zatca\Enums\VatCategory;
use Corecave\Zatca\Invoice\Invoice;
use InvalidArgumentException;

/** Offline categorized adapter. Checkout must supply frozen, verified evidence. */
class ZatcaCategorizedInvoice extends Invoice
{
    private readonly array $plan;

    public function __construct(InvoiceInterface $source, array $plan)
    {
        if ($source->getCurrency() !== 'SAR' || $source->getHash() !== null
            || $source instanceof ZatcaAdjustedInvoice || $source instanceof self) {
            throw new InvalidArgumentException('Categorized pricing requires an unsigned, unadjusted SAR source.');
        }
        $this->plan = match ($plan['version'] ?? null) {
            3 => (new ZatcaCategorizedPricingPlan)->restore($plan),
            4 => (new ZatcaCategorizedChargePricingPlan)->restore($plan),
            default => throw new InvalidArgumentException('Unsupported categorized invoice pricing version.'),
        };
        parent::__construct(
            $source->getUuid(), $source->getInvoiceNumber(), $source->getType(), $source->getSubType(),
            Carbon::instance($source->getIssueDate()), $source->getSeller(), $source->getIcv(),
            $source->getPreviousInvoiceHash(), $source->getBuyer(),
            $source->getSupplyDate() ? Carbon::instance($source->getSupplyDate()) : null,
            $source->getCurrency(), $source->getPaymentMethodEnum(), $source->getPaymentTerms(),
            $source->getOriginalInvoiceReference(), $source->getInstructionNote(), $source->getNotes()
        );
        foreach ($source->getLineItems() as $line) { $this->addLineItem(clone $line); }
        $this->amounts();
    }

    public function amounts(): array
    {
        $expected = array_column($this->plan['original_lines'], null, 'source_line_id');
        $seen = [];
        foreach ($this->getLineItems() as $line) {
            $id = $line->getId();
            $original = $expected[$id] ?? null;
            if ($original === null || isset($seen[$id]) || $line->getVatExemptionReason() !== null
                || $line->getVatCategory()->value !== $original['tax']['category']) {
                throw new InvalidArgumentException('Source line identity/category differs from categorized pricing. Reasons must come from the frozen plan.');
            }
            $seen[$id] = true;
            foreach (['quantity' => [$line->getQuantity(), 6], 'taxable_amount' => [$line->getSubtotal(), 2],
                'vat_rate' => [$line->getVatRate(), 2], 'vat_amount' => [$line->getVatAmount(), 2],
                'line_total' => [$line->getTotal(), 2]] as $key => [$value, $precision]) {
                if (!is_finite($value) || number_format($value, $precision, '.', '') !== $original[$key]) {
                    throw new InvalidArgumentException('Source line '.$key.' differs from categorized pricing.');
                }
            }
        }
        if (count($seen) !== count($expected)) { throw new InvalidArgumentException('Categorized source lines are incomplete.'); }
        (new ZatcaCategorizedDocumentRules)->assertSupported($this->plan);
        return $this->plan['totals'];
    }

    public function adjustments(): array { $this->amounts(); return $this->plan['document_adjustments']; }
    public function getTotalVat(): float { return (float) $this->amounts()['vat_total']; }
    public function getTotalWithVat(): float { return (float) $this->amounts()['tax_inclusive_amount']; }
    public function getTotalDiscount(): float { return (float) $this->amounts()['allowance_total']; }

    public function getVatBreakdown(): array
    {
        // Do not use the pinned package's exemption enum: it has a duplicate
        // backing value and descriptions that do not match several reason codes.
        return array_map(static fn (array $group): array => [
            'category' => VatCategory::from($group['tax']['category']), 'rate' => (float) $group['tax']['rate'],
            'taxable_amount' => (float) $group['taxable_amount'], 'tax_amount' => (float) $group['vat_amount'],
            'exemption_reason' => null, 'frozen_tax' => $group['tax'],
        ], $this->amounts()['vat_breakdown']);
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), ['categorized_pricing' => $this->plan, 'document_totals' => $this->amounts()]);
    }
}
