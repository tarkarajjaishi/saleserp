<?php

namespace App\Console\Commands;

use App\Services\Payment\MpesaOperatorRecoveryService;
use Illuminate\Console\Command;

class ResolveMpesaAttempt extends Command
{
    protected $signature = 'mpesa:resolve
        {checkout : Exact CheckoutRequestID}
        {action : attach, refund-required, or refunded}
        {--sale= : Existing unpaid Sale ID for attach}
        {--operator= : User ID performing the reviewed action}
        {--note= : Required audit note}
        {--refund-reference= : Provider reference proving a completed refund}';

    protected $description = 'Resolve confirmed M-Pesa funds without re-charging or replaying sale stock effects.';

    public function handle(MpesaOperatorRecoveryService $recovery): int
    {
        $checkout = (string) $this->argument('checkout');
        $action = (string) $this->argument('action');
        $operator = (int) $this->option('operator');
        $note = trim((string) $this->option('note'));
        if ($operator < 1 || $note === '') {
            $this->error('--operator and --note are required for an auditable recovery.');
            return self::INVALID;
        }

        try {
            $attempt = match ($action) {
                'attach' => $recovery->attach($checkout, (int) $this->option('sale'), $operator, $note),
                'refund-required' => $recovery->requireRefund($checkout, $operator, $note),
                'refunded' => $recovery->recordRefund(
                    $checkout,
                    $operator,
                    $note,
                    (string) $this->option('refund-reference')
                ),
                default => throw new \InvalidArgumentException('Action must be attach, refund-required, or refunded.'),
            };
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        $this->info(sprintf(
            'M-Pesa %s is now %s (%s).',
            $attempt->checkout_request_id,
            $attempt->status,
            $attempt->resolution_state
        ));
        return self::SUCCESS;
    }
}
