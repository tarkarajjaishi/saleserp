<?php

namespace Modules\Restaurant\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Restaurant\Services\RestaurantTableTransferService;

class RestaurantTableTransferController extends Controller
{
    public function store(Request $request, int $saleId, RestaurantTableTransferService $transfers)
    {
        $data = $request->validate([
            'from_table_id' => ['required', 'integer', 'exists:tables,id'],
            'table_id' => ['required', 'integer', 'exists:tables,id'],
        ]);
        return response()->json([
            'status' => 'success',
            'transfer' => $transfers->transfer($saleId, (int) $data['from_table_id'], (int) $data['table_id'], Auth::user()),
        ]);
    }
}
