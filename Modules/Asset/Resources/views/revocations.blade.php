@extends('backend.layout.main')

@section('content')
<section class="forms"><div class="container-fluid mt-3">
    <h3>Revoked Assets</h3>
    @include('asset::partials.nav')
    <div class="card"><div class="card-body table-responsive"><table class="table table-striped table-bordered"><thead><tr><th>Code</th><th>Allocation</th><th>Asset</th><th>Custodian</th><th>Quantity</th><th>Revoked At</th><th>Revoked By</th><th>Reason</th></tr></thead><tbody>
        @forelse($revocations as $revocation)
            <tr><td>{{ $revocation->code }}</td><td>{{ $revocation->allocation?->code ?? '—' }}</td><td>{{ $revocation->asset?->name ?? '—' }}</td><td>{{ $revocation->allocation?->user?->name ?? '—' }}</td><td>{{ $revocation->quantity }}</td><td>{{ $revocation->revoked_at->format('Y-m-d') }}</td><td>{{ $revocation->revokedBy?->name ?? '—' }}</td><td>{{ $revocation->reason }}</td></tr>
        @empty<tr><td colspan="8" class="text-center text-muted">No revocations.</td></tr>@endforelse
    </tbody></table>{{ $revocations->links() }}</div></div>
</div></section>
@endsection
