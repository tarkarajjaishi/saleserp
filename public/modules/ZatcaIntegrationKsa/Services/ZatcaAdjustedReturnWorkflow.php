<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\{AccountingConfig, JournalEntry, Sale};
use App\Services\{AccountingService, TaxAccountingComponentService};
use Illuminate\Validation\ValidationException;

/** Shared preview/save amounts; save always recomputes under the sale lock. */
class ZatcaAdjustedReturnWorkflow
{
    public function prepare(Sale $sale, array $data, bool $preview = false): array
    {
        if (! config('zatcaintegrationksa.adjusted_returns_enabled', false)) {
            $this->invalid('Adjusted fiscal returns are awaiting release verification. No return or refund has been saved.');
        }
        $connection = $sale->getConnection();
        if ($connection->transactionLevel() < 1 || $connection->getName() !== config('database.default')) {
            $this->invalid('Return preparation requires the original sale transaction and active tenant connection.');
        }
        $configuration = AccountingConfig::first();
        if (! $configuration?->enabled || $configuration->status !== 'active') {
            $this->invalid('Active accounting is required before an adjusted fiscal return.');
        }
        $journal = JournalEntry::where('source_type', Sale::class)->where('source_id', $sale->id)
            ->whereNull('related_journal_entry_id')->whereNotExists(fn ($q) => $q->selectRaw(1)->from('journal_entries as rev')
                ->whereColumn('rev.related_journal_entry_id', 'journal_entries.id'))->latest('id')->first();
        if (app(TaxAccountingComponentService::class)->policyOf($journal) !== TaxAccountingComponentService::POLICY_V2) {
            $this->invalid('Post the original tax-split sale journal before this adjusted return.');
        }
        $roles = [AccountingService::ROLE_OUTPUT_TAX_PAYABLE, AccountingService::ROLE_SALES_RETURNS, AccountingService::ROLE_ACCOUNTS_RECEIVABLE];
        foreach (app(AccountingService::class)->validateSemanticRoleMappings($roles, false) as $check) {
            if (($check['status'] ?? null) !== 'pass') { $this->invalid('Complete the return accounting mappings before saving.'); }
        }
        $ids = $data['product_sale_id'] ?? [];
        if (! is_array($ids) || $ids === [] || ! is_array($data['qty'] ?? null) || ! is_array($data['product_id'] ?? null)
            || array_keys($ids) !== array_keys($data['qty']) || array_keys($ids) !== array_keys($data['product_id'])) {
            $this->invalid('Return lines and quantities must have matching original identities.');
        }
        $arithmetic = new ZatcaInvoiceArithmetic;
        try {
            foreach (['order_tax', 'order_tax_rate', 'total_discount', 'total_sale_discount', 'shipping_cost', 'service_charge'] as $field) {
                if ($arithmetic->decimal($data[$field] ?? 0, 6) !== '0.000000') {
                    $this->invalid('Do not add another order discount, tax or charge to an adjusted fiscal return.');
                }
            }
            $requests = [];
            foreach ($ids as $index => $id) { $requests[] = ['source_line_id' => $id, 'quantity' => $data['qty'][$index]]; }
            $chargeRequests = $data['zatca_charge_refunds'] ?? null;
            if ($chargeRequests !== null && !is_array($chargeRequests)) { $this->invalid('Select explicit original charge refund amounts.'); }
            $plan = (new ZatcaReturnPlanStore)->prepare($sale, $requests, $chargeRequests);
            if ($plan['version'] === 3 && !config('zatcaintegrationksa.categorized_returns_enabled', false)) {
                $this->invalid('Categorized fiscal returns are awaiting release verification. No refund has been saved.');
            }
            if ($plan['version'] === 4 && !config('zatcaintegrationksa.categorized_charge_returns_enabled', false)) {
                $this->invalid('Categorized charge credits are awaiting release verification. No refund has been saved.');
            }
            if ($plan['version'] === 5 && !config('zatcaintegrationksa.fractional_categorized_returns_enabled', false)) {
                $this->invalid('Fractional categorized credits are awaiting release verification. No refund has been saved.');
            }
            if ($plan['version'] === 6 && !config('zatcaintegrationksa.fractional_categorized_charge_returns_enabled', false)) {
                $this->invalid('Fractional categorized charge credits are awaiting release verification. No refund has been saved.');
            }
            if (!$preview) {
                (new ZatcaReturnRoundingConsent)->verifySubmission($sale, $plan, $data);
            }
            if (in_array($plan['version'], [2, 4, 6], true)) {
                if (!config('zatcaintegrationksa.adjusted_charge_returns_enabled', false)) {
                    $this->invalid('Charge-bearing fiscal returns are awaiting release verification. No refund has been saved.');
                }
                $submitted = $data['_zatca_submitted_return_totals'] ?? $data;
                if (!$preview && ($arithmetic->decimal($submitted['grand_total'] ?? null) !== $plan['totals']['grand_total']
                    || $arithmetic->decimal($submitted['total_tax'] ?? null) !== $plan['totals']['vat_total'])) {
                    $this->invalid('The charge refund or total changed. Refresh the fiscal preview before saving.');
                }
            }
            $lines = array_column($plan['lines'], null, 'source_line_id');
            foreach ($ids as $index => $id) {
                $line = $lines[$id];
                foreach (['tax_rate' => 'vat_rate', 'tax' => 'vat_amount', 'subtotal' => 'line_total', 'net_unit_price' => 'unit_price'] as $field => $key) {
                    $scale = $field === 'net_unit_price' ? 6 : 2;
                    if (! $preview && $arithmetic->decimal($data[$field][$index] ?? null, $scale) !== $arithmetic->decimal($line[$key], $scale)) {
                        $this->invalid('Return amounts changed or the preview is stale. Refresh the fiscal preview before saving.');
                    }
                    $data[$field][$index] = $line[$key];
                }
                $data['qty'][$index] = $line['quantity'];
                $data['discount'][$index] = '0.00';
            }
            $data['item'] = count($ids);
            $data['total_qty'] = array_reduce($plan['lines'], fn ($sum, $line) => bcadd($sum, $line['quantity'], 6), '0.000000');
            $data['total_price'] = $data['grand_total'] = $plan['totals']['grand_total'];
            $data['total_tax'] = $plan['totals']['vat_total'];
            $data['total_discount'] = $data['order_tax'] = $data['order_tax_rate'] = '0.00';
            $data['change_sale_status'] = 1;
            foreach ($connection->table('product_sales')->where('sale_id', $sale->id)->orderBy('id')->lockForUpdate()->get() as $source) {
                $returned = bcadd($arithmetic->decimal($source->return_qty ?? 0, 6), $lines[$source->id]['quantity'] ?? '0', 6);
                if (bccomp($returned, $arithmetic->decimal($source->qty, 6), 6) !== 0) { $data['change_sale_status'] = 0; }
            }
            if (! empty($data['refund'])) {
                $refund = $arithmetic->decimal($data['refund_amount'] ?? null);
                if (bccomp($refund, '0', 2) <= 0 || bccomp($refund, $data['grand_total'], 2) > 0) {
                    $this->invalid('Refund must be positive and cannot exceed this discounted credit note.');
                }
            }
            $data['_zatca_return_plan'] = $plan;
            return $data;
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            $this->invalid($exception->getMessage());
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['zatca_return' => $message]);
    }
}
