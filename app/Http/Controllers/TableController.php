<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Table;
use App\Models\Warehouse;
use App\Models\GeneralSetting;
use Illuminate\Support\Facades\Schema;
use DB;

class TableController extends Controller
{
    use \App\Traits\CacheForget;

    private function restaurantModuleAvailable(): bool
    {
        return is_dir(base_path('Modules/Restaurant')) && Schema::hasTable('floors');
    }

    public function index()
    {
        if ($this->restaurantModuleAvailable()) {
            $tableQuery = Table::where('tables.is_active', true)->join('floors', 'tables.floor_id', '=', 'floors.id')->select('tables.*');
            app(\App\Services\WarehouseAccessService::class)->scope($tableQuery, 'floors.warehouse_id');
            $lims_table_all = $tableQuery->get();
        } else {
            $lims_table_all = Table::where('is_active', true)->get();
        }
        $warehouseQuery = Warehouse::where('is_active', true);
        app(\App\Services\WarehouseAccessService::class)->scope($warehouseQuery, 'id');
        $lims_warehouse_list = $warehouseQuery->get();

        if($this->restaurantModuleAvailable()){
            $floorQuery = DB::table('floors');
            app(\App\Services\WarehouseAccessService::class)->scope($floorQuery, 'warehouse_id');
            $floors = $floorQuery->get();

            return view('backend.table.index', compact('lims_table_all','floors','lims_warehouse_list')); 
        }

        return view('backend.table.index', compact('lims_table_all','lims_warehouse_list'));
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'number_of_person' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string'],
            'floor_id' => ['required', 'integer', 'exists:floors,id'],
        ]);

        DB::transaction(function () use ($data) {
            $floor = DB::table('floors')->where('id', $data['floor_id'])->lockForUpdate()->firstOrFail();
            app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $floor->warehouse_id);
            $data['is_active'] = true;
            $new = Table::create($data);

            if ($this->restaurantModuleAvailable()) {
                $floorplan = json_decode($floor->floorplan, true);
                if (!is_array($floorplan)) {
                    $floorplan = [];
                }
                $floorplan[] = [
                    'id' => $new->id,
                    'x' => 0,
                    'y' => 0,
                    'width' => 100,
                    'height' => 100,
                    'name' => $new->name .'('.$new->number_of_person.')',
                ];

                DB::table('floors')
                    ->where('id', $floor->id)
                    ->update(['floorplan' => json_encode($floorplan)]);
            }
        });

        $this->cacheForget('table_list');
        return redirect()->back()->with('message', __('db.Table created successfully'));
    }

    public function show($id)
    {
        //
    }

    public function edit($id)
    {
        //
    }

    public function update(Request $request, $id)
    {
        $table = Table::find($request->table_id);
        $currentWarehouse = DB::table('floors')->where('id', $table->floor_id)->value('warehouse_id');
        $newWarehouse = DB::table('floors')->where('id', $request->floor_id)->value('warehouse_id');
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $currentWarehouse);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $newWarehouse);
        $floor_prev_id = $table->floor_id;
        $table->update($request->all());

        if($this->restaurantModuleAvailable()){

            if($floor_prev_id != $request->floor_id){
                $floor_prev = DB::table('floors')->where('id',$floor_prev_id)->first();
                $floorplan_prev = json_decode($floor_prev->floorplan, true);

                $table_id = $request->table_id;

                // Remove the table from the floorplan
                $updatedFloorplan = array_filter($floorplan_prev, function ($item) use ($table_id) {
                    return $item['id'] != $table_id;
                });

                // Save the updated floorplan back to the database
                DB::table('floors')
                    ->where('id', $floor_prev_id)
                    ->update(['floorplan' => json_encode(array_values($updatedFloorplan))]);

                $newTable = [
                    'id' => $request->table_id, // Unique ID for the new table
                    'x' => 0,    // Default x coordinate
                    'y' => 0,    // Default y coordinate
                    'width' => 100, // Default width
                    'height' => 100, // Default height
                    'name' => $request->name.'('.$request->number_of_person.')' // Name of the new table
                ];

                $floor = DB::table('floors')->where('id',$request->floor_id)->first();
                $floorplan = json_decode($floor->floorplan, true);

                $floorplan[] = $newTable;
                
                // Save the updated floorplan back to the database
                DB::table('floors')
                    ->where('id', $floor->id)
                    ->update(['floorplan' => json_encode($floorplan)]);

            }else{
                $floor = DB::table('floors')->where('id',$request->floor_id)->first();
                $floorplan = json_decode($floor->floorplan, true);

                if(isset($floorplan)){
                    foreach ($floorplan as &$item) {
                        if ($item['id'] == $request->table_id) {
                            $item['name'] = $request->name.'('.$request->number_of_person.')'; // Update the name only
                            break;
                        }
                    }
                }else{
                    $newTable = [
                        'id' => $request->table_id, // Unique ID for the new table
                        'x' => 0,    // Default x coordinate
                        'y' => 0,    // Default y coordinate
                        'width' => 100, // Default width
                        'height' => 100, // Default height
                        'name' => $request->name.'('.$request->number_of_person.')' // Name of the new table
                    ];

                    $floorplan[] = $newTable;
                }
                
                // Save the updated floorplan back to the database
                DB::table('floors')
                    ->where('id', $floor->id)
                    ->update(['floorplan' => json_encode($floorplan)]);

            }
        }

        $this->cacheForget('table_list');
        return redirect()->back()->with('message', __('db.Table updated successfully'));
    }

    public function destroy($id)
    {
        $table = Table::find($id);
        $warehouseId = DB::table('floors')->where('id', $table->floor_id)->value('warehouse_id');
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $warehouseId);
        $table->update(['is_active'=>false]);

        if($this->restaurantModuleAvailable()){
            $floor = DB::table('floors')->where('id',$table->floor_id)->first();
            $floorplan = json_decode($floor->floorplan, true);

            $table_id = $table->id;

            // Remove the table from the floorplan
            $updatedFloorplan = array_filter($floorplan, function ($item) use ($table_id) {
                return $item['id'] != $table_id;
            });



            // Save the updated floorplan back to the database
            DB::table('floors')
                ->where('id', $table->floor_id)
                ->update(['floorplan' => json_encode(array_values($updatedFloorplan))]);
        }

        $this->cacheForget('table_list');
        return redirect()->back()->with('message', __('db.Table deleted successfully'));
    }

    public function floorplanStatus(Request $request)
    {
        $warehouse_id = $request->input('warehouse_id') ? (int)$request->input('warehouse_id') : null;
        if ($warehouse_id) {
            app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse($warehouse_id);
        }
        
        $floors = [];
        $tableStatus = [];

        if ($this->restaurantModuleAvailable()) {
            $floors = DB::table('floors')
                ->when($warehouse_id, function($query, $warehouse_id) {
                    return $query->where('warehouse_id', $warehouse_id);
                })
                ->get()
                ->map(function($floor) {
                    $floor->floorplan = json_decode($floor->floorplan, true);
                    return $floor;
                });

            if (class_exists(\Modules\Restaurant\Services\TableOccupancyService::class)) {
                $tableStatus = \Modules\Restaurant\Services\TableOccupancyService::getTableStatusMap($warehouse_id);
            }
        }
        
        if (empty($tableStatus)) {
            // Keep the fallback scoped to the selected warehouse. Returning all
            // active tables can expose IDs that do not exist in the current POS
            // table selector, which makes table selection silently fail.
            $tables = \App\Models\Table::query()
                ->join('floors', 'tables.floor_id', '=', 'floors.id')
                ->where('tables.is_active', true)
                ->when($warehouse_id, function ($query, $warehouse_id) {
                    $query->where('floors.warehouse_id', $warehouse_id);
                })
                ->select('tables.id', 'tables.name')
                ->get();
            foreach ($tables as $table) {
                $tableStatus[$table->id] = [
                    'id'               => $table->id,
                    'name'             => $table->name,
                    'status'           => 'available',
                    'readiness'        => null,
                    'open_order_count' => 0,
                    'sale_id'          => null,
                    'item_count'       => null,
                    'total'            => null,
                    'waiter_id'        => null,
                    'waiter_name'      => null,
                    'opened_at'        => null,
                ];
            }
        }
        
        return response()->json([
            'floors' => $floors,
            'tables' => $tableStatus
        ]);
    }
}
