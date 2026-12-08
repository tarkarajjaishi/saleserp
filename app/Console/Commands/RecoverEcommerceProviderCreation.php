<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Ecommerce\Services\StorefrontPaymentService;

class RecoverEcommerceProviderCreation extends Command
{
    protected $signature = 'ecommerce-payment:recover-create
        {attempt : Exact ecommerce payment attempt UUID}
        {action : resume or abandon}
        {--provider-reference= : Provider order/reference from the merchant dashboard}
        {--redirect-url= : Original hosted-checkout URL from the provider}
        {--note= : Required operator audit note}
        {--provider-confirmed-absent : Required before abandoning a reservation}';

    protected $description = 'Recover an uncertain OPay/Paymob checkout creation without issuing a duplicate provider create.';

    public function handle(StorefrontPaymentService $payments): int
    {
        $attempt = (string) $this->argument('attempt');
        $action = (string) $this->argument('action');
        $note = trim((string) $this->option('note'));
        if ($note === '') {
            $this->error('--note is required.');
            return self::INVALID;
        }
        try {
            $result = match ($action) {
                'resume' => $payments->recoverProviderCreation(
                    $attempt,
                    (string) $this->option('provider-reference'),
                    (string) $this->option('redirect-url'),
                    $note
                ),
                'abandon' => $this->option('provider-confirmed-absent')
                    ? $payments->abandonProviderCreation($attempt, $note)
                    : throw new \InvalidArgumentException('Abandon requires --provider-confirmed-absent after dashboard/API reconciliation.'),
                default => throw new \InvalidArgumentException('Action must be resume or abandon.'),
            };
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
        $this->info(sprintf('%s is now %s (%s).', $result->public_id, $result->state, $result->creation_state));
        return self::SUCCESS;
    }
}
