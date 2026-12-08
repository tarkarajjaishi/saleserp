<?php

namespace App\Http\Controllers;

use App\Models\AccountingAccount;
use App\Models\AccountMapping;
use App\Services\AccountingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChartOfAccountsController extends Controller
{
    public function index(Request $request)
    {
        $includeInactive = $request->boolean('include_inactive');

        $query = AccountingAccount::query()
            ->with('parent')
            ->withCount(['children', 'journalLines'])
            ->orderBy('code');

        if (!$includeInactive) {
            $query->where('is_active', true);
        }

        $accounts = $query->get();

        $paymentMappedAccountIds = AccountMapping::query()
            ->where('mapped_type', \App\Models\Account::class)
            ->pluck('accounting_account_id')
            ->all();

        $mappedAccountIds = AccountMapping::query()
            ->select('accounting_account_id')
            ->distinct()
            ->pluck('accounting_account_id')
            ->all();

        return view('backend.accounting.chart_of_accounts.index', compact('accounts', 'mappedAccountIds', 'paymentMappedAccountIds', 'includeInactive'));
    }

    public function create(Request $request)
    {
        abort_unless(app(\App\Services\WarehouseAccessService::class)->classification($request->user()) === \App\Services\WarehouseAccessService::GLOBAL_OPERATIONAL, 403);
        return view('backend.accounting.chart_of_accounts.create', [
            'parents' => AccountingAccount::where('is_active', true)->where('is_control_account', false)
                ->where('is_system', false)->where('is_cash_account', false)
                ->whereNotIn('id', AccountMapping::query()->select('accounting_account_id'))
                ->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(app(\App\Services\WarehouseAccessService::class)->classification($request->user()) === \App\Services\WarehouseAccessService::GLOBAL_OPERATIONAL, 403);
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9.\\-]*$/', 'unique:accounting_accounts,code'],
            'name' => ['required', 'string', 'max:255'],
            'account_type' => ['required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'cogs', 'expense'])],
            'parent_id' => ['nullable', 'integer', 'exists:accounting_accounts,id'],
        ]);
        DB::transaction(function () use ($validated) {
            if (!empty($validated['parent_id'])) {
                $parent = AccountingAccount::whereKey($validated['parent_id'])->lockForUpdate()->firstOrFail();
                if (!$parent->is_active || $parent->is_control_account || $parent->is_system ||
                    $parent->is_cash_account || AccountMapping::where('accounting_account_id', $parent->id)->exists() ||
                    $parent->account_type !== $validated['account_type']) {
                    throw ValidationException::withMessages(['parent_id' => 'Choose an active, non-control parent with the same account type.']);
                }
            }
            AccountingAccount::create([
                'code' => $validated['code'], 'name' => $validated['name'],
                'account_type' => $validated['account_type'], 'parent_id' => $validated['parent_id'] ?? null,
                'is_active' => true, 'is_system' => false, 'is_control_account' => false,
                'is_cash_account' => false,
            ]);
        }, 3);
        return redirect()->route('accounting.chart-of-accounts.index')->with('message', 'GL account created.');
    }

    public function edit(AccountingAccount $account)
    {
        $account->loadCount(['children', 'journalLines']);

        $protectionReasons = $this->protectionReasons($account);
        $hasDescription = Schema::hasColumn($account->getTable(), 'description');

        return view('backend.accounting.chart_of_accounts.edit', compact('account', 'protectionReasons', 'hasDescription'));
    }

    public function update(Request $request, AccountingAccount $account)
    {
        $request->merge([
            'code' => trim((string) $request->input('code')),
            'name' => trim((string) $request->input('name')),
        ]);

        $rules = [
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('accounting_accounts', 'code')->ignore($account->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];

        if (Schema::hasColumn($account->getTable(), 'description')) {
            $rules['description'] = ['nullable', 'string'];
        }

        $validated = $request->validate($rules);
        $nextActiveState = $request->has('is_active')
            ? $request->boolean('is_active')
            : (bool) $account->is_active;

        if ($account->is_active && !$nextActiveState) {
            $protectionReasons = $this->protectionReasons($account);

            if ($protectionReasons) {
                throw ValidationException::withMessages([
                    'is_active' => 'This account cannot be deactivated: ' . implode(' ', $protectionReasons),
                ]);
            }
        }

        $data = [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'is_active' => $nextActiveState,
        ];

        if (array_key_exists('description', $validated)) {
            $data['description'] = $validated['description'];
        }

        $account->update($data);

        return redirect()
            ->route('accounting.chart-of-accounts.index')
            ->with('message', __('db.Data updated successfully'));
    }

    public function destroy(AccountingAccount $account)
    {
        $protectionReasons = $this->protectionReasons($account);

        if ($protectionReasons) {
            throw ValidationException::withMessages([
                'account' => 'This account cannot be deleted: ' . implode(' ', $protectionReasons),
            ]);
        }

        $account->delete();

        return redirect()
            ->route('accounting.chart-of-accounts.index')
            ->with('not_permitted', __('db.Data deleted successfully'));
    }

    private function protectionReasons(AccountingAccount $account): array
    {
        $reasons = [];

        $paymentAccountMapping = AccountMapping::query()
            ->where('accounting_account_id', $account->id)
            ->where('mapped_type', \App\Models\Account::class)
            ->first();

        if ($paymentAccountMapping) {
            $reasons[] = __('db.payment_account_coa_managed_notice');
        }

        $mappingLabels = AccountMapping::query()
            ->where('accounting_account_id', $account->id)
            ->where('mapped_type', '!=', \App\Models\Account::class)
            ->get()
            ->map(fn (AccountMapping $mapping) => $this->mappingLabel($mapping))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($mappingLabels) {
            $reasons[] = 'It is assigned to accounting mappings (' . implode(', ', $mappingLabels) . ').';
        }

        if ($account->journalLines()->exists()) {
            $reasons[] = 'It is used by journal entries.';
        }

        if ($account->children()->exists()) {
            $reasons[] = 'It has child accounts.';
        }

        if ($account->is_cash_account && !$paymentAccountMapping) {
            $reasons[] = 'It is marked as a cash/payment account.';
        }

        if ($account->is_system) {
            $reasons[] = 'It is a system account.';
        }

        if ($account->is_control_account) {
            $reasons[] = 'It is a control account.';
        }

        return $reasons;
    }

    private function mappingLabel(AccountMapping $mapping): string
    {
        if ((int) $mapping->mapped_id === 0 && array_key_exists($mapping->mapped_type, AccountingService::DEFAULT_ROLE_CODES)) {
            return str_replace('_', ' ', $mapping->mapped_type);
        }

        if ($mapping->mapped_type === \App\Models\Account::class) {
            return 'Payment Account#' . $mapping->mapped_id;
        }

        return class_basename($mapping->mapped_type) . '#' . $mapping->mapped_id;
    }
}
