@extends('backend.layout.main')
@section('content')
<section><div class="container-fluid mt-3">
<div class="card"><div class="card-body"><h3>Issue Inventory to Expense</h3>
<p class="alert alert-info">Phase one supports tracked standard products without variants, batches or serials. Physical stock issues are dated today. Cost uses retained import/landed-cost layers, falling back to ordinary product cost.</p>
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
<form action="{{route('accounting.inventory-issues.store')}}" method="POST">@csrf
<input name="request_key" type="hidden" value="{{old('request_key',$requestKey)}}">
<div class="row"><div class="col-md-3 form-group"><label>Date</label><input type="text" name="issue_date" class="form-control issue-date" required readonly value="{{now()->toDateString()}}" placeholder="YYYY-MM-DD" autocomplete="off"></div>
<div class="col-md-3 form-group"><label>Warehouse</label><select class="form-control" required name="warehouse_id"><option value="">Choose warehouse</option>@foreach($warehouses as $warehouse)<option value="{{$warehouse->id}}" @selected(old('warehouse_id')==$warehouse->id)>{{$warehouse->name}}</option>@endforeach</select></div>
<div class="col-md-3 form-group"><label>Purpose</label><select class="form-control" name="purpose" required>@foreach(['research'=>'R&amp;D','samples'=>'Samples','office_use'=>'Office use','waste'=>'Waste','other'=>'Other'] as $key=>$label)<option value="{{$key}}" @selected(old('purpose')===$key)>{!!$label!!}</option>@endforeach</select></div>
<div class="col-md-3 form-group"><label>Expense GL Account</label><select class="form-control" name="expense_account_id" required><option value="">Choose expense account</option>@foreach($accounts as $account)<option value="{{$account->id}}" @selected(old('expense_account_id')==$account->id)>{{$account->code}} - {{$account->name}}</option>@endforeach</select></div></div>
<div class="form-group"><label>Reason / Department</label><textarea name="note" class="form-control" rows="2" required maxlength="2000">{{old('note')}}</textarea></div>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Product</th><th>Base quantity</th></tr></thead><tbody>
@for($i=0;$i<5;$i++)<tr><td><select class="form-control" name="lines[{{$i}}][product_id]"><option value="">—</option>@foreach($products as $product)<option value="{{$product->id}}" @selected(old("lines.$i.product_id") == $product->id)>{{$product->name}} ({{$product->code}})</option>@endforeach</select></td>
<td><input class="form-control" type="number" name="lines[{{$i}}][qty]" min="0" step="0.0001" value="{{old("lines.$i.qty")}}"></td></tr>@endfor</tbody></table></div>
<p class="text-muted">Leave unused rows blank. Posting and reversals are atomic: insufficient stock or missing cost will abort the whole issue.</p>
<button type="submit" class="btn btn-primary">Post Internal Issue</button> <a href="{{route('accounting.inventory-issues.index')}}" class="btn btn-outline-secondary">Cancel</a>
</form></div></div>
</div></section>
@endsection
@push('scripts')
<script>
    $('.issue-date').datepicker({
        format: 'yyyy-mm-dd',
        startDate: new Date(),
        endDate: new Date(),
        autoclose: true,
        todayHighlight: true
    });
</script>
@endpush
