<?php

namespace Modules\Restaurant\Http\Controllers;

use Modules\Restaurant\Entities\Floors;
use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Session;
use DB;

class FloorController extends Controller
{

    public function index()
    {
        $floorQuery = Floors::with('warehouse');
        app(\App\Services\WarehouseAccessService::class)->scope($floorQuery, 'warehouse_id');
        $floors = $floorQuery->get();
        $locationQuery = DB::table('warehouses')->where('is_active', true);
        app(\App\Services\WarehouseAccessService::class)->scope($locationQuery, 'id');
        $locations = $locationQuery->get();
        return view('restaurant::backend.floor.index', compact('floors', 'locations'));
    }

    public function store(Request $request)
    {
        if(!config('app.user_verified')){
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }

        $request->validate([
            'name'         => 'required|string|max:255',
            'warehouse_id' => 'required|exists:warehouses,id',
        ]);

        $data = $request->only(['name', 'warehouse_id']);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $data['warehouse_id']);

        if (Floors::create($data)) {
            Session::flash('message', 'Floor saved successfully.');
            Session::flash('type', 'success');
        } else {
            Session::flash('message', 'Failed to save floor.');
            Session::flash('type', 'danger');
        }

        return redirect()->back();
    }

    public function edit($id)
    {
        $floor = Floors::findOrFail($id);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $floor->warehouse_id);
        return $floor;
    }

    public function update(Request $request)
    {
        if(!config('app.user_verified')){
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }
        $floor = Floors::findOrFail($request->floorid);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $floor->warehouse_id);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $request->warehouse_id);

        $floor->name = $request->name;
        $floor->warehouse_id = $request->warehouse_id;
        $floor->save();

        Session::flash('message', 'Floor saved successfully.');
        Session::flash('type', 'success');
        return redirect()->back();
    }

    public function destroy($id)
    {
        if(!config('app.user_verified')){
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }

        $floor = Floors::findOrFail($id);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $floor->warehouse_id);
        Table::where('floor_id', $id)->update(['is_active' => 0]);
        $floor->delete();

        Session::flash('message', 'Floor deleted successfully.');
        Session::flash('type', 'success');
        return redirect()->back();
    }

    public function floorplan($id)
    {
        $floor = Floors::findOrFail($id);
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $floor->warehouse_id);
        $tables = Table::where('floor_id',$id)->get();
        return view('restaurant::backend.floor.plan', compact('floor','tables'));
    }

    public function updateFloorplan(Request $request)
    {
        if(!config('app.user_verified')){
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }

        $floor = Floors::findOrFail($request->input('floor_id'));
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $floor->warehouse_id);

        $floor->floorplan = $request->input('plan'); // Save Base64 data
        $floor->save();

        return response()->json(['success' => true, 'message' => 'Floor plan saved successfully']);
    }
}
