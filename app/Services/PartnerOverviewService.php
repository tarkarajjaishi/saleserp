<?php

namespace App\Services;

use App\Models\{Purchase, ReturnPurchase, Returns, Sale};

/** Presentation data only: balances remain owned by the existing domain services. */
class PartnerOverviewService
{
    public function __construct(private WarehouseAccessService $warehouses) {}

    public function forPartner(string $kind, int $id): array
    {
        abort_unless(in_array($kind, ['customer', 'supplier'], true), 404);
        abort_if($this->warehouses->isPortalIdentity(), 403);
        $scope = $this->warehouses->isRestricted()
            ? array_filter([$this->warehouses->warehouseId()]) : null;
        $customer = $kind === 'customer';
        $transactions = $customer ? Sale::where('customer_id', $id) : Purchase::where('supplier_id', $id);
        $returns = $customer ? Returns::where('customer_id', $id) : ReturnPurchase::where('supplier_id', $id);
        $transactions->whereNull('deleted_at');
        return [
            'balance_due' => $customer
                ? app(ReceivableReconciliationService::class)->operationalBalance($id, null, $scope)
                : app(SupplierDuePaymentService::class)->dueForSupplier($id, $scope),
            'transaction_count' => $transactions->count(),
            'return_count' => $returns->count(),
            'last_activity' => $transactions->max('created_at'),
            'warehouse_restricted' => $scope !== null,
        ];
    }
}
