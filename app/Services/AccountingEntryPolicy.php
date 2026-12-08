<?php

namespace App\Services;

use App\Models\AccountingAccount;
use App\Models\AccountingConfig;
use App\Models\AccountingPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Strict financial boundaries shared by manual journals and internal stock issues. */
final class AccountingEntryPolicy
{
    public function authorizeGlobal(User $user): void
    {
        abort_unless(app(AccountingModeService::class)->isDoubleEntryAuthoritative(), 403, 'Accounting is not active.');
        abort_unless(app(WarehouseAccessService::class)->classification($user) === WarehouseAccessService::GLOBAL_OPERATIONAL, 403,
            'Only global accounting operators may post or reverse entries.');
    }

    public function validateDate(string $date): void
    {
        $config = AccountingConfig::find(1);
        if (!$config || !$config->enabled || $config->status !== 'active') {
            throw ValidationException::withMessages(['entry_date' => 'Accounting must be active.']);
        }
        $entry = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        if (!$entry || $entry->format('Y-m-d') !== $date || $entry->toDateString() > now()->toDateString()) {
            throw ValidationException::withMessages(['entry_date' => 'Select a valid date that is not in the future.']);
        }
        if ($config->start_date && $date < substr((string)$config->start_date, 0, 10)) {
            throw ValidationException::withMessages(['entry_date' => 'Cannot post before accounting activation.']);
        }
        if ($config->cutover_at && $date < $config->cutover_at->toDateString()) {
            throw ValidationException::withMessages(['entry_date' => 'Cannot post before the accounting cutover.']);
        }
        // A lock is needed because closing a period must not race this posting.
        $period = AccountingPeriod::where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->lockForUpdate()->first();
        if ($period?->is_closed) {
            throw ValidationException::withMessages(['entry_date' => 'The selected accounting period is closed.']);
        }
    }

    public function manualAccounts(array $ids): \Illuminate\Support\Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $accounts = AccountingAccount::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $mapped = DB::table('account_mappings')->whereIn('accounting_account_id', $ids)
            ->pluck('accounting_account_id')->map(fn($id) => (int)$id)->all();
        foreach ($ids as $id) {
            $account = $accounts->get($id);
            if (!$account || !$account->is_active || $account->is_control_account || $account->is_system ||
                $account->is_cash_account || in_array($id, $mapped, true)) {
                throw ValidationException::withMessages(['lines' => 'Use an active, unrestricted GL account. System, inventory, cash, receivable, payable and mapped accounts require their source workflow.']);
            }
        }
        return $accounts;
    }

    public function expenseAccount(int $id): AccountingAccount
    {
        $account = AccountingAccount::whereKey($id)->lockForUpdate()->first();
        if (!$account || !$account->is_active || $account->account_type !== 'expense' ||
            $account->is_control_account || $account->is_system || $account->is_cash_account ||
            DB::table('account_mappings')->where('accounting_account_id', $id)->exists()) {
            throw ValidationException::withMessages(['expense_account_id' => 'Choose an active operating expense account.']);
        }
        return $account;
    }

    public static function decimal(mixed $value, string $field, bool $allowZero = false): string
    {
        if (!is_scalar($value) || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,4})?$/D', (string)$value)) {
            throw ValidationException::withMessages([$field => 'Use a nonnegative decimal with at most four decimal places.']);
        }
        $amount = bcadd((string)$value, '0', 4);
        if (!$allowZero && bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages([$field => 'Amount must be greater than zero.']);
        }
        return $amount;
    }
}
