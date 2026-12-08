<?php

namespace App\Http\Controllers;

use App\Models\AccountingAccount;
use App\Models\ManualJournal;
use App\Models\Warehouse;
use App\Services\AccountingEntryPolicy;
use App\Services\ManualJournalService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ManualJournalController extends Controller
{
    public function index(Request $request)
    {
        app(AccountingEntryPolicy::class)->authorizeGlobal($request->user());
        return view('backend.accounting.manual_journals.index', [
            'journals' => ManualJournal::with(['entry', 'reversal'])->orderByDesc('id')->paginate(25),
        ]);
    }

    public function create(Request $request)
    {
        app(AccountingEntryPolicy::class)->authorizeGlobal($request->user());
        return view('backend.accounting.manual_journals.create', [
            'requestKey' => (string) Str::uuid(),
            'accounts' => AccountingAccount::where('is_active', true)->where('is_system', false)
                ->where('is_control_account', false)->where('is_cash_account', false)
                ->whereNotIn('id', \App\Models\AccountMapping::query()->select('accounting_account_id'))
                ->orderBy('code')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, ManualJournalService $service)
    {
        $request->merge(['lines' => array_values(array_filter((array)$request->input('lines', []),
            static fn ($line) => is_array($line) && (
                filled($line['account_id'] ?? null) || (float)($line['debit'] ?? 0) != 0 ||
                (float)($line['credit'] ?? 0) != 0 || filled($line['description'] ?? null)
            )))]);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'], 'entry_date' => ['required', 'date_format:Y-m-d'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'note' => ['required', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:2', 'max:30'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'lines.*.debit' => ['nullable'], 'lines.*.credit' => ['nullable'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
        ]);
        $journal = $service->post($data, $request->user());
        return redirect()->route('accounting.manual-journals.index')
            ->with('message', 'Journal MJ-'.$journal->id.' posted to the authoritative ledger.');
    }

    public function reverse(Request $request, ManualJournal $manualJournal, ManualJournalService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $service->reverse($manualJournal, $request->user(), $data['reason']);
        return redirect()->route('accounting.manual-journals.index')
            ->with('message', 'Journal reversed with a separately linked entry.');
    }
}
