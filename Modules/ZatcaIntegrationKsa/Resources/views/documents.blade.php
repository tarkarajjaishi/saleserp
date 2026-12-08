@extends('backend.layout.main')

@section('content')
<section>
    <div class="container-fluid">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
            <div><h3 class="mb-1">ZATCA Document Log</h3><p class="text-muted mb-0">Immutable submission history for invoices and credit notes.</p></div>
            <a href="{{ route('zatca.ksa.dashboard') }}" class="btn btn-outline-secondary"><i class="ti ti-arrow-left mr-1"></i> Dashboard</a>
        </div>
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Date</th><th>Invoice</th><th>Warehouse</th><th>Type</th><th>ICV</th><th>Status</th><th>Attempts</th><th class="text-right">Action</th></tr></thead>
                        <tbody>
                            @forelse($documents as $document)
                            <tr>
                                <td>{{ $document->created_at->format('Y-m-d H:i') }}</td>
                                <td><strong>{{ $document->invoice_number }}</strong><br><small class="text-muted">{{ $document->uuid }}</small></td>
                                <td>{{ $document->egsUnit->warehouse->name ?? 'Deleted warehouse' }}</td>
                                <td>{{ ucfirst($document->document_type) }} / {{ ucfirst($document->invoice_subtype) }}</td>
                                <td>{{ $document->icv }}</td>
                                <td><span class="badge badge-{{ $document->isAccepted() ? 'success' : ($document->status === 'rejected' ? 'danger' : 'warning') }}">{{ $document->displayStatus() }}</span>@if($document->last_error)<br><small class="text-danger">{{ \Illuminate\Support\Str::limit($document->last_error, 90) }}</small>@endif</td>
                                <td><span title="Processing attempts, including signing failures; not a count of HTTP requests">{{ $document->attempts }}</span>
                                    @if(in_array($document->status, \Modules\ZatcaIntegrationKsa\Services\ZatcaRetryPolicy::STATUSES, true) && $document->attempts >= app(\Modules\ZatcaIntegrationKsa\Services\ZatcaRetryPolicy::class)->maxAttempts())
                                        <small class="d-block text-warning">Automatic retry limit reached. Resolve the cause, then retry this document; do not recreate the sale or refund.</small>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if($document->isAccepted() && $document->qr_code)
                                    <a href="{{ route('zatca.ksa.documents.print', $document) }}" class="btn btn-sm btn-outline-primary">Print</a>
                                    @endif
                                    @if($document->unsigned_xml)
                                    <a href="{{ route('zatca.ksa.documents.xml', $document) }}" class="btn btn-sm btn-outline-secondary">XML</a>
                                    @endif
                                    @if(in_array($document->status, ['pending', 'signing', 'signed', 'submitting', 'retryable_failure'], true) && auth()->user()->can('zatca.retry'))
                                    <form method="POST" action="{{ route('zatca.ksa.documents.retry', $document) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-primary" onclick="this.disabled=true; this.form.submit();">Retry</button>
                                    </form>
                                    @elseif(!$document->unsigned_xml)
                                    <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="8" class="text-center py-5 text-muted">No Phase 2 documents have been generated.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($documents->hasPages())<div class="card-footer">{{ $documents->links() }}</div>@endif
        </div>
    </div>
</section>
@endsection
