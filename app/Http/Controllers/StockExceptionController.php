<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Services\Dashboard\StockExceptionService;
use App\Services\WarehouseAccessService;
use Illuminate\Http\Request;

class StockExceptionController extends Controller
{
    public const PERMISSIONS = [
        'low_stock' => 'product-qty-alert',
        'oversold' => 'warehouse-stock-report',
        'expiry' => 'product-expiry-report',
    ];

    public function __construct(
        private WarehouseAccessService $warehouses,
        private StockExceptionService $exceptions
    ) {
    }

    public function index(Request $request)
    {
        $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'min:0'],
            'type' => ['nullable', 'in:low_stock,oversold,expiry'],
            'search' => ['nullable', 'string', 'max:80'],
        ]);

        $allowed = $this->allowedTypes();
        abort_if($allowed === [], 403);
        $warehouseId = $this->warehouseId($request);
        $type = (string) $request->query('type', $allowed[0]);
        abort_unless(in_array($type, $allowed, true), 403);
        $search = trim((string) $request->query('search', ''));
        $rows = $this->exceptions->query($type, $warehouseId, $search)
            ->paginate(25)->withQueryString();
        $restricted = $this->warehouses->isRestricted();
        $list = $restricted
            ? Warehouse::whereKey($warehouseId)->get(['id', 'name'])
            : Warehouse::withoutGlobalScope('authorized_warehouse')->where('is_active', 1)->orderBy('name')->get(['id', 'name']);

        return view('backend.report.stock_exceptions', [
            'allowedTypes' => $allowed,
            'type' => $type,
            'rows' => $rows,
            'warehouses' => $list,
            'warehouseId' => $warehouseId,
            'restricted' => $restricted,
            'search' => $search,
        ]);
    }

    public function summary(Request $request)
    {
        $request->validate(['warehouse_id' => ['nullable', 'integer', 'min:0']]);
        $allowed = $this->allowedTypes();
        abort_if($allowed === [], 403);
        $warehouseId = $this->warehouseId($request);

        return response()->json([
            'warehouse_id' => $warehouseId,
            'counts' => $this->exceptions->summary($warehouseId, $allowed),
            'as_of' => now()->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function allowedTypes(): array
    {
        return array_keys(array_filter(
            self::PERMISSIONS,
            static fn ($permission) => auth()->user()?->can($permission)
        ));
    }

    private function warehouseId(Request $request): ?int
    {
        $classification = $this->warehouses->classification();
        abort_if(
            (int) auth()->user()?->role_id === 5
                || $classification === WarehouseAccessService::PORTAL_IDENTITY
                || $classification === WarehouseAccessService::INVALID_OPERATIONAL,
            403
        );

        $requested = (int) $request->query('warehouse_id', 0);
        if ($this->warehouses->isRestricted()) {
            $assigned = $this->warehouses->warehouseId();
            abort_unless($assigned, 403, 'An active warehouse assignment is required.');
            abort_if($requested && $requested !== $assigned, 403, 'Warehouse access denied.');

            return $assigned;
        }

        if ($requested) {
            abort_unless(
                Warehouse::withoutGlobalScope('authorized_warehouse')
                    ->whereKey($requested)->where('is_active', 1)->exists(),
                404
            );
            $this->warehouses->authorizeWarehouse($requested);

            return $requested;
        }

        return null;
    }
}
