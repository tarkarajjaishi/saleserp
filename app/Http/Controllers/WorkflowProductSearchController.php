<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use Spatie\Permission\Models\Role;
use App\Services\WorkflowProductDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkflowProductSearchController extends Controller
{
    public function lookup(Request $request, WorkflowProductDiscoveryService $service): JsonResponse
    {
        $data = $request->validate([
            'workflow' => ['required', 'in:quotation,transfer'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'term' => ['required', 'string', 'max:120'],
        ]);
        $user = $request->user();
        // Match the edit/create permissions; this route is also protected in web.php.
        $permissions = $data['workflow'] === 'quotation'
            ? ['quotes-add','quotes-edit'] : ['transfers-add','transfers-edit'];
        if (!$user || !Role::find($user->role_id)?->hasAnyPermission($permissions)) {
            abort(403);
        }
        $warehouse = Warehouse::where('is_active', true)->findOrFail($data['warehouse_id']);
        if ($user->role_id > 2 && config('staff_access') === 'warehouse' &&
            (int) $user->warehouse_id !== (int) $warehouse->id) {
            abort(403);
        }
        return response()->json($service->search($data['workflow'], (int) $warehouse->id, $data['term']));
    }
}
