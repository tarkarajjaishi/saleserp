<?php

namespace App\Http\Controllers\SupportedApi;

use App\Http\Controllers\Controller;
use App\Models\{Customer, CustomerGroup, Supplier};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Restricted mobile party edits. No credits, balances, deposits, linked users or account changes. */
final class MobilePartyController extends Controller
{
    private const COMMON = ['name', 'company_name', 'phone_number', 'email', 'address', 'city', 'state', 'postal_code', 'country'];

    private function authorizeRequest(Request $request, string $type, string $action): void
    {
        $actor = $request->user();
        abort_unless($actor && $actor->tokenCan('mobile:write'), 403);
        abort_unless(in_array($type, ['customers', 'suppliers'], true), 404);
        abort_unless($actor->can($type.'-'.$action), 403);
    }

    public function options(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor && $actor->tokenCan('mobile:read') &&
            ($actor->can('customers-index') || $actor->can('customers-add')), 403);
        return response()->json(['data' => ['customer_groups' => CustomerGroup::query()
            ->where('is_active', true)->orderBy('name')->limit(200)
            ->get(['id', 'name'])]])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, string $type)
    {
        $this->authorizeRequest($request, $type, 'add');
        $data = $this->input($request, $type);
        $data['is_active'] = true;
        $model = $type === 'customers' ? Customer::class : Supplier::class;
        $party = DB::transaction(fn () => $model::create($data));
        return response()->json(['data' => $party->only(['id', 'name', 'phone_number', 'company_name', 'email'])], 201)
            ->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request, string $type, int $id)
    {
        $this->authorizeRequest($request, $type, 'edit');
        $model = $type === 'customers' ? Customer::class : Supplier::class;
        $party = $model::whereKey($id)->where('is_active', true)->firstOrFail();
        $data = $this->input($request, $type, $id);
        DB::transaction(fn () => $party->update($data));
        return response()->json(['data' => $party->fresh()->only(['id', 'name', 'phone_number', 'company_name', 'email'])])
            ->header('Cache-Control', 'no-store, private');
    }

    private function input(Request $request, string $type, ?int $id = null): array
    {
        $fields = $type === 'customers' ? [...self::COMMON, 'customer_group_id'] : self::COMMON;
        // Explicitly reject unexpected input rather than silently accepting opening-balance tricks.
        abort_if(array_diff(array_keys($request->all()), $fields), 422, 'Unsupported party field.');
        $rules = [
            'name' => 'required|string|max:255',
            'company_name' => 'nullable|string|max:255',
            'phone_number' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => 'nullable|string|max:255', 'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255', 'postal_code' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
        ];
        if ($type === 'customers') {
            $rules['customer_group_id'] = ['required', 'integer', Rule::exists('customer_groups', 'id')->where('is_active', true)];
            $rules['phone_number'][] = Rule::unique('customers', 'phone_number')->ignore($id)->where('is_active', true);
        }
        return $request->validate($rules);
    }
}
