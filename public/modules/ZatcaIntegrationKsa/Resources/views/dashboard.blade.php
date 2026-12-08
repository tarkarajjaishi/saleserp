@extends('backend.layout.main')

@push('css')
<style>
    .zatca-hero { background: linear-gradient(135deg, #0f6b50, #15976f); color: #fff; border: 0; }
    .zatca-stat { border: 1px solid #e8ecef; border-radius: 8px; }
    .zatca-stat .value { font-size: 1.75rem; font-weight: 700; line-height: 1; }
    .zatca-status { border-radius: 999px; padding: .3rem .65rem; font-size: .75rem; font-weight: 600; }
    .zatca-status-ready { background: #dff7eb; color: #087443; }
    .zatca-status-warn { background: #fff3cd; color: #856404; }
    .zatca-status-muted { background: #eef1f4; color: #5d6770; }
</style>
@endpush

@section('content')
<section>
    <div class="container-fluid">
        <div class="card zatca-hero mb-4">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
                <div>
                    <div class="text-uppercase small mb-2" style="opacity:.8; letter-spacing:.08em;">Saudi e-invoicing</div>
                    <h3 class="text-white mb-2">ZATCA Integration</h3>
                    <p class="mb-0">Manage Phase 1 QR codes and safely prepare warehouses for Phase 2 FATOORA.</p>
                </div>
                @can('zatca.settings')
                <a href="{{ route('zatca.ksa.settings') }}" class="btn btn-light mt-3 mt-md-0">
                    <i class="ti ti-settings mr-1"></i> Configuration
                </a>
                @endcan
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="card zatca-stat h-100"><div class="card-body"><div class="text-muted mb-2">Mode</div><div class="value text-capitalize">{{ $settings->zatca_mode ?? ($settings->is_zatca ? 'phase1' : 'disabled') }}</div></div></div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card zatca-stat h-100"><div class="card-body"><div class="text-muted mb-2">Documents</div><div class="value">{{ number_format($stats['total']) }}</div></div></div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card zatca-stat h-100"><div class="card-body"><div class="text-muted mb-2">Accepted</div><div class="value text-success">{{ number_format($stats['accepted']) }}</div></div></div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card zatca-stat h-100"><div class="card-body"><div class="text-muted mb-2">Needs attention</div><div class="value text-danger">{{ number_format($stats['pending'] + $stats['rejected']) }}</div></div></div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h4 class="mb-0">Hosting checks</h4></div>
            <div class="card-body">
                <p class="text-muted">Checks for this installation only. These do not certify production readiness or test the printer, scheduler installation or ZATCA network connection. Web and scheduled PHP settings can differ.</p>
                @foreach($hostingChecks as $check)
                <div class="border-bottom py-2">
                    <span class="badge badge-{{ $check['status'] === 'ok' ? 'success' : ($check['status'] === 'warning' ? 'warning' : 'info') }}">{{ $check['status'] === 'ok' ? 'Checked' : ($check['status'] === 'warning' ? 'Needs attention' : 'Verify deployment') }}</span>
                    <strong class="ml-2">{{ $check['label'] }}</strong>
                    <div class="text-muted mt-1">{{ $check['detail'] }}</div>
                </div>
                @endforeach
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h4 class="mb-0">Warehouse EGS readiness</h4>
                @can('zatca.documents')
                <a href="{{ route('zatca.ksa.documents') }}" class="btn btn-sm btn-outline-primary">View document log</a>
                @endcan
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Warehouse</th><th>Environment</th><th>Status</th><th>Activation</th><th>Certificate</th></tr></thead>
                        <tbody>
                            @forelse($egsUnits as $egs)
                            <tr>
                                <td><strong>{{ $egs->warehouse->name ?? 'Deleted warehouse' }}</strong><br><small class="text-muted">{{ $egs->egs_uuid }}</small></td>
                                <td class="text-capitalize">{{ $egs->environment }}<br><span class="badge badge-{{ $egs->is_active ? 'success' : 'secondary' }}">{{ $egs->is_active ? 'Active' : 'Standby / history' }}</span></td>
                                <td>
                                    @php
                                        $statusClass = $egs->status === 'production_ready' ? 'zatca-status-ready' : ($egs->status === 'configured' ? 'zatca-status-muted' : 'zatca-status-warn');
                                    @endphp
                                    <span class="zatca-status {{ $statusClass }}">{{ $egs->displayStatus() }}</span>
                                </td>
                                <td>{{ $egs->activation_at?->format('Y-m-d H:i') ?? 'Not scheduled' }}</td>
                                <td>
                                    @if($egs->certificate_expires_at)
                                        {{ $egs->certificate_expires_at->format('Y-m-d') }}
                                    @elseif($egs->status === 'production_ready')
                                        <span class="text-warning">Expiry not available</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="text-center py-5 text-muted">No warehouse EGS units are configured yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
