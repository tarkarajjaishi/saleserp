<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use App\Models\Tax;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Configuration only until all fiscal category consumers are connected. */
class ZatcaTaxCategorySettings
{
    public function installed(): bool { return DB::getSchemaBuilder()->hasTable('zatca_tax_category_mappings'); }

    public function selections(): array
    {
        return $this->installed() ? DB::table('zatca_tax_category_mappings')->get()->keyBy('tax_id')->all() : [];
    }

    public function save(int $taxId, array $input, int $userId): void
    {
        if (!$this->installed()) { $this->invalid('Install the ZATCA tax-category mapping migration in this database first.'); }
        DB::transaction(function () use ($taxId, $input, $userId) {
            $tax = Tax::query()->whereKey($taxId)->lockForUpdate()->first();
            if (!$tax?->is_active) { $this->invalid('Select an active tax from this database.'); }
            try { $definition = (new ZatcaTaxCategory)->normalize($input, $tax->rate); }
            catch (InvalidArgumentException $error) { $this->invalid($error->getMessage()); }
            unset($definition['rate']);
            DB::table('zatca_tax_category_mappings')->upsert([
                $definition + ['tax_id' => $taxId, 'updated_by' => $userId, 'created_at' => now(), 'updated_at' => now()],
            ], ['tax_id'], ['category', 'reason_code', 'reason_text', 'updated_by', 'updated_at']);
        });
    }

    /** Caller must freeze the result in its transaction; never use on old invoices. */
    public function resolve(int $taxId, ?ConnectionInterface $connection = null): array
    {
        $connection ??= DB::connection();
        if ($connection->transactionLevel() < 1 || !$connection->getSchemaBuilder()->hasTable('zatca_tax_category_mappings')) {
            $this->invalid('Tax-category resolution requires the source database transaction and installed mappings.');
        }
        $tax = $connection->table('taxes')->where('id', $taxId)->lockForUpdate()->first();
        $mapping = $connection->table('zatca_tax_category_mappings')->where('tax_id', $taxId)->lockForUpdate()->first();
        if (!$tax?->is_active || !$mapping) { $this->invalid('Configure an explicit fiscal category for this active tax.'); }
        try {
            return (new ZatcaTaxCategory)->normalize(['category' => $mapping->category,
                'reason_code' => $mapping->reason_code, 'reason_text' => $mapping->reason_text], $tax->rate);
        } catch (InvalidArgumentException $error) { $this->invalid($error->getMessage()); }
    }

    private function invalid(string $message): never { throw ValidationException::withMessages(['tax_category' => $message]); }
}
