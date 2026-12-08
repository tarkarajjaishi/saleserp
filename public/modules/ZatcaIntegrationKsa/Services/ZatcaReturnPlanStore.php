<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\{Sale, Returns};
use Illuminate\Database\Connection;
use RuntimeException;

/** Persistence boundary. Does not enable checkout, refund or stock operations. */
class ZatcaReturnPlanStore
{
    public function prepare(Sale $sale, array $requests, ?array $chargeRequests = null): array
    {
        $connection = $sale->getConnection();
        $this->requireTransaction($connection);
        $state = $this->inspect($connection, (int) $sale->getKey());
        if (($state['snapshot']['pricing_plan']['version'] ?? null) === 3) {
            if ($state['historyVersion'] === 5 || ($state['historyVersion'] === null
                && config('zatcaintegrationksa.fractional_categorized_returns_enabled', false))) {
                if (!config('zatcaintegrationksa.fractional_categorized_returns_enabled', false)) {
                    throw new RuntimeException('Fractional categorized credits are awaiting release verification. No return has been saved.');
                }
                if ($chargeRequests !== null && $chargeRequests !== []) {
                    throw new RuntimeException('Fractional item credits cannot refund charges from an item-only invoice.');
                }
                return (new ZatcaFractionalCategorizedReturnPlan)->calculate(
                    $state['snapshot']['pricing_plan'], $requests, $state['fractionalHistory']);
            }
            if (!config('zatcaintegrationksa.categorized_returns_enabled', false)) {
                throw new RuntimeException('Categorized fiscal returns are awaiting release verification. No return has been saved.');
            }
        }
        if (($state['snapshot']['pricing_plan']['version'] ?? null) === 4) {
            if ($state['historyVersion'] === 6 || ($state['historyVersion'] === null
                && config('zatcaintegrationksa.fractional_categorized_charge_returns_enabled', false))) {
                if (!config('zatcaintegrationksa.fractional_categorized_charge_returns_enabled', false)) {
                    throw new RuntimeException('Fractional categorized charge credits are awaiting release verification. No return has been saved.');
                }
                if ($chargeRequests === null) {
                    throw new RuntimeException('Fractional charge credits require an explicit refund amount for every original charge.');
                }
                return (new ZatcaFractionalCategorizedChargeReturnPlan)->calculate(
                    $state['snapshot'], $requests, $chargeRequests,
                    $state['fractionalCombinedHistory']['items'], $state['fractionalCombinedHistory']['charges']);
            }
            if (!config('zatcaintegrationksa.categorized_charge_returns_enabled', false)) {
                throw new RuntimeException('Categorized charge credits need a verified combined item/charge return entitlement. No return has been saved.');
            }
        }
        return $this->calculate($state['snapshot'], $requests, $state['history'], $chargeRequests, $state['chargeHistory']);
    }

    public function save(Returns $return, array $plan): void
    {
        $connection = $return->getConnection();
        $this->requireTransaction($connection);
        $row = $connection->table('returns')->where('id', $return->getKey())->first();
        if (! $row) { throw new RuntimeException('Persist the return before its pricing plan.'); }
        // Lock the original sale before return/history rows. Concurrent callers
        // must share this serialization point; never trust a browser preview.
        $state = $this->inspect($connection, (int) $row->sale_id, (int) $row->id, $plan);
        $envelope = $state['plans'][$row->id] ?? null;
        if (! $envelope) { throw new RuntimeException('Return was not found in its original sale history.'); }
        $existing = $connection->table('zatca_return_pricing_plans')->where('return_id', $row->id)->lockForUpdate()->first();
        if ($existing) { return; } // inspect already verified immutable, identical contents.
        if ($envelope['version'] === 3 && !config('zatcaintegrationksa.categorized_returns_enabled', false)) {
            throw new RuntimeException('Categorized credit storage is awaiting release verification.');
        }
        if ($envelope['version'] === 4 && !config('zatcaintegrationksa.categorized_charge_returns_enabled', false)) {
            throw new RuntimeException('Categorized charge credit storage is awaiting release verification.');
        }
        if ($envelope['version'] === 5 && !config('zatcaintegrationksa.fractional_categorized_returns_enabled', false)) {
            throw new RuntimeException('Fractional categorized credit storage is awaiting release verification.');
        }
        if ($envelope['version'] === 6 && !config('zatcaintegrationksa.fractional_categorized_charge_returns_enabled', false)) {
            throw new RuntimeException('Fractional categorized charge credit storage is awaiting release verification.');
        }
        $connection->table('zatca_return_pricing_plans')->insert([
            'return_id' => $row->id, 'sale_id' => $row->sale_id,
            'original_document_id' => $state['document']->id, 'version' => $envelope['version'],
            'payload' => json_encode($envelope, JSON_THROW_ON_ERROR), 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function load(Returns $return): ?array
    {
        $connection = $return->getConnection();
        return $connection->transaction(function () use ($connection, $return): ?array {
            $stored = $connection->table('zatca_return_pricing_plans')->where('return_id', $return->getKey())->first();
            if (! $stored) { return null; }
            $state = $this->inspect($connection, (int) $stored->sale_id);
            return $state['plans'][$return->getKey()] ?? throw new RuntimeException('Stored return plan has lost its return.');
        });
    }

    public function snapshot(Returns $return): array
    {
        $connection = $return->getConnection();
        return $connection->transaction(function () use ($connection, $return): array {
            $stored = $connection->table('zatca_return_pricing_plans')->where('return_id', $return->getKey())->first();
            if (! $stored) { throw new RuntimeException('The adjusted return pricing plan is missing.'); }
            $state = $this->inspect($connection, (int) $stored->sale_id);
            $envelope = $state['plans'][$return->getKey()] ?? throw new RuntimeException('Stored return plan has lost its return.');
            $header = $connection->table('returns')->where('id', $return->getKey())->first();
            $original = $state['document'];
            $lines = $envelope['plan']['lines'];
            $links = array_column($envelope['line_links'], 'product_return_id', 'product_sale_id');
            foreach ($lines as &$line) {
                $line['original_source_line_id'] = $line['source_line_id'];
                $line['source_line_id'] = $links[$line['source_line_id']];
            }
            unset($line);
            if (in_array($envelope['version'], [3, 4, 5, 6], true)) {
                $details = array_column($state['snapshot']['lines'], null, 'source_line_id');
                foreach ($lines as &$line) {
                    $source = $details[$line['original_source_line_id']] ?? null;
                    if (!$source) { throw new RuntimeException('Original categorized line detail is unavailable.'); }
                    $line += ['name' => $source['name'], 'unit_code' => $source['unit_code'],
                        'identifiers' => $source['identifiers'] ?? [], 'salepro_discount' => '0.00'];
                }
                unset($line);
            }
            $created = \Carbon\Carbon::parse($header->created_at);
            $snapshot = ['schema_version' => 1, 'currency' => 'SAR',
                'issue_at' => $created->copy()->setTimezone(config('zatcaintegrationksa.timezone', 'Asia/Riyadh'))->format('Y-m-d H:i:s'),
                'supply_at' => $created->toDateString(), 'invoice_subtype' => $original->invoice_subtype,
                'payment_method' => (string) $connection->table('payments')->where('return_id', $header->id)->orderBy('id')->value('paying_method'),
                'buyer' => $state['snapshot']['buyer'] ?? null,
                'original_invoice_number' => $original->invoice_number, 'original_environment' => $original->environment,
                'original_egs_unit_id' => $original->egs_unit_id, 'reason' => $header->return_note ?: 'Returned goods',
                'lines' => $lines, 'totals' => $envelope['plan']['totals'],
                'return_pricing' => $envelope,
            ];
            if ($envelope['version'] === 2) {
                $snapshot['schema_version'] = 3;
                // Minimal frozen arithmetic evidence, not current catalog/tax data.
                $snapshot['original_pricing_snapshot'] = array_intersect_key($state['snapshot'], array_flip([
                    'schema_version', 'currency', 'lines', 'totals', 'pricing_plan', 'document_adjustments',
                ]));
                $snapshot['document_adjustments'] = $envelope['plan']['document_adjustments'];
                (new ZatcaSnapshotPricing)->validate($snapshot, 'credit_note');
            }
            if (in_array($envelope['version'], [3, 4, 5, 6], true)) {
                $snapshot['schema_version'] = match ($envelope['version']) { 3 => 5, 4 => 7, 5 => 8, 6 => 9 };
                $snapshot['original_pricing_snapshot'] = array_intersect_key($state['snapshot'], array_flip([
                    'schema_version', 'currency', 'lines', 'totals', 'pricing_plan', 'document_adjustments',
                ]));
                $snapshot['document_adjustments'] = $envelope['plan']['document_adjustments'] ?? [];
                (new ZatcaSnapshotPricing)->validate($snapshot, 'credit_note');
            }
            return $snapshot;
        });
    }

    private function inspect(Connection $connection, int $saleId, ?int $candidateId = null, ?array $candidate = null): array
    {
        $sale = $connection->table('sales')->where('id', $saleId)->lockForUpdate()->first();
        if (! $sale) { throw new RuntimeException('Original sale is unavailable.'); }
        $documents = $connection->table('zatca_ksa_documents')->where('source_type', 'sale')->where('source_id', $saleId)
            ->whereIn('status', ['reported', 'cleared', 'accepted_with_warnings'])->lockForUpdate()->get();
        if ($documents->count() !== 1) {
            throw new RuntimeException('Exactly one accepted original fiscal invoice is required for discounted returns.');
        }
        $document = $documents->first();
        if ($document->document_type !== 'invoice' || (int) $document->warehouse_id !== (int) $sale->warehouse_id) {
            throw new RuntimeException('Original fiscal invoice does not match the sale.');
        }
        $snapshot = json_decode($document->snapshot, true, 512, JSON_THROW_ON_ERROR);
        $sourcePlan = (new ZatcaSnapshotPricing)->validate($snapshot, 'invoice');
        if ($sourcePlan === null) { throw new RuntimeException('Original fiscal pricing plan is missing.'); }
        $saleModel = (new Sale)->setConnection($connection->getName());
        $saleModel->setRawAttributes((array) $sale, true);
        $saleModel->exists = true;
        $saleStore = new ZatcaPricingPlanStore;
        if ($this->canonical($saleStore->load($saleModel)) !== $this->canonical($sourcePlan)) {
            throw new RuntimeException('Original fiscal and sale pricing plans differ.');
        }
        $saleStore->assertMatchesSale($saleModel, $sourcePlan);
        $sourceRows = $connection->table('product_sales')->where('sale_id', $saleId)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $returns = $connection->table('returns')->where('sale_id', $saleId)->orderBy('id')->lockForUpdate()->get();
        $storedPlans = $connection->table('zatca_return_pricing_plans')
            ->where(function ($query) use ($saleId, $returns) {
                $query->where('sale_id', $saleId)->orWhereIn('return_id', $returns->pluck('id'));
            })->orderBy('return_id')->lockForUpdate()->get()->keyBy('return_id');
        if ($storedPlans->keys()->diff($returns->pluck('id'))->isNotEmpty()) {
            throw new RuntimeException('A stored return plan has lost its original return history.');
        }
        $calculator = match ($sourcePlan['version']) {
            3 => new ZatcaCategorizedReturnPlan,
            4 => new ZatcaCategorizedChargeReturnPlan,
            default => new ZatcaDiscountedReturnPlan,
        };
        $history = $chargeHistory = $plans = $fractionalHistory = $fractionalPlans = $fractionalCombinedPlans = [];
        $fractionalCombinedHistory = ['items' => [], 'charges' => []];
        $historyVersion = null;
        $expectedVersion = in_array($sourcePlan['version'], [2, 3, 4], true) ? $sourcePlan['version'] : 1;
        foreach ($returns as $row) {
            $stored = $storedPlans->get($row->id);
            $envelope = $stored ? json_decode($stored->payload, true, 512, JSON_THROW_ON_ERROR) : null;
            $input = $row->id === $candidateId ? $candidate : ($envelope['plan'] ?? null);
            $version = in_array($sourcePlan['version'], [3, 4], true)
                ? (int) ($input['version'] ?? 0) : $expectedVersion;
            if ($sourcePlan['version'] === 3 && (!in_array($version, [3, 5], true)
                || ($historyVersion !== null && $historyVersion !== $version))) {
                throw new RuntimeException('Legacy and fractional categorized credit histories cannot be mixed.');
            }
            if ($sourcePlan['version'] === 4 && (!in_array($version, [4, 6], true)
                || ($historyVersion !== null && $historyVersion !== $version))) {
                throw new RuntimeException('Legacy and fractional categorized charge histories cannot be mixed.');
            }
            if ($stored && ((int) $stored->sale_id !== $saleId || (int) $stored->original_document_id !== (int) $document->id
                || (int) $stored->version !== $version || ($envelope['version'] ?? null) !== $version
                || ! is_array($envelope))) {
                throw new RuntimeException('Stored return plan identity/version is inconsistent.');
            }
            if (! is_array($input)) {
                throw new RuntimeException('Existing return history is missing its discounted pricing plan. Audit it before another credit.');
            }
            if (! $stored && $row->id !== $returns->last()->id) {
                throw new RuntimeException('A new return plan cannot be backfilled before later return history.');
            }
            $restored = match ($version) {
                5 => (new ZatcaFractionalCategorizedReturnPlan)->restore($sourcePlan, $input),
                6 => (new ZatcaFractionalCategorizedChargeReturnPlan)->restore($snapshot, $input),
                3 => $calculator->restore($sourcePlan, $input),
                default => $calculator->restore($snapshot, $input),
            };
            $expected = match ($version) {
                5 => (new ZatcaFractionalCategorizedReturnPlan)->calculate(
                    $sourcePlan, $restored['requests'], $fractionalHistory),
                6 => (new ZatcaFractionalCategorizedChargeReturnPlan)->calculate(
                    $snapshot, $restored['requests'], $restored['charge_refund_plan']['requests'],
                    $fractionalCombinedHistory['items'], $fractionalCombinedHistory['charges']),
                default => $this->calculate($snapshot, $restored['requests'], $history,
                    $restored['charge_refund_plan']['requests'] ?? null, $chargeHistory),
            };
            if ($this->canonical($expected) !== $this->canonical($restored)) {
                throw new RuntimeException('The return preview is stale or omits persisted return history. Reload it before saving.');
            }
            $links = $this->assertRows($connection, $row, $sale, $expected, $sourceRows);
            $expectedEnvelope = ['version' => $version, 'original_document_id' => (int) $document->id, 'plan' => $expected, 'line_links' => $links];
            if ($stored && $this->canonical($envelope) !== $this->canonical($expectedEnvelope)) {
                throw new RuntimeException('A stored return pricing plan is immutable or its source rows have changed.');
            }
            $plans[$row->id] = $expectedEnvelope;
            $historyVersion = $version;
            if ($version === 5) {
                $fractionalPlans[] = $expected;
                $fractionalHistory = (new ZatcaFractionalCreditLedger)->history($sourcePlan, $fractionalPlans);
            }
            if ($version === 6) {
                $fractionalCombinedPlans[] = $expected;
                $fractionalCombinedHistory = (new ZatcaFractionalCategorizedChargeCreditLedger)
                    ->history($snapshot, $fractionalCombinedPlans);
            }
            $chargeHistory = $expected['charge_refund_plan']['cumulative'] ?? [];
            foreach ($expected['cumulative'] as $line) {
                $id = $line['source_line_id'];
                unset($line['source_line_id']);
                $history[$id] = $line;
            }
        }
        $arithmetic = new ZatcaInvoiceArithmetic;
        foreach ($sourceRows as $id => $source) {
            if ($arithmetic->decimal($source->return_qty ?? 0, 6) !== ($history[$id]['qty'] ?? '0.000000')) {
                throw new RuntimeException('Original returned-quantity counters differ from persisted return history.');
            }
        }
        return compact('document', 'snapshot', 'history', 'chargeHistory', 'plans',
            'fractionalHistory', 'fractionalCombinedHistory', 'historyVersion');
    }

    private function calculate(array $snapshot, array $requests, array $history, ?array $chargeRequests, array $chargeHistory): array
    {
        if (($snapshot['pricing_plan']['version'] ?? null) === 4) {
            if ($chargeRequests === null) {
                throw new RuntimeException('Categorized charge credits require an explicit refund amount for every original charge.');
            }
            return (new ZatcaCategorizedChargeReturnPlan)->calculate($snapshot, $requests,
                $chargeRequests, $history, $chargeHistory);
        }
        if (($snapshot['pricing_plan']['version'] ?? null) === 3) {
            if ($chargeRequests !== null && $chargeRequests !== []) {
                throw new RuntimeException('Categorized charge refunds require a separate frozen charge entitlement.');
            }
            return (new ZatcaCategorizedReturnPlan)->calculate($snapshot['pricing_plan'], $requests, $history);
        }
        $calculator = new ZatcaDiscountedReturnPlan;
        if (($snapshot['pricing_plan']['version'] ?? null) === 2) {
            if ($chargeRequests === null) { throw new RuntimeException('Returns for charge-bearing invoices require explicit charge refund allocation. No refund may be inferred.'); }
            return $calculator->calculateWithCharges($snapshot, $requests, $chargeRequests, $history, $chargeHistory);
        }
        if ($chargeRequests !== null && $chargeRequests !== []) {
            throw new RuntimeException('The original invoice has no charge refund entitlement.');
        }
        return $calculator->calculate($snapshot, $requests, $history);
    }

    private function assertRows(Connection $connection, object $row, object $sale, array $plan, $sourceRows): array
    {
        $arithmetic = new ZatcaInvoiceArithmetic;
        foreach (['customer_id', 'warehouse_id', 'currency_id'] as $field) {
            if ((int) $row->{$field} !== (int) $sale->{$field}) { throw new RuntimeException('Return identity/currency differs from its original sale.'); }
        }
        if (! is_numeric($row->exchange_rate) || ! is_numeric($sale->exchange_rate)
            || bccomp((string) $row->exchange_rate, (string) $sale->exchange_rate, 8) !== 0) {
            throw new RuntimeException('Return exchange rate differs from its original sale.');
        }
        $qty = array_reduce($plan['lines'], fn ($sum, $line) => bcadd($sum, $line['quantity'], 6), '0.000000');
        foreach (['grand_total' => $plan['totals']['grand_total'], 'total_price' => $plan['totals']['grand_total'],
            'total_tax' => $plan['totals']['vat_total'], 'total_discount' => '0.00', 'order_tax' => '0.00', 'order_tax_rate' => '0.00'] as $field => $expected) {
            if ($arithmetic->decimal($row->{$field} ?? null) !== $expected) { throw new RuntimeException('Return '.$field.' differs from its pricing plan.'); }
        }
        if ((int) $row->item !== count($plan['lines']) || $arithmetic->decimal($row->total_qty, 6) !== $qty) {
            throw new RuntimeException('Return item count/quantity differs from its pricing plan.');
        }
        $rows = $connection->table('product_returns')->where('return_id', $row->id)->orderBy('id')->lockForUpdate()->get();
        if ($rows->count() !== count($plan['lines']) || $rows->pluck('product_sale_id')->unique()->count() !== $rows->count()) {
            throw new RuntimeException('Return plan must identify every persisted return line exactly once.');
        }
        $rows = $rows->keyBy('product_sale_id');
        $links = [];
        foreach ($plan['lines'] as $line) {
            $source = $sourceRows->get($line['source_line_id']);
            $stored = $rows->get($line['source_line_id']);
            if (! $source || ! $stored) { throw new RuntimeException('Return original-line linkage is missing.'); }
            foreach (['product_id', 'variant_id', 'product_batch_id', 'sale_unit_id'] as $field) {
                if ((int) ($source->{$field} ?? 0) !== (int) ($stored->{$field} ?? 0)) {
                    throw new RuntimeException('Return product/variant/batch/unit differs from its original line.');
                }
            }
            foreach (['qty' => ['quantity', 6], 'net_unit_price' => ['unit_price', 6], 'tax_rate' => ['vat_rate', 2],
                'tax' => ['vat_amount', 2], 'total' => ['line_total', 2]] as $field => [$key, $scale]) {
                if ($arithmetic->decimal($stored->{$field}, $scale) !== $arithmetic->decimal($line[$key], $scale)) {
                    throw new RuntimeException('Persisted return line '.$field.' differs from its pricing plan.');
                }
            }
            if ($arithmetic->decimal($stored->discount ?? null) !== '0.00') { throw new RuntimeException('The original discount must not be deducted twice.'); }
            $links[] = ['product_sale_id' => (string) $source->id, 'product_return_id' => (int) $stored->id];
        }
        return $links;
    }

    private function requireTransaction(Connection $connection): void
    {
        if ($connection->transactionLevel() < 1) { throw new RuntimeException('Return pricing requires the original sale/return transaction.'); }
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) { return $value; }
        if (! array_is_list($value)) { ksort($value, SORT_STRING); }
        return array_map(fn ($item) => $this->canonical($item), $value);
    }
}
