@extends('backend.layout.main')
@section('content')
<section><div class="container-fluid mt-3">
<div class="card"><div class="card-body">
<h3>Post Manual Journal</h3>
<p class="alert alert-warning">Only unrestricted GL accounts can be used here. Cash/bank, inventory, AR/AP, system and mapped accounts must be adjusted through the corresponding source workflows.</p>
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{route('accounting.manual-journals.store')}}">@csrf
<input type="hidden" name="request_key" value="{{old('request_key', $requestKey)}}">
<div class="row"><div class="col-md-3 form-group"><label>Date</label><input class="form-control entry-date" type="text" required name="entry_date" value="{{old('entry_date', now()->toDateString())}}" placeholder="YYYY-MM-DD" autocomplete="off"></div>
<div class="col-md-4 form-group"><label>Warehouse (optional)</label><select name="warehouse_id" class="form-control"><option value="">Company-wide</option>@foreach($warehouses as $warehouse)<option value="{{$warehouse->id}}" @selected(old('warehouse_id') == $warehouse->id)>{{$warehouse->name}}</option>@endforeach</select></div></div>
<div class="form-group"><label>Memo</label><textarea name="note" class="form-control" required maxlength="2000" rows="2">{{old('note')}}</textarea></div>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>GL account</th><th>Debit</th><th>Credit</th><th>Line description</th></tr></thead><tbody>
@for($i=0;$i<8;$i++)<tr><td><select class="form-control" name="lines[{{$i}}][account_id]"><option value="">—</option>@foreach($accounts as $account)<option value="{{$account->id}}" @selected(old("lines.$i.account_id") == $account->id)>{{$account->code}} - {{$account->name}}</option>@endforeach</select></td>
<td><input name="lines[{{$i}}][debit]" class="form-control" type="number" min="0" step="0.0001" value="{{old("lines.$i.debit", '0')}}"></td>
<td><input name="lines[{{$i}}][credit]" class="form-control" type="number" min="0" step="0.0001" value="{{old("lines.$i.credit", '0')}}"></td>
<td><input name="lines[{{$i}}][description]" class="form-control" maxlength="255" value="{{old("lines.$i.description")}}"></td></tr>@endfor
</tbody></table></div><p class="text-muted">Fill at least two lines, with equal total debit and credit. Empty rows are ignored. Maximum precision: four decimals.</p>
<button type="submit" class="btn btn-primary">Post Balanced Journal</button><a href="{{route('accounting.manual-journals.index')}}" class="btn btn-outline-secondary">Cancel</a>
</form></div></div>
</div></section>
@endsection
@push('scripts')
<script>
    $('.entry-date').datepicker({
        format: 'yyyy-mm-dd',
        endDate: new Date(),
        autoclose: true,
        todayHighlight: true
    });
</script>
@endpush
