<?php

namespace Modules\Restaurant\Http\Controllers;

use Modules\Restaurant\Entities\Reservations;
use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Session;
use DB; 
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{

    public function index()
    {
        $reservations = Reservations::query()
                                    ->join('tables','tables.id','=','reservation.table_id')
                                    ->join('floors', 'floors.id', '=', 'tables.floor_id');
        app(\App\Services\WarehouseAccessService::class)->scope($reservations, 'floors.warehouse_id');
        $reservations = $reservations
                                    ->select('reservation.*','tables.name as table')
                                    ->get()
                                    ->filter(function ($reservation) {
                                        try { return Carbon::createFromFormat('d-m-Y', $reservation->date)->startOfDay()->greaterThanOrEqualTo(today()); }
                                        catch (\Throwable) { return false; }
                                    })->sortBy(fn ($r) => Carbon::createFromFormat('d-m-Y H:i', $r->date.' '.$r->time)->timestamp)->values();
        return view('restaurant::backend.reservation.index', compact('reservations'));
    }

    public function store(Request $request)
    {
        if(!config('app.user_verified')){
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }
        $data = $request->validate([
            'name' => 'required|string|max:255', 'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:255', 'date' => 'required|date_format:d-m-Y',
            'time' => 'required|date_format:H:i', 'person' => 'required|integer|min:1',
            'table_id' => 'required|integer|exists:tables,id',
        ]);
        $this->authorizeTable((int) $data['table_id']);
        $this->rejectConflict((int) $data['table_id'], $data['date'], $data['time']);

        if (Reservations::create($data)) {
            $newdata = Reservations::orderby('id', 'DESC')->first();
            Session::flash('message', 'Reservation saved successfully.');
            Session::flash('type', 'success');
            return redirect()->back();
        } else {
            Session::flash('message', 'Failed to save reservation.');
            Session::flash('type', 'danger');
            return redirect()->back();
        }
    } 

    public function edit($id)
    {
        $reservation = Reservations::find($id);
        abort_unless($reservation, 404);
        $this->authorizeTable((int) $reservation->table_id);
        return $reservation;
    }

    public function update(Request $request)
    {
        if(!config('app.user_verified')){
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }
        $reservation = Reservations::findOrFail($request->reservationid);
        $this->authorizeTable((int) $reservation->table_id);
        $validated = $request->validate([
            'name' => 'required|string|max:255', 'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:255', 'date' => 'required|date_format:d-m-Y',
            'time' => 'required|date_format:H:i', 'person' => 'required|integer|min:1',
            'table_id' => 'required|integer|exists:tables,id',
        ]);
        $this->authorizeTable((int) $validated['table_id']);
        $this->rejectConflict((int) $validated['table_id'], $validated['date'], $validated['time'], (int) $reservation->id);

        $reservation->name = $request->name;
        $reservation->phone = $request->phone;
        $reservation->email = $request->email;
        $reservation->date = $request->date;
        $reservation->time = $request->time;
        $reservation->person = $request->person;
        $reservation->table_id = $request->table_id;

        $reservation->save();

        Session::flash('message', 'Reservation saved successfully.');
        Session::flash('type', 'success');
        return redirect()->back();
    }

    public function destroy(Request $request)
    {
        if(!config('app.user_verified')){
            return redirect()->back()->with('not_permitted', 'This feature is disable for demo!');
        }

        $reservation = Reservations::findOrFail($request->id);
        $this->authorizeTable((int) $reservation->table_id);
        $reservation->delete();

        Session::flash('message', 'Reservation deleted successfully.');
        Session::flash('type', 'success');
        return redirect()->back();
    }

    public function check(Request $request)
    {

        if($request->type == 'add'){
            $reservations = Reservations::where('date',$request->date)->where('time',$request->time)->pluck('table_id');

            $tables = Table::join('floors','tables.floor_id','=','floors.id')
                            ->select('tables.id as id','tables.name as table','tables.number_of_person','floors.name')
                            ->where('tables.number_of_person', '>=', $request->person)
                            ->whereNotIn('tables.id',$reservations)
                            ;
        }else{
            $tables = Table::join('floors','tables.floor_id','=','floors.id')
                            ->select('tables.id as id','tables.name as table','tables.number_of_person','floors.name')
                            ->where('tables.number_of_person', '>=', $request->person)
                            ;
        }
        app(\App\Services\WarehouseAccessService::class)->scope($tables, 'floors.warehouse_id');
        $tables = $tables->get();
        
        if(isset($tables)){
            return response()->json(['success' => true, 'tables' => $tables]);
        }else{
            return response()->json(['success' => false, 'message' => 'No tables available at this hours']);
        }
    }

    private function authorizeTable(int $tableId): void
    {
        $warehouseId = Table::join('floors', 'tables.floor_id', '=', 'floors.id')
            ->where('tables.id', $tableId)->value('floors.warehouse_id');
        abort_unless($warehouseId, 422, 'Invalid restaurant table.');
        app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $warehouseId);
    }

    private function rejectConflict(int $tableId, string $date, string $time, ?int $exceptId = null): void
    {
        $query = Reservations::where('table_id', $tableId)->where('date', $date)->where('time', $time);
        if ($exceptId) $query->where('id', '<>', $exceptId);
        if ($query->exists()) {
            throw ValidationException::withMessages(['table_id' => 'This table is already reserved for the selected date and time.']);
        }
    }

}
