<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\ManualJournal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManualJournalService
{
    public function __construct(private AccountingEntryPolicy $policy) {}

    public function post(array $data, User $user): ManualJournal
    {
        $this->policy->authorizeGlobal($user);
        $rows = [];
        $debits = '0.0000';
        $credits = '0.0000';
        foreach ($data['lines'] as $i => $line) {
            $accountId = (int) $line['account_id'];
            $debit = AccountingEntryPolicy::decimal($line['debit'] ?? '0', "lines.$i.debit", true);
            $credit = AccountingEntryPolicy::decimal($line['credit'] ?? '0', "lines.$i.credit", true);
            if ((bccomp($debit, '0', 4) > 0) === (bccomp($credit, '0', 4) > 0)) {
                throw ValidationException::withMessages(['lines' => 'Each journal row needs exactly one positive debit or credit.']);
            }
            $rows[] = ['account_id' => $accountId, 'debit' => $debit, 'credit' => $credit,
                'description' => trim((string)($line['description'] ?? ''))];
            $debits = bcadd($debits, $debit, 4);
            $credits = bcadd($credits, $credit, 4);
        }
        if (count($rows) < 2 || count(array_unique(array_column($rows, 'account_id'))) < 2 ||
            bccomp($debits, '0', 4) <= 0 || bccomp($debits, $credits, 4) !== 0) {
            throw ValidationException::withMessages(['lines' => 'At least two different GL accounts and equal positive debits/credits are required.']);
        }
        $warehouseId = !empty($data['warehouse_id']) ? (int)$data['warehouse_id'] : null;
        $fingerprint = hash('sha256', json_encode([$data['entry_date'], $warehouseId, trim($data['note']), $rows], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $user, $rows, $fingerprint, $warehouseId) {
            $record = ManualJournal::firstOrCreate(['request_key' => $data['request_key']], [
                'fingerprint' => $fingerprint, 'entry_date' => $data['entry_date'], 'note' => trim($data['note']),
                'warehouse_id' => $warehouseId, 'created_by' => $user->id,
            ]);
            $record = ManualJournal::whereKey($record->id)->lockForUpdate()->firstOrFail();
            if (!hash_equals($record->fingerprint, $fingerprint)) {
                throw ValidationException::withMessages(['request_key' => 'This request was already used for a different journal.']);
            }
            if ($record->journal_entry_id) return $record;
            $this->policy->validateDate($data['entry_date']);
            if ($warehouseId !== null && !\App\Models\Warehouse::whereKey($warehouseId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['warehouse_id' => 'Choose an active warehouse.']);
            }
            $this->policy->manualAccounts(array_column($rows, 'account_id'));
            $builder = JournalBuilder::create()->setSource(ManualJournal::class, $record->id)
                ->setEventType('manual_journal_posted')->setReference('MJ-'.$record->id)
                ->setDate($data['entry_date'])->setNote($data['note'])->setCreatedBy($user->id)
                ->setWarehouse($warehouseId);
            foreach ($rows as $row) {
                if (bccomp($row['debit'], '0', 4) > 0) $builder->addDebit($row['account_id'], $row['debit'], $row['description']);
                else $builder->addCredit($row['account_id'], $row['credit'], $row['description']);
            }
            $journal = $builder->save();
            $record->journal_entry_id = $journal->id;
            $record->save();
            return $record->fresh();
        }, 3);
    }

    public function reverse(ManualJournal $journal, User $user, string $reason): ManualJournal
    {
        $this->policy->authorizeGlobal($user);
        return DB::transaction(function () use ($journal, $user, $reason) {
            $record = ManualJournal::whereKey($journal->id)->lockForUpdate()->firstOrFail();
            if ($record->reversal_journal_entry_id) return $record;
            if (!$record->journal_entry_id) throw ValidationException::withMessages(['journal' => 'Unposted journal cannot be reversed.']);
            $this->policy->validateDate(now()->toDateString());
            $entry = JournalEntry::with('lines')->findOrFail($record->journal_entry_id);
            $reversal = JournalBuilder::reverse($entry, '_reversed', $reason);
            $record->update(['reversal_journal_entry_id' => $reversal->id, 'reversed_by' => $user->id,
                'reversed_at' => now(), 'reversal_reason' => $reason]);
            return $record->fresh();
        }, 3);
    }
}
