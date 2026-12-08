<?php

namespace Modules\Restaurant\Services;

use App\Models\Sale;
use App\Models\Table;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Entities\Reservations;

final class RestaurantTableTransferService
{
    public function transfer(int $saleId, int $expectedSourceTableId, int $destinationTableId, User $actor): array
    {
        return DB::transaction(function () use ($saleId, $expectedSourceTableId, $destinationTableId, $actor) {
            $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
            app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $sale->warehouse_id, $actor);
            abort_unless($actor->can('sales-edit') || (int) $actor->role_id <= 2, 403);
            abort_unless($sale->pos_workflow === 'restaurant', 404);
            if ((int) $sale->sale_status === 1) {
                throw ValidationException::withMessages(['sale_id' => 'Completed restaurant orders cannot be transferred.']);
            }
            if (!in_array((int) $sale->sale_status, TableOccupancyService::ACTIVE_OCCUPANCY_STATUSES, true) || !$sale->table_id) {
                throw ValidationException::withMessages(['sale_id' => 'Only an active dine-in order can be transferred.']);
            }
            if ((int) $sale->table_id !== $expectedSourceTableId) {
                throw ValidationException::withMessages(['from_table_id' => 'The order moved after this floor view was loaded. Refresh before transferring again.']);
            }
            if ((int) ($actor->service_staff ?? 0) === 1 && (int) $sale->waiter_id !== (int) $actor->id) abort(403);
            if ((int) $sale->table_id === $destinationTableId) {
                throw ValidationException::withMessages(['table_id' => 'Choose a different destination table.']);
            }

            $tableIds = [(int) $sale->table_id, $destinationTableId];
            sort($tableIds);
            $tables = Table::whereIn('id', $tableIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $tables->get((int) $sale->table_id);
            $destination = $tables->get($destinationTableId);
            if (!$source || !$destination) {
                throw ValidationException::withMessages(['table_id' => 'The source or destination table no longer exists.']);
            }
            $error = TableOccupancyService::validateTableAvailability($destinationTableId, (int) $sale->warehouse_id, (int) $sale->id);
            if ($error) throw ValidationException::withMessages(['table_id' => $error]);

            if (Reservations::where('table_id', $destinationTableId)->where('date', now()->format('d-m-Y'))->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['table_id' => 'The destination table is reserved today and cannot be transferred into automatically.']);
            }

            $fromId = (int) $sale->table_id;
            $sale->table_id = $destinationTableId;
            $sale->save();
            $auditId = DB::table('restaurant_table_transfers')->insertGetId([
                'sale_id' => $sale->id, 'from_table_id' => $fromId, 'to_table_id' => $destinationTableId,
                'transferred_by' => $actor->id, 'transferred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return [
                'audit_id' => (int) $auditId, 'sale_id' => (int) $sale->id,
                'from_table_id' => $fromId, 'from_table' => $source->name,
                'to_table_id' => $destinationTableId, 'to_table' => $destination->name,
                'transferred_at' => now()->toIso8601String(),
            ];
        }, 3);
    }
}
