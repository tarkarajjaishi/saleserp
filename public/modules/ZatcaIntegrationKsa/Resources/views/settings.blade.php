@extends('backend.layout.main')

@push('css')
<style>
    .zatca-mode-option { position: relative; display: block; border: 2px solid #e5e9ed; border-radius: 10px; padding: 1.1rem; cursor: pointer; height: 100%; transition: .18s ease; }
    .zatca-mode-option:hover { border-color: #7dc5ae; }
    .zatca-mode-option.active { border-color: #15976f; background: #f0fbf7; }
    .zatca-mode-option input { position: absolute; right: 1rem; top: 1rem; }
    .zatca-mode-icon { width: 42px; height: 42px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; background: #eaf7f2; color: #0f7757; font-size: 1.35rem; }
    .zatca-step { display: inline-flex; align-items: center; border-radius: 999px; padding: .3rem .65rem; font-size: .76rem; font-weight: 600; }
    .zatca-step-ready { color: #087443; background: #dff7eb; }
    .zatca-step-pending { color: #856404; background: #fff3cd; }
    .zatca-help { border-left: 4px solid #15976f; background: #f4faf8; padding: 1rem; }
</style>
@endpush

@section('content')
@php
    $editingEgs = request('edit') ? $egsUnits->firstWhere('id', (int) request('edit')) : null;
@endphp
<section>
    <div class="container-fluid">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
            <div>
                <h3 class="mb-1">ZATCA Settings</h3>
                <p class="text-muted mb-0">Choose the integration level and onboard each warehouse separately.</p>
            </div>
            <a href="{{ route('zatca.ksa.dashboard') }}" class="btn btn-outline-secondary mt-2 mt-md-0"><i class="ti ti-arrow-left mr-1"></i> Dashboard</a>
        </div>

        @if($errors->any())
        <div class="alert alert-danger"><strong>Please correct the highlighted information.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <div class="card mb-4">
            <div class="card-header"><h4 class="mb-0">Integration mode</h4></div>
            <div class="card-body">
                @php
                    $currentMode = $settings->zatca_mode ?? ($settings->is_zatca ? 'phase1' : 'disabled');
                @endphp
                <form action="{{ route('zatca.ksa.settings.mode') }}" method="post">
                    @csrf
                    @method('PUT')
                    <div class="row">
                        <div class="col-lg-4 mb-3">
                            <label class="zatca-mode-option {{ $currentMode === 'disabled' ? 'active' : '' }}">
                                <input type="radio" name="zatca_mode" value="disabled" {{ $currentMode === 'disabled' ? 'checked' : '' }}>
                                <span class="zatca-mode-icon"><i class="ti ti-circle-off"></i></span>
                                <strong class="d-block mt-3">Disabled</strong>
                                <small class="text-muted">No ZATCA QR or Phase 2 submission.</small>
                            </label>
                        </div>
                        <div class="col-lg-4 mb-3">
                            <label class="zatca-mode-option {{ $currentMode === 'phase1' ? 'active' : '' }}">
                                <input type="radio" name="zatca_mode" value="phase1" {{ $currentMode === 'phase1' ? 'checked' : '' }}>
                                <span class="zatca-mode-icon"><i class="ti ti-qrcode"></i></span>
                                <strong class="d-block mt-3">Phase 1 — QR only</strong>
                                <small class="text-muted">Keeps the existing five-tag QR behavior.</small>
                            </label>
                        </div>
                        <div class="col-lg-4 mb-3">
                            <label class="zatca-mode-option {{ $currentMode === 'phase2' ? 'active' : '' }}">
                                <input type="radio" name="zatca_mode" value="phase2" {{ $currentMode === 'phase2' ? 'checked' : '' }}>
                                <span class="zatca-mode-icon"><i class="ti ti-file-certificate"></i></span>
                                <strong class="d-block mt-3">Phase 2 — FATOORA</strong>
                                <small class="text-muted">Signed UBL, reporting, clearance and nine-tag QR.</small>
                            </label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy mr-1"></i> Save mode</button>
                </form>
            </div>
        </div>

        @include('zatcaintegrationksa::charge_settings')
        @include('zatcaintegrationksa::tax_category_settings')

        <div class="card mb-4">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h4 class="mb-0">Warehouse EGS units</h4>
                <button type="button" class="btn btn-primary" data-toggle="collapse" data-target="#new-egs-form"><i class="ti ti-plus mr-1"></i> Add EGS unit</button>
            </div>
            <div class="card-body">
                <div class="zatca-help mb-4">
                    <strong>Safe activation:</strong> each environment keeps separate credentials and document history. Complete Sandbox, prepare Simulation, validate real transaction types, then prepare Production. Stored secrets are never shown on this screen.
                </div>
                @if(!config('zatcaintegrationksa.production_enabled', false))
                <div class="alert alert-warning py-2"><strong>Production safety lock is ON.</strong> Production onboarding may be prepared, but a Production EGS cannot become active until Simulation evidence is complete and the server administrator enables production.</div>
                @endif

                <div id="new-egs-form" class="collapse {{ $errors->any() || $editingEgs ? 'show' : '' }} mb-4">
                    <form action="{{ $editingEgs ? route('zatca.ksa.egs.update', $editingEgs) : route('zatca.ksa.egs.store') }}" method="post" class="border rounded p-3">
                        @csrf
                        @if($editingEgs) @method('PUT') @endif
                        <h5 class="mb-3">{{ $editingEgs ? 'Edit EGS configuration' : 'New EGS configuration' }}</h5>
                        <div class="row">
                            <div class="col-md-4 form-group"><label>Warehouse *</label><select name="warehouse_id" class="form-control" required><option value="">Select warehouse</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" {{ (int) old('warehouse_id', $editingEgs?->warehouse_id) === (int) $warehouse->id ? 'selected' : '' }}>{{ $warehouse->name }}</option>@endforeach</select></div>
                            <div class="col-md-4 form-group"><label>Environment *</label><select name="environment" class="form-control" required>@foreach(['sandbox' => 'Developer / Sandbox', 'simulation' => 'Simulation', 'production' => 'Production'] as $value => $label)<option value="{{ $value }}" {{ old('environment', $editingEgs?->environment ?? 'sandbox') === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></div>
                            <div class="col-md-4 form-group"><label>Supported invoices *</label><select name="invoice_types" class="form-control" required>@foreach(['1100' => 'B2B and B2C', '1000' => 'B2B only', '0100' => 'B2C only'] as $value => $label)<option value="{{ $value }}" {{ old('invoice_types', $editingEgs?->invoice_types ?? '1100') === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select><small class="form-text text-muted">ZATCA functionality map: 1000 Standard, 0100 Simplified, 1100 both.</small></div>
                            <div class="col-md-8 form-group"><label>EGS UUID *</label><input name="egs_uuid" class="form-control" value="{{ old('egs_uuid', $editingEgs?->egs_uuid ?? (string) \Illuminate\Support\Str::uuid()) }}" required></div>
                            <div class="col-md-4 form-group"><label>Solution version *</label><input name="solution_version" class="form-control" value="{{ old('solution_version', $editingEgs?->solution_version ?? '1.0') }}" required></div>
                            <div class="col-md-6 form-group"><label>Legal organization name *</label><input name="organization_name" class="form-control" value="{{ old('organization_name', $editingEgs?->organization_name ?? $settings->company_name) }}" required></div>
                            <div class="col-md-6 form-group"><label>Organization unit / branch *</label><input name="organization_unit_name" class="form-control" value="{{ old('organization_unit_name', $editingEgs?->organization_unit_name) }}" required></div>
                            <div class="col-md-6 form-group"><label>Certificate common name *</label><input name="common_name" class="form-control" value="{{ old('common_name', $editingEgs?->common_name) }}" required></div>
                            <div class="col-md-6 form-group"><label>Business category *</label><input name="business_category" class="form-control" value="{{ old('business_category', $editingEgs?->business_category ?? 'Retail') }}" required></div>
                            <div class="col-md-4 form-group"><label>VAT number *</label><input name="vat_number" class="form-control" maxlength="15" value="{{ old('vat_number', $editingEgs?->vat_number ?? $settings->vat_registration_number) }}" required></div>
                            <div class="col-md-4 form-group"><label>CRN *</label><input name="crn" class="form-control" maxlength="10" value="{{ old('crn', $editingEgs?->crn) }}" required></div>
                            <div class="col-md-4 form-group"><label>Activation date/time ({{ config('app.timezone') }})</label><input type="datetime-local" name="activation_at" class="form-control" value="{{ old('activation_at', optional($editingEgs?->activation_at)->format('Y-m-d\TH:i')) }}"><small class="form-text text-muted">Application server time. Saudi equivalent is shown after saving.</small></div>
                            <div class="col-md-6 form-group"><label>Seller name *</label><input name="seller_name" class="form-control" value="{{ old('seller_name', $editingEgs?->seller_name ?? $settings->company_name) }}" required></div>
                            <div class="col-md-6 form-group"><label>Seller Arabic name</label><input name="seller_name_ar" class="form-control" dir="rtl" value="{{ old('seller_name_ar', $editingEgs?->seller_name_ar) }}"></div>
                            <div class="col-md-6 form-group"><label>Street *</label><input name="street" class="form-control" value="{{ old('street', $editingEgs?->street) }}" required></div>
                            <div class="col-md-3 form-group"><label>Building number *</label><input name="building_number" class="form-control" maxlength="4" value="{{ old('building_number', $editingEgs?->building_number) }}" required></div>
                            <div class="col-md-3 form-group"><label>Additional number</label><input name="additional_number" class="form-control" maxlength="4" value="{{ old('additional_number', $editingEgs?->additional_number) }}"></div>
                            <div class="col-md-4 form-group"><label>District *</label><input name="district" class="form-control" value="{{ old('district', $editingEgs?->district) }}" required></div>
                            <div class="col-md-4 form-group"><label>City *</label><input name="city" class="form-control" value="{{ old('city', $editingEgs?->city) }}" required></div>
                            <div class="col-md-4 form-group"><label>Postal code *</label><input name="postal_code" class="form-control" maxlength="5" value="{{ old('postal_code', $editingEgs?->postal_code) }}" required></div>
                        </div>
                        <button type="submit" class="btn btn-primary">{{ $editingEgs ? 'Update EGS configuration' : 'Save EGS configuration' }}</button>
                        <a href="{{ route('zatca.ksa.settings') }}" class="btn btn-link">Cancel</a>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead><tr><th>Warehouse</th><th>Environment</th><th>Status</th><th>VAT / CRN</th><th>Onboarding</th></tr></thead>
                        <tbody>
                            @forelse($egsUnits as $egs)
                            <tr>
                                <td><strong>{{ $egs->warehouse->name ?? 'Deleted warehouse' }}</strong><br><small class="text-muted">{{ $egs->egs_uuid }}</small></td>
                                <td class="text-capitalize">{{ $egs->environment }}<br><span class="badge badge-{{ $egs->is_active ? 'success' : 'secondary' }}">{{ $egs->is_active ? 'Active for warehouse' : 'Standby / history' }}</span><br><small>{{ ['0100' => 'B2C only', '1000' => 'B2B only', '1100' => 'B2B + B2C'][$egs->invoice_types] ?? $egs->invoice_types }}</small>@if(($egsReplacementsInstalled ?? false) && $egs->replaces_egs_unit_id)<br><small class="text-muted">Replacement for EGS #{{ $egs->replaces_egs_unit_id }}</small>@endif</td>
                                <td>
                                    <span class="zatca-step {{ in_array($egs->status, ['compliance_passed', 'production_ready'], true) ? 'zatca-step-ready' : 'zatca-step-pending' }}">{{ $egs->displayStatus() }}</span>
                                    @if($egs->compliance_checks)
                                        @php
                                            $failedChecks = collect($egs->compliance_checks)->where('passed', false);
                                            $warningChecks = collect($egs->compliance_checks)->filter(fn ($check) => !empty($check['warnings'] ?? []));
                                            $requiredChecks = collect(\Modules\ZatcaIntegrationKsa\Services\ZatcaComplianceRequirements::samples((string) $egs->invoice_types))->pluck(0);
                                        @endphp
                                        <br><small class="text-muted">{{ collect($egs->compliance_checks)->only($requiredChecks->all())->where('passed', true)->count() }}/{{ $requiredChecks->count() }} required compliance checks passed</small>
                                        @if($failedChecks->isNotEmpty())
                                        <details class="mt-2">
                                            <summary class="text-danger small" style="cursor:pointer">View ZATCA validation errors</summary>
                                            <ul class="small text-danger pl-3 mt-1 mb-0">
                                                @foreach($failedChecks as $checkName => $check)
                                                    @forelse($check['errors'] ?? [] as $error)
                                                    <li><strong>{{ str_replace('_', ' ', ucfirst($checkName)) }}:</strong> {{ $error['code'] ?? 'ERROR' }} — {{ $error['message'] ?? 'ZATCA rejected this document.' }}</li>
                                                    @empty
                                                    <li><strong>{{ str_replace('_', ' ', ucfirst($checkName)) }}:</strong> ZATCA rejected this document.</li>
                                                    @endforelse
                                                @endforeach
                                            </ul>
                                        </details>
                                        @endif
                                        @if($warningChecks->isNotEmpty())
                                        <details class="mt-2">
                                            <summary class="text-warning small" style="cursor:pointer">View non-blocking ZATCA warnings</summary>
                                            <ul class="small text-warning pl-3 mt-1 mb-0">
                                                @foreach($warningChecks as $checkName => $check)
                                                    @foreach($check['warnings'] ?? [] as $warning)
                                                    <li><strong>{{ str_replace('_', ' ', ucfirst($checkName)) }}:</strong> {{ $warning['code'] ?? 'WARNING' }} — {{ $warning['message'] ?? 'ZATCA accepted this document with a warning.' }}</li>
                                                    @endforeach
                                                @endforeach
                                            </ul>
                                        </details>
                                        @endif
                                    @endif
                                    @if($egs->last_error && !$egs->compliance_checks)<br><small class="text-danger">{{ \Illuminate\Support\Str::limit($egs->last_error, 160) }}</small>@endif
                                </td>
                                <td>{{ $egs->vat_number }}<br><small class="text-muted">CRN {{ $egs->crn }}</small></td>
                                <td style="min-width:260px">
                                    @can('zatca.settings')
                                    @if(!$egs->isProductionReady())
                                    <a href="{{ route('zatca.ksa.settings', ['edit' => $egs->id]) }}#new-egs-form" class="btn btn-sm btn-outline-secondary mb-2">Edit configuration</a>
                                    @endif
                                    @endcan
                                    @can('zatca.onboarding')
                                    @if($egs->status === 'configured')
                                    <form action="{{ route('zatca.ksa.egs.compliance', $egs) }}" method="post" class="form-inline">
                                        @csrf
                                        <input name="otp" class="form-control form-control-sm mr-2" inputmode="numeric" maxlength="6" placeholder="6-digit OTP" required style="width:110px">
                                        <button class="btn btn-sm btn-primary" type="submit">Get compliance CSID</button>
                                    </form>
                                    @elseif(in_array($egs->status, ['compliance_ready', 'compliance_failed'], true))
                                    @if(\Modules\ZatcaIntegrationKsa\Services\ZatcaComplianceRequirements::canReconcile((string) $egs->invoice_types, $egs->compliance_checks))
                                    <p class="small text-muted mb-1">ZATCA reports the required checks were already completed. Request the operational CSID to verify completion; no check is marked passed unless ZATCA issues it.</p>
                                    <form action="{{ route('zatca.ksa.egs.production', $egs) }}" method="post">
                                        @csrf
                                        <button class="btn btn-sm btn-success" type="submit" data-confirm-message="Ask ZATCA to verify prior completion and issue the {{ ucfirst($egs->environment) }} operational CSID? This stores credentials but does not activate the EGS or change invoicing mode." data-confirm-type="warning">Verify completion and request {{ ucfirst($egs->environment) }} operational CSID</button>
                                    </form>
                                    @else
                                    <form action="{{ route('zatca.ksa.egs.compliance-checks', $egs) }}" method="post">
                                        @csrf
                                        <button class="btn btn-sm btn-primary" type="submit" onclick="this.disabled=true; this.form.submit();">Run {{ count(\Modules\ZatcaIntegrationKsa\Services\ZatcaComplianceRequirements::samples((string) $egs->invoice_types)) }} required compliance checks</button>
                                    </form>
                                    @endif
                                    @elseif($egs->status === 'compliance_passed')
                                    <form action="{{ route('zatca.ksa.egs.production', $egs) }}" method="post">
                                        @csrf
                                        <button class="btn btn-sm btn-success" type="submit" data-confirm-message="Confirm that all ZATCA compliance checks have passed. Continue?" data-confirm-type="warning">Request {{ $egs->environment === 'production' ? 'Production' : ucfirst($egs->environment).' operational' }} CSID</button>
                                    </form>
                                    @else
                                    <span class="text-success"><i class="ti ti-circle-check mr-1"></i> Credentials ready</span>
                                    @if($egs->environment !== 'sandbox')
                                    <details class="mt-2">
                                        <summary class="small text-primary" style="cursor:pointer">Renew operational CSID</summary>
                                        <form action="{{ route('zatca.ksa.egs.renew', $egs) }}" method="post" class="form-inline mt-2">
                                            @csrf
                                            <input name="otp" class="form-control form-control-sm mr-2" inputmode="numeric" maxlength="6" placeholder="6-digit OTP" required style="width:110px">
                                            <button class="btn btn-sm btn-outline-primary" type="submit" data-confirm-message="Renew this EGS certificate using a fresh ZATCA OTP?" data-confirm-type="warning">Renew</button>
                                        </form>
                                    </details>
                                    @endif
                                    @endif
                                    @endcan
                                    @can('zatca.settings')
                                    <form action="{{ route('zatca.ksa.egs.activation', $egs) }}" method="post" class="form-inline mt-2">
                                        @csrf
                                        @method('PUT')
                                        <input type="datetime-local" name="activation_at" class="form-control form-control-sm mr-2" value="{{ optional($egs->activation_at)->format('Y-m-d\TH:i') }}" required style="width:175px">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Set activation</button>
                                    </form>
                                    @if($egs->activation_at)
                                    <small class="d-block text-muted mt-1">Saudi time: {{ $egs->activation_at->copy()->setTimezone(config('zatcaintegrationksa.timezone'))->format('Y-m-d H:i') }}</small>
                                    @endif

                                    @if($egs->isProductionReady() && !$egs->is_active)
                                    <form action="{{ route('zatca.ksa.egs.make-active', $egs) }}" method="post" class="mt-2">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary" data-confirm-message="Make this {{ ucfirst($egs->environment) }} EGS active for {{ $egs->warehouse->name ?? 'this warehouse' }}? The current EGS will become historical." data-confirm-type="warning">Use this EGS</button>
                                    </form>
                                    @endif

                                    @php
                                        $nextEnvironment = ['sandbox' => 'simulation', 'simulation' => 'production'][$egs->environment] ?? null;
                                    @endphp
                                    @if(($egsReplacementsInstalled ?? false) && $egs->isProductionReady() && in_array($egs->invoice_types, ['0100', '1000'], true))
                                        @php
                                            $successor = $egsUnits->firstWhere('replaces_egs_unit_id', $egs->id);
                                        @endphp
                                        @if($successor)
                                            <a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('zatca.ksa.settings', ['edit' => $successor->id]) }}">Review B2B + B2C EGS</a>
                                        @else
                                            <form action="{{ route('zatca.ksa.egs.prepare-both', $egs) }}" method="post" class="mt-2">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary" data-confirm-message="Prepare a separate B2B + B2C EGS draft? The current EGS stays active. No credentials are copied and no invoice is submitted." data-confirm-type="warning">Prepare B2B + B2C EGS</button>
                                            </form>
                                        @endif
                                    @endif
                                    @php
                                        $nextExists = $nextEnvironment ? $egsUnits->contains(fn ($unit) => (int) $unit->warehouse_id === (int) $egs->warehouse_id && $unit->environment === $nextEnvironment) : false;
                                    @endphp
                                    @if($egs->isProductionReady() && $nextEnvironment && !$nextExists)
                                    <form action="{{ route('zatca.ksa.egs.prepare-environment', $egs) }}" method="post" class="mt-2">
                                        @csrf
                                        <input type="hidden" name="environment" value="{{ $nextEnvironment }}">
                                        <button type="submit" class="btn btn-sm btn-outline-primary" data-confirm-message="Prepare separate {{ ucfirst($nextEnvironment) }} credentials? Existing {{ ucfirst($egs->environment) }} history will be preserved." data-confirm-type="warning">Prepare {{ ucfirst($nextEnvironment) }}</button>
                                    </form>
                                    @elseif($nextEnvironment && $nextExists)
                                    <small class="d-block text-muted mt-2">{{ ucfirst($nextEnvironment) }} EGS already prepared.</small>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="text-center py-4 text-muted">No EGS unit configured.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer text-muted small">TLS verification enforced · secrets encrypted using the application key</div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('.zatca-mode-option input').forEach(function (input) {
        input.addEventListener('change', function () {
            document.querySelectorAll('.zatca-mode-option').forEach(function (option) { option.classList.remove('active'); });
            input.closest('.zatca-mode-option').classList.add('active');
        });
    });
</script>
@endpush
