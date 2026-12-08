<?php

namespace App\Services;

use App\Models\AccountingAccount;
use App\Models\InventoryIssue;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Product_Warehouse;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * No fictitious sale: a separate stock source and one authoritative GL journal.
 * Phase 1 deliberately refuses batches, serials, variants and composite products
 * until the exact-identity and specific-cost paths are certified.
 */
final class InventoryIssueService
{
    public function __construct(private AccountingEntryPolicy $policy, private ImportCostAllocationService $allocations) {}

    public function post(array $data, User $user): InventoryIssue
    {
        $this->policy->authorizeGlobal($user);
        $lines = [];
        foreach ($data['lines'] as $i => $line) {
            $id = (int)$line['product_id'];
            $qty = AccountingEntryPolicy::decimal($line['qty'], "lines.$i.qty");
            if (isset($lines[$id])) throw ValidationException::withMessages(['lines' => 'Each product may appear only once per issue.']);
            $lines[$id] = ['product_id' => $id, 'qty' => $qty];
        }
        if (!$lines || count($lines) > 20) throw ValidationException::withMessages(['lines' => 'Choose one to twenty products.']);
        ksort($lines);
        $warehouseId = (int)$data['warehouse_id'];
        $expenseAccountId = (int)$data['expense_account_id'];
        $fingerprint = hash('sha256', json_encode([
            $data['issue_date'], $warehouseId, $expenseAccountId, $data['purpose'], trim($data['note']), array_values($lines),
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $user, $lines, $warehouseId, $expenseAccountId, $fingerprint) {
            $issue = InventoryIssue::firstOrCreate(['request_key' => $data['request_key']], [
                'fingerprint' => $fingerprint, 'warehouse_id' => $warehouseId, 'issue_date' => $data['issue_date'],
                'expense_account_id' => $expenseAccountId, 'purpose' => $data['purpose'],
                'note' => trim($data['note']), 'created_by' => $user->id,
            ]);
            $issue = InventoryIssue::whereKey($issue->id)->lockForUpdate()->firstOrFail();
            if (!hash_equals($issue->fingerprint, $fingerprint)) {
                throw ValidationException::withMessages(['request_key' => 'This request key belongs to a different issue.']);
            }
            if ($issue->journal_entry_id) return $issue;
            // Physical stock moves now. Historical dating would put the GL in one
            // period and the stock ledger movement in another; disallow that until
            // a genuinely period-aware, reconstructible stock close is certified.
            if ($data['issue_date'] !== now()->toDateString()) {
                throw ValidationException::withMessages(['issue_date' => 'Internal inventory issues must use the current business date.']);
            }
            $this->policy->validateDate($data['issue_date']);
            if (!Warehouse::whereKey($warehouseId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['warehouse_id' => 'Choose an active warehouse.']);
            }
            $this->policy->expenseAccount($expenseAccountId);
            $inventoryAccountId = app(AccountingService::class)->getRoleAccountId(AccountingService::ROLE_INVENTORY);
            // Lock products in ascending order to match existing stock domain conventions.
            $products = Product::whereIn('id', array_keys($lines))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== count($lines)) {
                throw ValidationException::withMessages(['lines' => 'Unknown product in internal issue.']);
            }
            $totalCost = '0.0000';
            foreach ($lines as $item) {
                $product = $products->get($item['product_id']);
                if (!$product->is_active || $product->type !== 'standard' || $product->is_variant ||
                    $product->is_batch || $product->is_imei || !$product->track_inventory) {
                    throw ValidationException::withMessages(['lines' => 'Phase-one internal issues support active, tracked, non-batch, non-serialized standard products only.']);
                }
                $stock = app(StockIdentityService::class)->find($product->id, $warehouseId);
                if (!$stock || bccomp((string)$stock->qty, $item['qty'], 4) < 0 ||
                    bccomp((string)$product->qty, $item['qty'], 4) < 0) {
                    throw ValidationException::withMessages(['lines' => 'Insufficient warehouse stock for '.$product->name.'.']);
                }
                $product->qty = bcsub((string)$product->qty, $item['qty'], 4);
                $stock->qty = bcsub((string)$stock->qty, $item['qty'], 4);
                $product->save();
                $stock->save();
                // The existing layer allocator persists goods + landed cost; ordinary
                // non-import stock falls back to current product acquisition cost.
                $line = $issue->lines()->create(['product_id' => $product->id, 'qty' => $item['qty'],
                    'unit_cost' => '0', 'total_cost' => '0']);
                $allocation = $this->allocations->allocateInventoryConsumption(
                    'internal_issue', $issue->id, (string)$line->id, $warehouseId, $product->id,
                    null, null, (float)$item['qty'], (float)$product->cost
                );
                $cost = bcadd((string)$allocation['total_cost'], '0', 4);
                if (bccomp($cost, '0', 4) <= 0) {
                    throw ValidationException::withMessages(['lines' => 'Each product needs a positive, reviewed inventory cost before posting.']);
                }
                $line->total_cost = $cost;
                $line->unit_cost = bcdiv($cost, $item['qty'], 4);
                $line->save();
                $totalCost = bcadd($totalCost, $cost, 4);
            }
            if (bccomp($totalCost, '0', 4) <= 0) {
                throw ValidationException::withMessages(['lines' => 'This issue has no usable inventory cost; review valuation before posting.']);
            }
            $entry = JournalBuilder::create()->setSource(InventoryIssue::class, $issue->id)
                ->setEventType('internal_inventory_issued')->setReference('ISSUE-'.$issue->id)
                ->setDate($data['issue_date'])->setWarehouse($warehouseId)->setNote($data['purpose'].': '.$data['note'])
                ->setCreatedBy($user->id)
                ->addDebit($expenseAccountId, $totalCost, 'Internal inventory consumption')
                ->addCredit($inventoryAccountId, $totalCost, 'Stock issued internally')
                ->save();
            $issue->update(['total_cost' => $totalCost, 'journal_entry_id' => $entry->id]);
            return $issue->fresh();
        }, 3);
    }

    public function reverse(InventoryIssue $issue, User $user, string $reason): InventoryIssue
    {
        $this->policy->authorizeGlobal($user);
        return DB::transaction(function () use ($issue, $user, $reason) {
            $locked = InventoryIssue::whereKey($issue->id)->lockForUpdate()->firstOrFail();
            if ($locked->reversal_journal_entry_id) return $locked;
            if (!$locked->journal_entry_id) throw ValidationException::withMessages(['issue' => 'Unposted internal issue cannot be reversed.']);
            $this->policy->validateDate(now()->toDateString());
            $lines = $locked->lines()->orderBy('product_id')->lockForUpdate()->get();
            $products = Product::whereIn('id', $lines->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== $lines->count()) throw ValidationException::withMessages(['issue' => 'Product identity is missing; manual review required.']);
            foreach ($lines as $line) {
                $stock = app(StockIdentityService::class)->find($line->product_id, (int)$locked->warehouse_id);
                if (!$stock) throw ValidationException::withMessages(['issue' => 'Original warehouse stock identity is missing.']);
                $product = $products->get($line->product_id);
                $product->qty = bcadd((string)$product->qty, (string)$line->qty, 4);
                $stock->qty = bcadd((string)$stock->qty, (string)$line->qty, 4);
                $product->save();
                $stock->save();
            }
            $this->allocations->reverseInventoryConsumption('internal_issue', $locked->id);
            $reversal = JournalBuilder::reverse(JournalEntry::with('lines')->findOrFail($locked->journal_entry_id), '_reversed', $reason);
            $locked->update(['reversal_journal_entry_id' => $reversal->id, 'reversed_by' => $user->id,
                'reversal_reason' => $reason, 'reversed_at' => now()]);
            return $locked->fresh();
        }, 3);
    }
}
