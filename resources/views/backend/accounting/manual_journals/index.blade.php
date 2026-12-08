@extends('backend.layout.main')
@section('content')
<section><div class="container-fluid mt-3">
<div class="card"><div class="card-body">
<div class="d-flex justify-content-between align-items-center"><h3>Manual Journal Entries</h3>
@can('accounting-manual-journal-post')<a href="{{route('accounting.manual-journals.create')}}" class="btn btn-primary">Post Journal</a>@endcan</div>
<p class="text-muted">Entries are immutable. Corrections use linked, balanced reversal entries. System and mapped accounts require their original workflows.</p>
@if(session('message'))<div class="alert alert-success">{{session('message')}}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{implode(' ', $errors->all())}}</div>@endif
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Reference</th><th>Date</th><th>Warehouse</th><th>Memo</th><th>Posted JE</th><th>Status</th><th>Action</th></tr></thead>
<tbody>@forelse($journals as $journal)<tr>
<td>MJ-{{$journal->id}}</td><td>{{$journal->entry_date->toDateString()}}</td><td>{{$journal->warehouse_id ?: 'Company-wide'}}</td>
<td>{{$journal->note}}</td><td>{{$journal->entry?->reference_no ?? '—'}}</td><td>{{$journal->reversal_journal_entry_id ? 'Reversed' : 'Posted'}}</td>
<td>@if(!$journal->reversal_journal_entry_id && $journal->journal_entry_id)
@can('accounting-manual-journal-reverse')<form method="POST" action="{{route('accounting.manual-journals.reverse', $journal)}}" onsubmit="return confirm('Post an irreversible reversal entry?')">@csrf
<input name="reason" class="form-control mb-1" required minlength="5" maxlength="2000" placeholder="Reason for reversal"><button class="btn btn-sm btn-outline-danger">Reverse</button></form>@endcan
@else {{$journal->reversal?->reference_no ?? '—'}} @endif</td></tr>
@empty<tr><td colspan="7">No manual journals posted.</td></tr>@endforelse</tbody></table></div>
{{$journals->links()}}
</div></div>
</div></section>
@endsection
