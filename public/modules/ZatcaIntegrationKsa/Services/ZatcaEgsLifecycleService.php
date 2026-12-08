<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaDocument;
use Modules\ZatcaIntegrationKsa\Entities\ZatcaEgsUnit;
use RuntimeException;

class ZatcaEgsLifecycleService
{
    public function prepareBothInvoiceTypes(ZatcaEgsUnit $source): ZatcaEgsUnit
    {
        if (! $source->getConnection()->getSchemaBuilder()->hasColumn('zatca_egs_units', 'replaces_egs_unit_id')) {
            throw new RuntimeException('Install the EGS replacement migration before preparing B2B and B2C credentials.');
        }
        return DB::transaction(function () use ($source): ZatcaEgsUnit {
            $units = ZatcaEgsUnit::query()->where('warehouse_id', $source->warehouse_id)->orderBy('id')->lockForUpdate()->get();
            $stored = $units->firstWhere('id', $source->id);
            if (! $stored || ! $stored->isProductionReady()) {
                throw new RuntimeException('The original EGS must have ready operational credentials before preparing its replacement.');
            }
            $existing = $units->firstWhere('replaces_egs_unit_id', $stored->id);
            if ($existing) { return $existing; }
            // No authority call and no update of the active/source EGS occurs here.
            return ZatcaEgsUnit::query()->create((new ZatcaEgsReplacementDraft)->forBothInvoiceTypes($stored->getAttributes()));
        }, 3);
    }

    private const NEXT_ENVIRONMENT = [
        'sandbox' => 'simulation',
        'simulation' => 'production',
    ];

    public function prepareNext(ZatcaEgsUnit $source, string $targetEnvironment): ZatcaEgsUnit
    {
        if ((self::NEXT_ENVIRONMENT[$source->environment] ?? null) !== $targetEnvironment) {
            throw new RuntimeException('EGS environments must progress from Sandbox to Simulation and then to Production.');
        }
        if (! $source->isProductionReady()) {
            throw new RuntimeException('Complete onboarding in the current environment before preparing the next environment.');
        }

        return DB::transaction(function () use ($source, $targetEnvironment): ZatcaEgsUnit {
            ZatcaEgsUnit::query()
                ->where('warehouse_id', $source->warehouse_id)
                ->lockForUpdate()
                ->get();

            $existing = ZatcaEgsUnit::query()
                ->where('warehouse_id', $source->warehouse_id)
                ->where('environment', $targetEnvironment)
                ->orderByDesc('id')
                ->first();
            if ($existing) {
                if ($existing->invoice_types !== $source->invoice_types) {
                    throw new RuntimeException('The existing target EGS supports different invoice types. Prepare B2B + B2C on that EGS without overwriting its credentials.');
                }
                return $existing;
            }

            $uuid = (string) Str::uuid();
            $data = collect($source->getAttributes())->only([
                'warehouse_id', 'invoice_types', 'solution_version',
                'organization_name', 'organization_unit_name', 'common_name',
                'vat_number', 'seller_name', 'seller_name_ar', 'crn',
                'business_category', 'street', 'building_number',
                'additional_number', 'district', 'city', 'postal_code',
                'country_code',
            ])->all();

            return ZatcaEgsUnit::query()->create(array_merge($data, [
                'environment' => $targetEnvironment,
                'status' => 'configured',
                'is_active' => false,
                'retired_at' => null,
                'egs_uuid' => $uuid,
                'egs_serial_number' => sprintf(
                    '1-%s|2-%s|3-%s',
                    preg_replace('/[^A-Za-z0-9_-]/', '', $source->organization_name) ?: 'SalePro',
                    $source->solution_version,
                    $uuid
                ),
                'current_icv' => 0,
                'previous_invoice_hash' => null,
                'activation_at' => null,
            ]));
        }, 3);
    }

    public function activate(ZatcaEgsUnit $egs): void
    {
        if (! $egs->isProductionReady()) {
            throw new RuntimeException('The EGS must have an active operational CSID before it can be selected.');
        }
        if ($egs->activation_at === null || $egs->activation_at->isFuture()) {
            throw new RuntimeException('Set an activation time in the past before selecting this EGS.');
        }
        if ($egs->environment === 'production') {
            if (! config('zatcaintegrationksa.production_enabled', false)) {
                throw new RuntimeException('Production remains safety-locked. Complete Simulation evidence and enable ZATCA_PRODUCTION_ENABLED on the server.');
            }

            $missing = $this->missingSimulationEvidence($egs);
            if ($missing !== []) {
                throw new RuntimeException('Production activation requires accepted Simulation evidence for: '.implode(', ', $missing).'.');
            }
        }

        DB::transaction(function () use ($egs): void {
            $units = ZatcaEgsUnit::query()
                ->where('warehouse_id', $egs->warehouse_id)
                ->lockForUpdate()
                ->get();

            foreach ($units as $unit) {
                if ($unit->is($egs)) {
                    $unit->update(['is_active' => true, 'retired_at' => null]);
                } elseif ($unit->is_active) {
                    $unit->update(['is_active' => false, 'retired_at' => now()]);
                }
            }
        }, 3);
    }

    public function missingSimulationEvidence(ZatcaEgsUnit $target): array
    {
        $simulationIds = ZatcaEgsUnit::query()
            ->where('warehouse_id', $target->warehouse_id)
            ->where('environment', 'simulation')
            ->where('status', 'production_ready')
            ->whereNotNull('compliance_passed_at')
            ->pluck('id');

        if ($simulationIds->isEmpty()) {
            return ['a fully onboarded Simulation EGS'];
        }

        $requiredSubtypes = match ($target->invoice_types) {
            '1000' => ['standard'],
            '0100' => ['simplified'],
            default => ['standard', 'simplified'],
        };

        $missing = [];
        foreach ($requiredSubtypes as $subtype) {
            $acceptedStatuses = $subtype === 'standard'
                ? ['cleared', 'accepted_with_warnings']
                : ['reported', 'accepted_with_warnings'];
            $exists = ZatcaDocument::query()
                ->whereIn('egs_unit_id', $simulationIds)
                ->where('environment', 'simulation')
                ->where('invoice_subtype', $subtype)
                ->whereIn('status', $acceptedStatuses)
                ->exists();
            if (! $exists) {
                $missing[] = $subtype === 'standard'
                    ? 'a cleared Standard/B2B invoice'
                    : 'a reported Simplified/B2C invoice';
            }
        }

        return $missing;
    }
}
