<?php

namespace App\Http\Controllers\SupportedApi;

use App\Http\Controllers\Controller;
use App\Services\Commands\SaleCommandService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SaleCommandController extends Controller
{
    private function scope(Request $request, string $ability): void
    {
        abort_unless($request->user()->tokenCan($ability) && $request->user()->can('sales-add'),403);
    }

    public function capabilities(Request $request)
    {
        $user = $request->user();
        abort_unless($user->tokenCan('capabilities:read'), 403);
        $canSell = $user->can('sales-add');
        $business = [];
        if ($user->tokenCan('mobile:write')) {
            foreach (\App\Services\Commands\MobileBusinessCommandService::KINDS as $command => $permission) {
                if ($user->can($permission)) $business[] = $command;
            }
        }
        $canAdjust = $user->tokenCan('inventory:adjust') && $user->can('adjustment');
        return response()->json([
            'version' => 1,
            'commands' => array_merge(
                $canSell && $user->tokenCan('sales:create') ? ['sale.create.v1'] : [],
                $canAdjust ? ['inventory.adjust.v1'] : [],
                $business,
            ),
            'business_commands' => $business,
            'create_allowed' => $canSell && $user->tokenCan('sales:create'),
            'sale_quote_allowed' => $canSell && $user->tokenCan('sales:create'),
            'price_edit_allowed' => (int) $user->role_id === 1 || $user->can('price_edit_in_sale'),
            'lookup_allowed' => $canSell && $user->tokenCan('sales:read'),
            'payment_methods' => ['cash', 'cheque', 'deposit'],
            'business_payment_methods' => ['cash', 'cheque', 'bank (supplier only)'],
            'mobile_reads' => $user->tokenCan('mobile:read'),
            'mobile_party_edits' => $user->tokenCan('mobile:write') &&
                ($user->can('customers-add') || $user->can('suppliers-add')),
            'inventory_adjustment_allowed' => $canAdjust,
            'sale_statuses' => ['completed'],
            'idempotency' => 'Required Idempotency-Key; retry and lookup always use the same original identity.',
            'limits' => [
                'lines' => 100, 'business_lines' => 30, 'payments' => 10,
                'tenant_scoped_commands' => (bool) config('database.connections.saleprosaas_landlord'),
                'tenant_scoped_business_commands' => true,
                'sale_payload_sha256_required' => true,
                'adjustment_payload_sha256_required' => true,
                'fiscal_phase2' => false, 'gateway_settlement' => false,
                'business_full_fiscal_and_tracked_products' => false,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Never issues a receipt, payment or stock movement. */
    public function preview(Request $request, SaleCommandService $commands)
    {
        $this->scope($request, 'sales:create');
        return response()->json(['data' => $commands->preview($request->all(), $request->user())])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, SaleCommandService $commands)
    {
        $this->scope($request,'sales:create');
        $key = (string) $request->header('Idempotency-Key', '');
        $payloadHash = $this->mobilePayloadHash($request);
        validator(['key' => $key], ['key' => ['required', 'string', $payloadHash === null ? 'min:1' : 'min:16', 'max:191',
            'regex:/^[a-zA-Z0-9._:-]+$/D']])->validate();
        // An online cashier may explicitly approve a server quote. If supplied,
        // enforce that exact amount inside the same transaction as sale posting.
        // Legacy/offline clients can omit this header; they never gain price authority.
        $expectedTotal = $request->header('X-Expected-Grand-Total');
        if ($expectedTotal !== null) {
            validator(['expected_total' => $expectedTotal], [
                'expected_total' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,4})?$/D'],
            ])->validate();
        }
        $result = $commands->execute($request->all(),$request->user(),'api',
            'user:'.$request->user()->id,$key,$expectedTotal,$payloadHash);
        return response()->json(['data'=>$result],$result['outcome']==='created'?201:200)
            ->header('Cache-Control', 'no-store, private');
    }

    /** User-scoped lookup for uncertain mobile HTTP submissions. No client-side user ID accepted. */
    public function lookupByKey(Request $request, SaleCommandService $commands)
    {
        $this->scope($request, 'sales:read');
        $data = $request->validate([
            'key' => ['required', 'string', 'min:16', 'max:191',
                'regex:/^[a-zA-Z0-9._:-]+$/D'],
            'payload_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ]);
        $identity = $commands->identity('api', 'user:'.$request->user()->id, $data['key']);
        return response()->json(['data' => $commands->lookup($identity, $request->user(), $data['payload_hash'])])
            ->header('Cache-Control', 'no-store, private');
    }

    private function mobilePayloadHash(Request $request): ?string
    {
        $claimed = $request->header('X-Command-Payload-SHA256');
        if ($claimed === null) return null;
        $claimed = (string) $claimed;
        if (!preg_match('/^[a-f0-9]{64}$/D', $claimed) ||
            !hash_equals(hash('sha256', $request->getContent()), $claimed)) {
            throw ValidationException::withMessages([
                'payload_hash' => 'The immutable SHA-256 of the original sale command body is required.',
            ]);
        }
        return $claimed;
    }

    public function show(Request $request, string $identity, SaleCommandService $commands)
    {
        $this->scope($request,'sales:read');
        return response()->json(['data'=>$commands->lookup($identity,$request->user())])
            ->header('Cache-Control', 'no-store, private');
    }
}
