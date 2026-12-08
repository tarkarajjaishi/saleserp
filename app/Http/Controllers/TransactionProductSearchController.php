<?php

namespace App\Http\Controllers;

use App\Services\TransactionProductSearchService;
use App\Exceptions\ProductSearchIndexUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionProductSearchController extends Controller
{
    public function purchase(Request $request, TransactionProductSearchService $search): JsonResponse
    {
        $validated = $request->validate([
            'term' => ['required', 'string', 'min:1', 'max:120'],
        ]);

        try {
            return response()->json($search->forPurchase($validated['term']));
        } catch (ProductSearchIndexUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 503)
                ->header('Retry-After', '60');
        }
    }
}
