<?php

namespace Modules\ZatcaIntegrationKsa\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\GeneralSetting;
use App\Models\Warehouse;
use App\Services\ZatcaInvoicePresentation;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ZatcaIntegrationKsa\Contracts\ZatcaEngine;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaEgsUnit;
use Modules\ZatcaIntegrationKsa\Http\Requests\ComplianceCsidRequest;
use Modules\ZatcaIntegrationKsa\Http\Requests\UpdateZatcaModeRequest;
use Modules\ZatcaIntegrationKsa\Http\Requests\UpsertEgsUnitRequest;
use Modules\ZatcaIntegrationKsa\Services\ZatcaDocumentService;
use Modules\ZatcaIntegrationKsa\Services\ZatcaEgsLifecycleService;
use Modules\ZatcaIntegrationKsa\Services\ZatcaOnboardingErrorMessage;
use Modules\ZatcaIntegrationKsa\Services\ZatcaHostingReadiness;
use Modules\ZatcaIntegrationKsa\Services\ZatcaFiscalPrintAmounts;
use Modules\ZatcaIntegrationKsa\Services\ZatcaQrIntegrity;

class ZatcaController extends Controller
{
    public function salePreview(\App\Http\Requests\Sale\StoreSaleRequest $request): \Illuminate\Http\JsonResponse
    {
        abort_unless(app(\App\Services\ZatcaIntegrationService::class)->moduleIsAvailable()
            && app(\Modules\ZatcaIntegrationKsa\Services\ZatcaModeService::class)->isPhase2(), 422, 'Phase 2 preview is not available.');
        try {
            return DB::transaction(function () use ($request) {
                $input = $request->all();
                $request->validate(['product_id' => ['array', 'max:200']]);
                abort_unless(in_array((int) ($input['sale_status'] ?? 0), [1, 5], true), 422, 'Select a completed sale for fiscal preview.');
                app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) ($input['warehouse_id'] ?? 0));
                $input = app(\App\Http\Controllers\SaleController::class)->prepareFiscalPreviewData($input);
                app(\App\Services\ZatcaIntegrationService::class)->validatePhase2RequestIdentity($input);
                $data = app(\App\Services\Domain\SaleDomainService::class)->previewFiscalSale($input, $request->user());
                app(\Modules\ZatcaIntegrationKsa\Services\ZatcaSalePreflight::class)->validateParties($data);
                if (app(\App\Services\ZatcaIntegrationService::class)->requiresAdjustedSalePreview($data)) {
                    $data = app(\Modules\ZatcaIntegrationKsa\Services\ZatcaAdjustedSaleWorkflow::class)->prepare($data, true);
                } else {
                    app(\Modules\ZatcaIntegrationKsa\Services\ZatcaSalePreflight::class)->validateCurrency($data);
                    app(\Modules\ZatcaIntegrationKsa\Services\ZatcaSalePreflight::class)->validate($data);
                }
                return response()->json(app(\Modules\ZatcaIntegrationKsa\Services\ZatcaSalePreview::class)->issue($data))
                    ->header('Cache-Control', 'no-store, private');
            });
        } catch (\App\Exceptions\SaleValidationException $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages([$exception->getField() ?: 'zatca_sale_preview' => $exception->getMessage()]);
        }
    }

    /** Read-only, quantity-specific preview; never returns internal history/plans. */
    public function returnPreview(\App\Models\Sale $sale, Request $request): \Illuminate\Http\JsonResponse
    {
        abort_unless(\Spatie\Permission\Models\Role::find(auth()->user()->role_id)?->checkPermissionTo('returns-add'), 403);
        $input = $request->validate([
            'product_sale_id' => ['required', 'array', 'min:1', 'max:200'],
            'product_sale_id.*' => ['required', 'integer', 'min:1', 'distinct'],
            'qty' => ['required', 'array', 'min:1', 'max:200'],
            'qty.*' => ['required', 'numeric', 'gt:0'],
            'zatca_charge_refunds' => ['sometimes', 'array:shipping_cost,service_charge'],
            'zatca_charge_refunds.*' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
        ]);
        return $sale->getConnection()->transaction(function () use ($sale, $input) {
            $sale = $sale->newQuery()->whereKey($sale->id)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id);
            $source = \App\Models\Product_Sale::on($sale->getConnectionName())->where('sale_id', $sale->id)->get()->keyBy('id');
            $input['product_id'] = [];
            foreach ($input['product_sale_id'] as $index => $id) {
                $input['product_id'][$index] = $source->get($id)?->product_id;
            }
            $data = app(\Modules\ZatcaIntegrationKsa\Services\ZatcaReturnPreflight::class)->prepare($sale, $input, true);
            $plan = $data['_zatca_return_plan'] ?? $data['_zatca_return_preview'];
            $rounding = $plan['rounding_adjustments'] ?? [];
            $consent = $rounding === [] ? null : (new \Modules\ZatcaIntegrationKsa\Services\ZatcaReturnRoundingConsent)->issue($sale, $plan);
            return response()->json(['lines' => array_map(fn ($line) => array_intersect_key($line, array_flip([
                'source_line_id', 'quantity', 'unit_price', 'vat_rate', 'vat_amount', 'line_total',
            ])), $plan['lines']), 'totals' => $plan['totals'], 'total_qty' => $data['total_qty'],
                'change_sale_status' => $data['change_sale_status'],
                'rounding_adjustments' => $rounding, 'rounding_consent_token' => $consent['token'] ?? null,
                'rounding_consent_expires_at' => $consent['expires_at'] ?? null,
            ])->header('Cache-Control', 'no-store, private');
        });
    }

    public function __construct(
        private readonly ZatcaEngine $engine,
        private readonly ZatcaDocumentService $documents,
        private readonly ZatcaEgsLifecycleService $egsLifecycle
    )
    {
    }

    public function index(ZatcaHostingReadiness $hosting): View
    {
        abort_unless(auth()->user()->can('zatca.dashboard'), 403);

        $settings = GeneralSetting::latest()->first();
        $egsUnits = ZatcaEgsUnit::with('warehouse')->orderBy('warehouse_id')->get();
        $stats = [
            'total' => ZatcaDocument::count(),
            'pending' => ZatcaDocument::whereIn('status', ['pending', 'signing', 'signed', 'submitting', 'retryable_failure'])->count(),
            'accepted' => ZatcaDocument::whereIn('status', ['reported', 'cleared', 'accepted_with_warnings'])->count(),
            'rejected' => ZatcaDocument::where('status', 'rejected')->count(),
        ];

        $hostingChecks = $hosting->checks();

        return view('zatcaintegrationksa::dashboard', compact('settings', 'egsUnits', 'stats', 'hostingChecks'));
    }

    public function settings(): View
    {
        abort_unless(auth()->user()->can('zatca.settings'), 403);

        $settings = GeneralSetting::latest()->first();
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();
        $egsUnits = ZatcaEgsUnit::with('warehouse')->orderBy('warehouse_id')->get();

        return view('zatcaintegrationksa::settings', [
            'egsReplacementsInstalled' => \Illuminate\Support\Facades\Schema::hasColumn('zatca_egs_units', 'replaces_egs_unit_id'),
            'settings' => $settings,
            'warehouses' => $warehouses,
            'egsUnits' => $egsUnits,
            'packageVersion' => $this->engine->packageVersion(),
            'chargeSettingsInstalled' => app(\Modules\ZatcaIntegrationKsa\Services\ZatcaChargeTaxSettings::class)->installed(),
            'chargeTaxSelections' => app(\Modules\ZatcaIntegrationKsa\Services\ZatcaChargeTaxSettings::class)->selections(),
            'chargeTaxOptions' => \App\Models\Tax::query()->where('is_active', true)->where('rate', '>', 0)->where('rate', '<=', 100)->orderBy('name')->get(),
            'taxCategoriesInstalled' => app(\Modules\ZatcaIntegrationKsa\Services\ZatcaTaxCategorySettings::class)->installed(),
            'taxCategorySelections' => app(\Modules\ZatcaIntegrationKsa\Services\ZatcaTaxCategorySettings::class)->selections(),
            'taxCategoryOptions' => \App\Models\Tax::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function updateTaxCategory(\Modules\ZatcaIntegrationKsa\Http\Requests\UpdateTaxCategoryRequest $request): RedirectResponse
    {
        app(\Modules\ZatcaIntegrationKsa\Services\ZatcaTaxCategorySettings::class)->save(
            (int) $request->validated('tax_id'), $request->safe()->only(['category', 'reason_code', 'reason_text']), (int) $request->user()->id);
        return back()->with('message', 'Tax category mapping saved. This is configuration only: non-standard VAT checkout remains under verification. Historical invoices are unchanged.');
    }

    public function updateChargeTaxes(\Modules\ZatcaIntegrationKsa\Http\Requests\UpdateChargeTaxesRequest $request): RedirectResponse
    {
        app(\Modules\ZatcaIntegrationKsa\Services\ZatcaChargeTaxSettings::class)->save(
            $request->safe()->only(['shipping_cost', 'service_charge']), (int) $request->user()->id);
        return back()->with('message', 'Charge tax mappings saved. Historical invoices are unchanged. Saving mappings does not enable the charge checkout release gate.');
    }

    public function updateMode(UpdateZatcaModeRequest $request): RedirectResponse
    {
        $settings = GeneralSetting::latest()->firstOrFail();
        $mode = $request->validated('zatca_mode');

        if ($mode === 'phase2') {
            $activeWarehouseIds = Warehouse::query()->where('is_active', true)->pluck('id');
            $readyUnits = ZatcaEgsUnit::query()
                ->where('is_active', true)
                ->whereIn('warehouse_id', $activeWarehouseIds)
                ->get()
                ->filter(fn (ZatcaEgsUnit $unit): bool => $unit->isOperational());
            $readyWarehouseIds = $readyUnits->pluck('warehouse_id');
            $missing = Warehouse::query()
                ->whereIn('id', $activeWarehouseIds->diff($readyWarehouseIds))
                ->pluck('name')
                ->implode(', ');

            if ($activeWarehouseIds->isEmpty() || $missing !== '') {
                return back()->with('not_permitted', 'Phase 2 requires a ready, active EGS for every active warehouse. Missing: '.($missing ?: 'no active warehouse is available').'.');
            }
            if (! config('zatcaintegrationksa.production_enabled', false)
                && $readyUnits->contains(fn (ZatcaEgsUnit $unit): bool => $unit->environment === 'production')) {
                return back()->with('not_permitted', 'Production EGS units are safety-locked by the server. Complete simulation validation and enable ZATCA_PRODUCTION_ENABLED before selecting Phase 2.');
            }
            $activeProductionUnits = $readyUnits->where('environment', 'production');
            foreach ($activeProductionUnits as $productionUnit) {
                $missingEvidence = $this->egsLifecycle->missingSimulationEvidence($productionUnit);
                if ($missingEvidence !== []) {
                    return back()->with('not_permitted', 'Production EGS for '.($productionUnit->warehouse?->name ?? 'warehouse '.$productionUnit->warehouse_id).' is missing Simulation evidence: '.implode(', ', $missingEvidence).'.');
                }
            }
        }

        $settings->zatca_mode = $mode;
        $settings->is_zatca = $mode !== 'disabled';
        $settings->save();

        cache()->forget('general_setting');

        return back()->with('message', 'ZATCA mode updated successfully.');
    }

    public function storeEgs(UpsertEgsUnitRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['egs_serial_number'] = sprintf(
            '1-%s|2-%s|3-%s',
            preg_replace('/[^A-Za-z0-9_-]/', '', $data['organization_name']) ?: 'SalePro',
            $data['solution_version'],
            $data['egs_uuid']
        );
        $data['status'] = 'configured';
        $data['country_code'] = 'SA';

        $data['is_active'] = $data['environment'] !== 'production' && ! ZatcaEgsUnit::query()
            ->where('warehouse_id', $data['warehouse_id'])
            ->where('is_active', true)
            ->exists();

        ZatcaEgsUnit::create($data);

        return back()->with('message', 'The EGS unit was configured successfully. Complete onboarding before activation.');
    }

    public function updateEgs(UpsertEgsUnitRequest $request, ZatcaEgsUnit $egs): RedirectResponse
    {
        $data = $request->validated();
        if ($data['environment'] !== $egs->environment) {
            return back()->with('not_permitted', 'An EGS environment cannot be overwritten. Use Prepare Simulation or Prepare Production so credentials and document history remain separate.');
        }
        $identityChanged = collect([
            'environment', 'invoice_types', 'egs_uuid', 'organization_name',
            'organization_unit_name', 'common_name', 'vat_number', 'seller_name',
            'seller_name_ar', 'crn', 'business_category', 'street',
            'building_number', 'additional_number', 'district', 'city', 'postal_code',
        ])
            ->contains(fn (string $field): bool => (string) $egs->{$field} !== (string) $data[$field]);

        if ($identityChanged && ($egs->isProductionReady() || filled($egs->production_certificate) || $egs->documents()->exists())) {
            return back()->with('not_permitted', 'Production EGS identity cannot be changed. Create or renew the ZATCA device credentials first.');
        }

        $data['egs_serial_number'] = sprintf(
            '1-%s|2-%s|3-%s',
            preg_replace('/[^A-Za-z0-9_-]/', '', $data['organization_name']) ?: 'SalePro',
            $data['solution_version'],
            $data['egs_uuid']
        );

        if ($identityChanged) {
            $data = array_merge($data, [
                'status' => 'configured',
                'csr' => null,
                'private_key' => null,
                'public_key' => null,
                'compliance_certificate' => null,
                'compliance_secret' => null,
                'compliance_request_id' => null,
                'compliance_checks' => null,
                'compliance_passed_at' => null,
                'production_certificate' => null,
                'production_secret' => null,
                'certificate_issued_at' => null,
                'certificate_expires_at' => null,
            ]);
        }

        $egs->update($data);

        return back()->with('message', 'The EGS configuration was updated successfully.');
    }

    public function activation(Request $request, ZatcaEgsUnit $egs): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.settings'), 403);
        $data = $request->validate(['activation_at' => ['required', 'date']]);
        $egs->update($data);

        return back()->with('message', 'The EGS activation time was updated.');
    }

    public function prepareEnvironment(Request $request, ZatcaEgsUnit $egs): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.settings'), 403);
        $data = $request->validate([
            'environment' => ['required', 'in:simulation,production'],
        ]);

        try {
            $prepared = $this->egsLifecycle->prepareNext($egs, $data['environment']);

            return redirect()
                ->route('zatca.ksa.settings', ['edit' => $prepared->id])
                ->with('message', ucfirst($prepared->environment).' EGS prepared. Review the legal identity, save it, and complete onboarding with a fresh OTP.');
        } catch (\Throwable $exception) {
            return back()->with('not_permitted', $exception->getMessage());
        }
    }

    public function makeActive(ZatcaEgsUnit $egs): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.settings'), 403);

        try {
            $this->egsLifecycle->activate($egs);

            return back()->with('message', ucfirst($egs->environment).' is now the active EGS for '.$egs->warehouse?->name.'.');
        } catch (\Throwable $exception) {
            return back()->with('not_permitted', $exception->getMessage());
        }
    }

    public function prepareBothInvoiceTypes(ZatcaEgsUnit $egs): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.settings'), 403);
        try {
            $draft = $this->egsLifecycle->prepareBothInvoiceTypes($egs);
            return redirect()->route('zatca.ksa.settings', ['edit' => $draft->id])
                ->with('message', 'B2B + B2C EGS draft prepared. The current EGS remains active. Review the draft and complete separate onboarding before selecting it.');
        } catch (\Throwable $exception) {
            return back()->with('not_permitted', $exception->getMessage());
        }
    }

    public function compliance(ComplianceCsidRequest $request, ZatcaEgsUnit $egs): RedirectResponse
    {
        if ($egs->isProductionReady()) {
            return back()->with('not_permitted', 'This EGS already has production credentials. Use a controlled certificate-renewal process instead of onboarding it again.');
        }

        try {
            $result = $this->engine->requestComplianceCsid($egs, $request->validated('otp'));
            $response = $result['response'];
            $keys = $result['key_material'];

            $egs->update([
                'csr' => $keys['csr'],
                'private_key' => $keys['private_key'],
                'public_key' => $keys['public_key'],
                'compliance_certificate' => $response['binarySecurityToken'] ?? null,
                'compliance_secret' => $response['secret'] ?? null,
                'compliance_request_id' => isset($response['requestID']) ? (string) $response['requestID'] : null,
                'compliance_checks' => null,
                'compliance_passed_at' => null,
                'status' => 'compliance_ready',
                'last_error' => null,
                'last_onboarded_at' => now(),
            ]);

            return back()->with('message', 'Compliance CSID received. Complete all ZATCA compliance checks before requesting production credentials.');
        } catch (\Throwable $exception) {
            report($exception);
            $message = ZatcaOnboardingErrorMessage::fromException($exception, $request->validated('otp'));
            $egs->update(['last_error' => $message]);

            return back()->with('not_permitted', 'ZATCA onboarding failed: '.$message);
        }
    }

    public function complianceChecks(ZatcaEgsUnit $egs): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.onboarding'), 403);

        if ($egs->isProductionReady()) {
            return back()->with('not_permitted', 'This EGS already has operational credentials. Its onboarding results cannot be overwritten by running sample checks again.');
        }

        try {
            $result = $this->engine->runComplianceChecks($egs);
            $failureMessage = $this->complianceFailureMessage($result['checks']);
            $egs->update([
                'compliance_checks' => $result['checks'],
                'compliance_passed_at' => $result['passed'] ? now() : null,
                'status' => $result['passed'] ? 'compliance_passed' : 'compliance_failed',
                'last_error' => $result['passed'] ? null : $failureMessage,
            ]);

            return $result['passed']
                ? back()->with('message', 'All required ZATCA compliance document checks passed for the EGS invoice types.')
                : back()->with('not_permitted', $failureMessage);
        } catch (\Throwable $exception) {
            report($exception);
            $egs->update(['last_error' => $exception->getMessage()]);

            return back()->with('not_permitted', 'Compliance checks failed: '.$exception->getMessage());
        }
    }

    public function production(ZatcaEgsUnit $egs): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.onboarding'), 403);

        if ($egs->isProductionReady()) {
            return back()->with('message', 'This EGS already has active production credentials.');
        }

        $reconcile = \Modules\ZatcaIntegrationKsa\Services\ZatcaComplianceRequirements::canReconcile((string) $egs->invoice_types, $egs->compliance_checks);
        if (! $reconcile && ($egs->compliance_passed_at === null
            || ! \Modules\ZatcaIntegrationKsa\Services\ZatcaComplianceRequirements::passed((string) $egs->invoice_types, $egs->compliance_checks))) {
            return back()->with('not_permitted', 'All required compliance document checks for this EGS invoice type must pass before requesting an operational CSID.');
        }

        try {
            $response = $this->engine->requestProductionCsid($egs);

            $egs->update([
                'compliance_checks' => $reconcile
                    ? \Modules\ZatcaIntegrationKsa\Services\ZatcaComplianceRequirements::confirmedByOperationalCsid((string) $egs->invoice_types, $egs->compliance_checks)
                    : $egs->compliance_checks,
                'compliance_passed_at' => $egs->compliance_passed_at ?? now(),
                'production_certificate' => $response['binarySecurityToken'] ?? null,
                'production_secret' => $response['secret'] ?? null,
                'status' => 'production_ready',
                'certificate_issued_at' => now(),
                'certificate_expires_at' => $response['_certificate_expires_at'] ?? null,
                'last_error' => null,
            ]);

            $nextStep = match ($egs->environment) {
                'sandbox' => 'Prepare the Simulation environment next.',
                'simulation' => 'Activate Simulation and collect accepted B2B/B2C transaction evidence.',
                'production' => 'Keep production safety-locked until Simulation evidence and final review are complete.',
                default => '',
            };

            return back()->with('message', ucfirst($egs->environment).' operational CSID received. '.$nextStep);
        } catch (\Throwable $exception) {
            report($exception);
            $egs->update(['last_error' => $exception->getMessage()]);

            return back()->with('not_permitted', 'Production CSID request failed: '.$exception->getMessage());
        }
    }

    public function renew(ComplianceCsidRequest $request, ZatcaEgsUnit $egs): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.onboarding'), 403);

        if (! $egs->isProductionReady()) {
            return back()->with('not_permitted', 'Only a ready EGS with an existing operational CSID can be renewed.');
        }
        if ($egs->documents()->whereIn('status', ['pending', 'signing', 'signed', 'submitting', 'retryable_failure'])->exists()) {
            return back()->with('not_permitted', 'Resolve all pending documents for this EGS before renewing its certificate.');
        }

        try {
            $result = $this->engine->renewProductionCsid($egs, $request->validated('otp'));
            $response = $result['response'];
            $keys = $result['key_material'];
            $egs->update([
                'csr' => $keys['csr'],
                'private_key' => $keys['private_key'],
                'public_key' => $keys['public_key'],
                'production_certificate' => $response['binarySecurityToken'] ?? null,
                'production_secret' => $response['secret'] ?? null,
                'compliance_request_id' => isset($response['requestID'])
                    ? (string) $response['requestID']
                    : $egs->compliance_request_id,
                'certificate_issued_at' => now(),
                'certificate_expires_at' => $response['_certificate_expires_at'] ?? null,
                'last_onboarded_at' => now(),
                'last_error' => null,
            ]);

            return back()->with('message', 'The EGS operational CSID was renewed successfully.');
        } catch (\Throwable $exception) {
            report($exception);
            $message = ZatcaOnboardingErrorMessage::fromException($exception, $request->validated('otp'));
            $egs->update(['last_error' => $message]);

            return back()->with('not_permitted', 'CSID renewal failed: '.$message);
        }
    }

    public function documents(): View
    {
        abort_unless(auth()->user()->can('zatca.documents'), 403);

        $documents = ZatcaDocument::with('egsUnit.warehouse')->latest()->paginate(25);

        return view('zatcaintegrationksa::documents', compact('documents'));
    }

    public function retry(ZatcaDocument $document): RedirectResponse
    {
        abort_unless(auth()->user()->can('zatca.retry'), 403);

        $document = $this->documents->retryDocument($document);
        if ($document->isAccepted()) {
            return back()->with('message', "{$document->invoice_number} was accepted by ZATCA.");
        }

        return back()->with('not_permitted', $document->last_error ?: 'The ZATCA submission was not accepted.');
    }

    public function xml(ZatcaDocument $document)
    {
        abort_unless(auth()->user()->can('zatca.documents'), 403);
        $xml = $document->cleared_xml ?: $document->signed_xml ?: $document->unsigned_xml;
        abort_if(blank($xml), 404, 'No XML has been generated for this document.');
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '-', $document->invoice_number).'.xml';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Render an accepted fiscal record only from its immutable XML/snapshot. */
    public function print(ZatcaDocument $document, ZatcaInvoicePresentation $presentation, Request $request): View
    {
        abort_unless(auth()->user()->can('zatca.documents'), 403);
        abort_unless($document->isAccepted(), 409, 'Only an accepted ZATCA fiscal document can be printed.');
        abort_unless($document->invoice_subtype === 'standard' ? $document->isCleared() : $document->isReported(),
            409, 'The fiscal acceptance status does not match this invoice subtype.');

        // Standard documents must use the authority-cleared XML, never a fallback.
        $xml = $document->invoice_subtype === 'standard' ? $document->cleared_xml : $document->signed_xml;
        abort_if(blank($xml), 404, 'No accepted fiscal XML is available for this document.');
        $snapshot = $document->snapshot;
        abort_unless(is_array($snapshot) && isset($snapshot['lines'], $snapshot['totals']), 404, 'The immutable fiscal snapshot is unavailable.');
        if (blank($document->qr_code)) {
            abort(409, 'The accepted fiscal document is missing its QR code.');
        }
        try {
            (new ZatcaQrIntegrity)->assertMatches($xml, $document->qr_code);
        } catch (\RuntimeException $exception) {
            abort(409, 'The accepted fiscal document QR does not match its XML.');
        }

        $paper = $request->validate(['paper' => ['sometimes', 'required', 'string', 'in:a4,80mm,58mm']])['paper'] ?? 'a4';

        try {
            $amounts = (new ZatcaFiscalPrintAmounts)->fromSnapshot($snapshot, $xml, $document->document_type);
        } catch (\InvalidArgumentException|\RuntimeException|\Corecave\Zatca\Exceptions\ValidationException $exception) {
            abort(409, 'Fiscal print validation failed: '.$exception->getMessage());
        }

        return view('zatcaintegrationksa::fiscal_document', [
            'document' => $document,
            'seller' => $presentation->fromXml($xml, $document->environment),
            'snapshot' => $snapshot,
            'paper' => $paper,
            'amounts' => $amounts,
        ]);
    }

    private function complianceFailureMessage(array $checks): string
    {
        $messages = collect($checks)
            ->where('passed', false)
            ->flatMap(fn (array $check): array => $check['errors'] ?? [])
            ->map(function (array $error): string {
                $code = trim((string) ($error['code'] ?? ''));
                $message = trim((string) ($error['message'] ?? ''));

                return trim(($code !== '' ? $code.': ' : '').$message);
            })
            ->filter()
            ->unique()
            ->take(3)
            ->implode(' | ');

        return $messages !== ''
            ? $messages
            : 'One or more ZATCA compliance document checks failed.';
    }
}
