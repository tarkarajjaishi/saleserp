<?php

namespace App\Http\Controllers;

use App\Models\ProductCostChange;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductCostHistoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'product' => ['nullable', 'string', 'max:191'],
            'source' => ['nullable', Rule::in(ProductCostChange::SOURCES)],
            'reference' => ['nullable', 'string', 'max:191'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $escapeLike = static fn (string $value): string => addcslashes($value, '%_\\');
        $changes = ProductCostChange::query()
            ->with(['product:id,name,code', 'user:id,name'])
            ->when($filters['product'] ?? null, function ($query, string $value) use ($escapeLike) {
                $like = '%' . $escapeLike($value) . '%';
                $query->where(function ($nested) use ($value, $like) {
                    $nested->where('product_name', 'like', $like)
                        ->orWhere('product_code', 'like', $like);
                    if (ctype_digit($value)) {
                        $nested->orWhere('product_id', (int) $value);
                    }
                });
            })
            ->when($filters['source'] ?? null, fn ($query, $value) => $query->where('source', $value))
            ->when($filters['reference'] ?? null, fn ($query, $value) => $query->where('source_reference', 'like', '%' . $escapeLike($value) . '%'))
            ->when($filters['from'] ?? null, fn ($query, $value) => $query->whereDate('created_at', '>=', $value))
            ->when($filters['to'] ?? null, fn ($query, $value) => $query->whereDate('created_at', '<=', $value))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('backend.product.cost_history', compact('changes'));
    }
}
