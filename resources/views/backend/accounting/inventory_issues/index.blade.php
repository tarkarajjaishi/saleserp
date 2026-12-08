@extends('backend.layout.main')
@section('content')
<section><div class="container-fluid mt-3">
<div class="card"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><h3>Internal Inventory Issues</h3>
@can('inventory-issue-post')<a class="btn btn-primary" href="{{route('accounting.inventory-issues.create')}}">New Issue</a>@endcan</div>
<p class="text-muted">R&amp;D, samples, office use and waste issue stock to an expense GL account without inventing a sale. Import landed cost is retained in allocation history.</p>
@if(session('message'))<div class="alert alert-success">{{session('message')}}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{implode(' ', $errors->all())}}</div>@endif
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Reference</th><th>Date</th><th>Warehouse</th><th>Purpose</th><th>Cost</th><th>Memo</th><th>Journal</th><th>Action</th></tr></thead><tbody>
@forelse($issues as $issue)<tr><td>ISSUE-{{$issue->id}}</td><td>{{$issue->issue_date->toDateString()}}</td><td>{{$issue->warehouse_id}}</td>
<td>{{ucwords(str_replace('_', ' ', $issue->purpose))}}</td><td>{{number_format((float)$issue->total_cost, 4)}}</td><td>{{$issue->note}}</td>
<td>{{$issue->entry?->reference_no ?? '—'}}</td><td>@if($issue->reversal_journal_entry_id)Reversed
@else @can('inventory-issue-reverse')<form method="POST" action="{{route('accounting.inventory-issues.reverse',$issue)}}" onsubmit="return confirm('Reverse stock and its journal entry?')">@csrf
<input class="form-control mb-1" name="reason" required minlength="5" maxlength="2000" placeholder="Reversal reason"><button type="submit" class="btn btn-sm btn-outline-danger">Reverse</button></form>@endcan @endif</td></tr>
@empty<tr><td colspan="8">No internal inventory issues.</td></tr>@endforelse</tbody></table></div>{{$issues->links()}}
</div></div>
</div></section>
@endsection
