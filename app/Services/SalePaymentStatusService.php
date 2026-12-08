<?php

namespace App\Services;

final class SalePaymentStatusService
{
    public const PENDING = 1;
    public const DUE = 2;
    public const PARTIAL = 3;
    public const PAID = 4;

    private const EPSILON = 0.001;

    /**
     * Payment status is financial state owned by the server, never by the client.
     */
    public function derive(
        float $grandTotal,
        float $paidAmount,
        int $saleStatus = 1,
        bool $approvalPending = false
    ): int {
        if ($approvalPending || $saleStatus === 3) {
            return self::PENDING;
        }

        $balance = $grandTotal - $paidAmount;
        if ($balance <= self::EPSILON) {
            return self::PAID;
        }

        if ($paidAmount <= self::EPSILON) {
            return self::DUE;
        }

        return self::PARTIAL;
    }
}
