<?php

namespace App\Http\Controllers;

use App\Services\AccountingModeService;
use App\Services\FinancialReportingService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\Request;

final class AccountingOverviewController extends Controller
{
    public function index(Request $request, FinancialReportingService $reports, WarehouseAccessService $warehouses)
    {
        $user = $request->user();
        abort_unless($user->can('account-index') || $user->can('account-statement') || $user->can('balance-sheet') || $user->can('chart-of-accounts-manage'), 403);
        $scope = $warehouses->classification($user);
        abort_if(in_array($scope, [WarehouseAccessService::INVALID_OPERATIONAL, WarehouseAccessService::PORTAL_IDENTITY], true), 403);
        $warehouseId = $scope === WarehouseAccessService::WAREHOUSE_OPERATIONAL ? $warehouses->warehouseId($user) : null;
        $balances = $reports->getAccountBalances(null, now()->toDateString(), null, $warehouseId);
        $cash = $balances->filter(fn($row) => $row->is_cash_account);
        $accounting = app(\App\Services\AccountingService::class);
        $ar = $accounting->getRoleAccountId(\App\Services\AccountingService::ROLE_ACCOUNTS_RECEIVABLE);
        $ap = $accounting->getRoleAccountId(\App\Services\AccountingService::ROLE_ACCOUNTS_PAYABLE);
        $sum = fn ($rows) => round((float)$rows->sum('net_balance'), 2);
        return view('backend.accounting.overview', [
            'warehouseId' => $warehouseId,
            'totals' => [
                'cash_balance' => $sum($cash),
                'cash_debits' => round((float)$cash->sum('total_debit'), 2),
                'cash_credits' => round((float)$cash->sum('total_credit'), 2),
                'receivables' => $sum($balances->where('id', $ar)),
                'payables' => $sum($balances->where('id', $ap)),
                'expense' => $sum($balances->where('type', 'expense')),
            ],
        ]);
    }

    public function changeMode(Request $request, AccountingModeService $mode)
    {
        abort_unless($request->user()->can('account-index') || $request->user()->can('account-statement') ||
            $request->user()->can('balance-sheet') || $request->user()->can('chart-of-accounts-manage'), 403);
        $data = $request->validate(['mode' => ['required', 'in:simple,advanced']]);
        $mode->setDisplayMode($data['mode']);
        if ($data['mode'] === 'simple') return redirect()->route('accounting.overview');
        $user = $request->user();
        $route = match (true) {
            $user->can('account-statement') => 'accounting.trialBalance',
            $user->can('account-index') => 'accounting.reconciliation.index',
            $user->can('balance-sheet') => 'accounting.balanceSheet',
            default => 'accounting.chart-of-accounts.index',
        };
        return redirect()->route($route);
    }
}
