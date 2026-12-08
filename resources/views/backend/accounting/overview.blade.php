@extends('backend.layout.main')
@section('content')
<section><div class="container-fluid mt-3">
<div class="card"><div class="card-body"><h3>Money Overview</h3><p class="text-muted">Simple presentation of the authoritative double-entry ledger. No accounting data is converted or duplicated when switching views. Values are through today{{ $warehouseId ? ', warehouse '.$warehouseId : ', all warehouses / company-wide' }}.</p>
<div class="row">@foreach(['cash_balance'=>'Cash / Bank Balance','receivables'=>'Accounts Receivable','payables'=>'Accounts Payable','expense'=>'Posted Operating Expenses','cash_debits'=>'Cash / Bank Debits (All Sources)','cash_credits'=>'Cash / Bank Credits (All Sources)'] as $key=>$label)
<div class="col-md-4 mb-3"><div class="card border"><div class="card-body"><div class="text-muted small">{{$label}}</div><h3 class="mb-0">{{number_format((float)$totals[$key],2)}}</h3></div></div></div>@endforeach</div>
<p class="small text-muted">Cash debits/credits are gross ledger movements, including transfers and opening balances; they are not sales revenue or net cash flow. Receivables/payables reflect mapped control balances, not invoice aging. Use detailed reports for reconciled period totals.</p>
<div class="d-flex flex-wrap" style="gap:1rem">@can('account-index')<a href="{{route('accounting.reconciliation.index')}}">Accounting Health</a>@endcan
@can('balance-sheet')<a href="{{route('accounting.profitAndLoss')}}">Profit &amp; Loss</a>@endcan
@can('account-statement')<a href="{{route('accounting.generalLedger')}}">General Ledger</a>@endcan</div></div></div>
</div></section>
@endsection
