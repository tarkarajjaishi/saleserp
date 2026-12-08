<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Applies the General Setting "staff access" rule (own / warehouse / all) to a
 * single sale. Lists already filter by this rule; every action that opens,
 * changes, pays, voids or deletes one sale must apply it too.
 */
class SaleAccessService
{
    public function canAccessSale(Sale $sale, ?User $user = null): bool
    {
        $user ??= Auth::user();
        if (!$user || (int) $user->role_id <= 2) {
            return (bool) $user;
        }

        return match ((string) config('staff_access')) {
            'own' => (int) $sale->user_id === (int) $user->id,
            'warehouse' => !$user->warehouse_id || (int) $sale->warehouse_id === (int) $user->warehouse_id,
            default => true,
        };
    }

    /** Aborts with 403 when the current user may not act on the sale. Unknown ids pass through to the controller's own 404. */
    public function authorizeSaleIds(array $saleIds): void
    {
        $ids = array_values(array_filter(array_map('intval', $saleIds)));
        if (!$ids) {
            return;
        }

        $sales = Sale::withoutGlobalScopes()->withTrashed()->whereIn('id', $ids)->get(['id', 'user_id', 'warehouse_id']);
        foreach ($sales as $sale) {
            abort_unless($this->canAccessSale($sale), 403, __('db.Sorry! You are not allowed to access this module'));
        }
    }

    public function authorizePaymentIds(array $paymentIds): void
    {
        $ids = array_values(array_filter(array_map('intval', $paymentIds)));
        if (!$ids) {
            return;
        }

        $this->authorizeSaleIds(Payment::whereIn('id', $ids)->whereNotNull('sale_id')->pluck('sale_id')->all());
    }
}
