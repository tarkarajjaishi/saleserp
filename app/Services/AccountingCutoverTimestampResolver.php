<?php

namespace App\Services;

use App\Models\AccountingConfig;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccountingCutoverTimestampResolver
{
    /**
     * Source tables whose highest ID is recorded when accounting is activated.
     * A table missing here (or missing from an older activation) uses the
     * date rule below.
     */
    public const WATERMARK_TABLES = [
        'sales', 'purchases', 'payments', 'expenses', 'incomes', 'returns',
        'return_purchases', 'deposits', 'payrolls', 'money_transfers',
        'adjustments', 'damage_stocks', 'sale_exchanges', 'gift_cards',
        'gift_card_recharges', 'customers', 'suppliers', 'accounts',
    ];

    /** Sources an administrator confirmed for posting during this request. */
    private static array $confirmedPostActivation = [];

    /**
     * Was this source already part of the business when accounting started?
     *
     * 1. Activations from 6.3.2 on record the highest ID of each source table.
     *    A source with a higher ID was entered after activation and is posted,
     *    even when it carries an earlier (backdated) date. Editing an old
     *    source never changes its ID, so it never moves into the ledger.
     * 2. Older activations have no recorded IDs and keep the date rule. For a
     *    new-business activation, a source that already has journal history is
     *    in the ledger, so it is treated as posted rather than pre-activation;
     *    sources with no journals stay out of the ledger.
     * 3. Installations activated before the precise cutover existed keep their
     *    historical start-date boundary.
     */
    public function isPreActivationSource(Model $model, AccountingConfig $config): bool
    {
        if ($this->isConfirmedPostActivation($model)) {
            return false;
        }

        $watermark = $this->watermarkFor($model, $config);
        if ($watermark !== null) {
            return (int) $model->getKey() <= $watermark;
        }

        if (!$model->created_at) {
            return false;
        }

        if (!$config->cutover_at) {
            return (bool) ($config->start_date && Carbon::parse($model->created_at)->toDateString() < $config->start_date);
        }

        $sourceTimestamp = $this->resolve($model);
        if (!$sourceTimestamp || !$sourceTimestamp->lt($config->cutover_at)) {
            return false;
        }

        if ($config->activation_mode === 'new_business' && !$config->opening_journal_entry_id && $this->hasJournalHistory($model)) {
            return false;
        }

        return true;
    }

    /**
     * Highest ID per watermark table, read at the moment of activation.
     */
    public function captureWatermarks(): array
    {
        $watermarks = [];
        foreach (self::WATERMARK_TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'id')) {
                $watermarks[$table] = (int) (DB::table($table)->max('id') ?? 0);
            }
        }

        return $watermarks;
    }

    /**
     * Let an administrator post a backdated source that the date rule would
     * keep out of the ledger. Applies only to the current request; once the
     * source has journal history, rule 2 keeps treating it as posted.
     */
    public static function confirmPostActivation(Model $model): void
    {
        self::$confirmedPostActivation[$model->getTable()][(int) $model->getKey()] = true;
    }

    public static function forgetConfirmedPostActivation(): void
    {
        self::$confirmedPostActivation = [];
    }

    public function hasJournalHistory(Model $model): bool
    {
        $class = get_class($model);
        $sourceTypes = array_unique([$class, class_basename($class), '\\' . ltrim($class, '\\')]);

        return JournalEntry::whereIn('source_type', $sourceTypes)
            ->where('source_id', $model->getKey())
            ->exists();
    }

    public function resolve(Model $model): ?Carbon
    {
        if (!$model->created_at) {
            return null;
        }

        $createdAt = Carbon::parse($model->created_at);
        if (!$createdAt->isStartOfDay() || !$model->updated_at) {
            return $createdAt;
        }

        $persistedAt = Carbon::parse($model->updated_at);
        if ($persistedAt->isSameDay($createdAt) && $persistedAt->gt($createdAt)) {
            return $persistedAt;
        }

        return $createdAt;
    }

    private function watermarkFor(Model $model, AccountingConfig $config): ?int
    {
        $watermarks = $config->cutover_source_ids;
        if (!is_array($watermarks) || !array_key_exists($model->getTable(), $watermarks)) {
            return null;
        }

        return (int) $watermarks[$model->getTable()];
    }

    private function isConfirmedPostActivation(Model $model): bool
    {
        return isset(self::$confirmedPostActivation[$model->getTable()][(int) $model->getKey()]);
    }
}
