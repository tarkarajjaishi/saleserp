<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Exceptions\SaleValidationException;
use App\Models\Tax;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Always tenant-database scoped. A missing mapping is never an implicit 15%. */
class ZatcaChargeTaxSettings
{
    public function installed(): bool { return DB::getSchemaBuilder()->hasTable('zatca_charge_tax_settings'); }

    public function selections(): array
    {
        return $this->installed() ? DB::table('zatca_charge_tax_settings')->pluck('tax_id', 'source')->all() : [];
    }

    public function save(array $selections, int $userId): void
    {
        if (!$this->installed()) { throw ValidationException::withMessages(['charges' => 'Install the ZATCA charge-tax migration first.']); }
        DB::transaction(function () use ($selections, $userId) {
            foreach (ZatcaChargePricingPlan::LABELS as $source => $label) {
                if (!array_key_exists($source, $selections)) { continue; }
                $id = $selections[$source];
                if ($id !== null) {
                    $tax = Tax::query()->whereKey($id)->lockForUpdate()->first();
                    if ($this->standardRate($tax) === null) {
                        throw ValidationException::withMessages([$source => 'Choose an active, explicitly applicable standard VAT rate for '.$label.'.']);
                    }
                }
                DB::table('zatca_charge_tax_settings')->upsert([
                    ['source' => $source, 'tax_id' => $id, 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()],
                ], ['source'], ['tax_id', 'updated_by', 'updated_at']);
            }
        });
    }

    public function resolve(array $data): array
    {
        $math = new ZatcaInvoiceArithmetic;
        $charges = [];
        foreach (ZatcaChargePricingPlan::LABELS as $source => $label) {
            $gross = $math->decimal($data[$source] ?? 0);
            if ($gross === '0.00') { continue; }
            if (!config('zatcaintegrationksa.adjusted_charges_enabled', false)) {
                throw new SaleValidationException('Fiscal charge checkout is awaiting release verification. No sale has been saved.', $source);
            }
            if (DB::transactionLevel() < 1 || !$this->installed()) {
                throw new SaleValidationException('Install charge-tax settings and use the fiscal sale transaction.', $source);
            }
            $setting = DB::table('zatca_charge_tax_settings')->where('source', $source)->lockForUpdate()->first();
            $tax = $setting?->tax_id ? Tax::query()->whereKey($setting->tax_id)->lockForUpdate()->first() : null;
            $rate = $this->standardRate($tax);
            if ($rate === null) {
                throw new SaleValidationException('Configure an explicit standard-rated VAT mapping for '.$label.' in ZATCA settings.', $source);
            }
            $charges[$source] = ['gross_amount' => $gross, 'vat_category' => 'S', 'vat_rate' => $rate];
        }
        return $charges;
    }

    private function standardRate(?Tax $tax): ?string
    {
        if (!$tax?->is_active) { return null; }
        try {
            $rate = (new ZatcaInvoiceArithmetic)->decimal($tax->rate);
            return bccomp($rate, '0', 2) > 0 && bccomp($rate, '100', 2) <= 0 ? $rate : null;
        } catch (InvalidArgumentException) { return null; }
    }
}
