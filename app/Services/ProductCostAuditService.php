<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductCostChange;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Auth;

/** Records append-only product-master cost changes in the writer's transaction. */
class ProductCostAuditService
{
    public function record(Product $product): void
    {
        $context = $product->pullCostAuditContext();
        if (!$product->wasChanged('cost')) {
            return;
        }

        $previous = $product->getOriginal('cost');
        $current = $product->getAttribute('cost');
        if ($this->sameNumericValue($previous, $current)) {
            return;
        }

        $user = Auth::user();

        ProductCostChange::on($product->getConnectionName())->create([
            'product_id' => $product->getKey(),
            'product_name' => (string) $product->name,
            'product_code' => (string) $product->code,
            'previous_cost' => $previous,
            'new_cost' => $current,
            'user_id' => $context['user_id'] ?? $user?->getAuthIdentifier(),
            'user_name' => $context['user_name'] ?? $user?->name,
            'source' => $context['source'] ?? 'system',
            'source_document_type' => $context['document_type'] ?? null,
            'source_document_id' => $context['document_id'] ?? null,
            'source_reference' => isset($context['reference'])
                ? mb_substr((string) $context['reference'], 0, 191)
                : null,
            'created_at' => now(),
        ]);
    }

    private function sameNumericValue(mixed $left, mixed $right): bool
    {
        if ($left === null || $right === null) {
            return $left === $right;
        }

        try {
            return BigDecimal::of((string) $left)->compareTo(BigDecimal::of((string) $right)) === 0;
        } catch (\Throwable) {
            return (string) $left === (string) $right;
        }
    }
}
