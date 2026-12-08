<?php

namespace App\Http\Controllers;

use App\Models\AccountingAccount;
use App\Models\InventoryIssue;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\AccountingEntryPolicy;
use App\Services\InventoryIssueService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class InventoryIssueController extends Controller
{
    public function index(Request $request)
    {
        app(AccountingEntryPolicy::class)->authorizeGlobal($request->user());
        return view('backend.accounting.inventory_issues.index', [
            'issues' => InventoryIssue::with(['lines', 'entry'])->orderByDesc('id')->paginate(25),
        ]);
    }

    public function create(Request $request)
    {
        app(AccountingEntryPolicy::class)->authorizeGlobal($request->user());
        return view('backend.accounting.inventory_issues.create', [
            'requestKey' => (string) Str::uuid(),
            'products' => Product::where('is_active', true)->where('type', 'standard')
                ->where('is_variant', false)->where('is_batch', false)->where('is_imei', false)
                ->where('track_inventory', true)->orderBy('name')->get(['id', 'name', 'code']),
            'accounts' => AccountingAccount::where('account_type', 'expense')->where('is_active', true)
                ->where('is_control_account', false)->where('is_system', false)->where('is_cash_account', false)
                ->whereNotIn('id', \App\Models\AccountMapping::query()->select('accounting_account_id'))
                ->orderBy('code')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, InventoryIssueService $service)
    {
        $request->merge(['lines' => array_values(array_filter((array)$request->input('lines', []),
            static fn ($line) => is_array($line) && (filled($line['product_id'] ?? null) || filled($line['qty'] ?? null))
        ))]);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'], 'issue_date' => ['required', 'date_format:Y-m-d'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'expense_account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'purpose' => ['required', 'in:research,samples,office_use,waste,other'],
            'note' => ['required', 'string', 'max:2000'], 'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.qty' => ['required'],
        ]);
        $issue = $service->post($data, $request->user());
        return redirect()->route('accounting.inventory-issues.index')
            ->with('message', 'Inventory issue ISSUE-'.$issue->id.' posted with its landed-cost allocation.');
    }

    public function reverse(Request $request, InventoryIssue $inventoryIssue, InventoryIssueService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $service->reverse($inventoryIssue, $request->user(), $data['reason']);
        return redirect()->route('accounting.inventory-issues.index')
            ->with('message', 'Internal issue reversed; inventory layers and ledger restored.');
    }
}
