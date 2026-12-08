@extends('backend.layout.main')
@section('content')
<section><div class="container-fluid mt-3">
<div class="card"><div class="card-body"><h3>Create General Ledger Account</h3>
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{route('accounting.chart-of-accounts.store')}}">@csrf
<div class="form-group"><label>Account Code</label><input name="code" class="form-control" required maxlength="32" value="{{old('code')}}"></div>
<div class="form-group"><label>Account Name</label><input name="name" class="form-control" required maxlength="255" value="{{old('name')}}"></div>
<div class="form-group"><label>Account Type</label><select class="form-control" name="account_type" required>
@foreach(['asset'=>'Asset','liability'=>'Liability','equity'=>'Equity','revenue'=>'Revenue','cogs'=>'Cost of Goods Sold','expense'=>'Expense'] as $type=>$label)<option value="{{$type}}" @selected(old('account_type')===$type)>{{$label}}</option>@endforeach</select></div>
<div class="form-group"><label>Optional Parent</label><select name="parent_id" class="form-control"><option value="">None</option>@foreach($parents as $parent)<option value="{{$parent->id}}" @selected(old('parent_id')==$parent->id)>{{$parent->code}} — {{$parent->name}} ({{$parent->account_type}})</option>@endforeach</select></div>
<p class="text-muted">Use the Chart of Accounts editor for subsequent name/code changes. System control accounts and payment mappings remain managed separately.</p>
<button class="btn btn-primary">Create GL Account</button> <a class="btn btn-outline-secondary" href="{{route('accounting.chart-of-accounts.index')}}">Cancel</a></form></div></div>
</div></section>
@endsection
