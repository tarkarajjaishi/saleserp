<?php

namespace App\Console\Commands;

use App\Models\AccountingConfig;
use App\Models\AccountingPeriod;
use App\Services\AccountingCutoverTimestampResolver;
use App\Services\AccountingResult;
use App\Services\AccountingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * One-time repair for new-business accounting activations made before 6.3.2.
 *
 * Those activations have no record of which sources existed at activation, so
 * a source dated before the cutover is kept out of the ledger even when it was
 * entered (backdated) after activation. This command lists such sources and
 * posts only the IDs an administrator confirms. Activations from 6.3.2 on post
 * backdated entries automatically and need no repair.
 */
class AccountingPostBackdatedCommand extends Command
{
    protected $signature = 'accounting:post-backdated
        {--type= : sales, purchases, expenses, incomes, payments, returns, return_purchases, deposits, payrolls or money_transfers}
        {--ids= : Comma-separated IDs to post. Without it, only a list is shown}
        {--post : Post the given IDs. Without it, nothing is written (dry run)}
        {--with-payments : With --type=sales or purchases, also post their payments}
        {--all-dates : List every unposted pre-cutover source, not only those edited after activation}';

    protected $description = 'List or post backdated sources entered after a new-business accounting activation';

    private const TYPES = [
        'sales' => [\App\Models\Sale::class, 'recordSale'],
        'purchases' => [\App\Models\Purchase::class, 'recordPurchase'],
        'expenses' => [\App\Models\Expense::class, 'recordExpense'],
        'incomes' => [\App\Models\Income::class, 'recordIncome'],
        'payments' => [\App\Models\Payment::class, 'recordPayment'],
        'returns' => [\App\Models\Returns::class, 'recordSaleReturn'],
        'return_purchases' => [\App\Models\ReturnPurchase::class, 'recordPurchaseReturn'],
        'deposits' => [\App\Models\Deposit::class, 'recordDeposit'],
        'payrolls' => [\App\Models\Payroll::class, 'recordPayroll'],
        'money_transfers' => [\App\Models\MoneyTransfer::class, 'recordMoneyTransfer'],
    ];

    public function handle(AccountingService $accounting, AccountingCutoverTimestampResolver $resolver): int
    {
        $config = AccountingConfig::find(1);
        if (!$config?->enabled || $config->status !== 'active' || !$config->cutover_at) {
            $this->error('Accounting is not active, so there is nothing to repair.');
            return self::FAILURE;
        }
        if ($config->activation_mode !== 'new_business' || $config->opening_journal_entry_id) {
            $this->error('This repair is only for new-business activations. Existing-business activations carry pre-cutover records in the opening balance; correct those with a post-cutover adjustment.');
            return self::FAILURE;
        }

        $types = $this->option('type') ? [$this->option('type')] : array_keys(self::TYPES);
        foreach ($types as $type) {
            if (!isset(self::TYPES[$type])) {
                $this->error("Unknown type: {$type}. Use one of: ".implode(', ', array_keys(self::TYPES)).'.');
                return self::FAILURE;
            }
        }

        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('ids')))));
        if ($ids && count($types) !== 1) {
            $this->error('Use --ids together with a single --type.');
            return self::FAILURE;
        }

        $this->line('Accounting cutover: '.$config->cutover_at->toDateTimeString().'.');
        if (!$ids) {
            foreach ($types as $type) {
                $this->listCandidates($type, $config, $resolver);
            }
            $this->line('Nothing was written. To post, run again with --type, --ids and --post.');
            return self::SUCCESS;
        }

        [$class] = self::TYPES[$types[0]];
        $models = $class::whereIn('id', $ids)->get()->keyBy('id');
        $rows = [];
        $failed = false;
        foreach ($ids as $id) {
            $model = $models->get($id);
            $status = $this->postOne($types[0], $model, $id, $config, $resolver, $accounting);
            $rows[] = [$types[0], $id, $status];
            $failed = $failed || str_starts_with($status, 'Failed');

            if ($model && $this->option('with-payments') && in_array($types[0], ['sales', 'purchases'], true)) {
                $column = $types[0] === 'sales' ? 'sale_id' : 'purchase_id';
                foreach (\App\Models\Payment::where($column, $id)->orderBy('id')->get() as $payment) {
                    $status = $this->postOne('payments', $payment, (int) $payment->id, $config, $resolver, $accounting);
                    $rows[] = ['payments', $payment->id, $status];
                    $failed = $failed || str_starts_with($status, 'Failed');
                }
            }
        }

        AccountingCutoverTimestampResolver::forgetConfirmedPostActivation();
        $this->table(['Type', 'ID', 'Result'], $rows);
        if (!$this->option('post')) {
            $this->line('Dry run: nothing was written. Add --post to post the records marked "Would post".');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function listCandidates(string $type, AccountingConfig $config, AccountingCutoverTimestampResolver $resolver): void
    {
        [$class] = self::TYPES[$type];
        $query = $class::query()->where('created_at', '<', $config->cutover_at)->orderBy('id');
        if (!$this->option('all-dates')) {
            $query->where('updated_at', '>=', $config->cutover_at);
        }

        $rows = [];
        foreach ($query->limit(500)->get() as $model) {
            if (!$resolver->isPreActivationSource($model, $config)) {
                continue;
            }
            $rows[] = [
                $model->id,
                $model->reference_no ?? $model->payment_reference ?? '',
                Carbon::parse($model->created_at)->toDateString(),
                $model->updated_at ? Carbon::parse($model->updated_at)->toDateTimeString() : '',
                $model->grand_total ?? $model->amount ?? $model->net_salary ?? '',
            ];
        }

        $this->info(ucfirst(str_replace('_', ' ', $type)).': '.count($rows).' unposted before the cutover'.($this->option('all-dates') ? '' : ' and edited after activation').'.');
        if ($rows) {
            $this->table(['ID', 'Reference', 'Date', 'Last edited', 'Amount'], $rows);
        }
    }

    private function postOne(string $type, ?Model $model, int $id, AccountingConfig $config, AccountingCutoverTimestampResolver $resolver, AccountingService $accounting): string
    {
        if (!$model) {
            return 'Not found';
        }
        if ($resolver->hasJournalHistory($model)) {
            return 'Already in the ledger';
        }
        if (!$resolver->isPreActivationSource($model, $config)) {
            return 'Not held back by the cutover; post it from its own screen';
        }

        $date = Carbon::parse($model->created_at)->toDateString();
        if (AccountingPeriod::where('is_closed', true)->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists()) {
            return "Skipped: {$date} is in a closed accounting period";
        }
        if (!$this->option('post')) {
            return 'Would post';
        }

        [, $method] = self::TYPES[$type];
        AccountingCutoverTimestampResolver::confirmPostActivation($model);
        try {
            /** @var AccountingResult $result */
            $result = $accounting->{$method}($model);
        } catch (\Throwable $error) {
            return 'Failed: '.$error->getMessage();
        }

        if ($result->isPosted()) {
            return 'Posted';
        }

        return 'Failed: '.($result->getMessage() ?: $result->sourceStatus());
    }
}
