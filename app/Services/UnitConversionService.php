<?php

namespace App\Services;

use App\Models\Unit;
use Illuminate\Validation\ValidationException;

/** Stock is held in the product's base unit; line quantities/prices use their selected unit. */
class UnitConversionService
{
    public function resolveForProduct(object $product, int|string $identifier, string $field = 'unit'): Unit
    {
        $baseId = (int) ($product->unit_id ?? 0);
        if ($baseId <= 0) {
            throw ValidationException::withMessages([$field => 'A stock product must have a base unit.']);
        }

        $query = Unit::query()->where('is_active', 1)
            ->where(function ($query) use ($baseId) {
                $query->whereKey($baseId)->orWhere('base_unit', $baseId);
            });

        if (is_int($identifier)) {
            $query->whereKey($identifier);
        } else {
            $identifier = trim($identifier);
            $query->where(function ($query) use ($identifier) {
                $query->where('unit_name', $identifier)->orWhere('unit_code', $identifier);
            });
        }

        $unit = $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$baseId])->first();
        if (!$unit) {
            throw ValidationException::withMessages([
                $field => 'The selected unit must be the product base unit or an active unit derived from it.',
            ]);
        }

        $this->assertCompatible($product, $unit, $field);
        return $unit;
    }

    public function assertCompatible(object $product, object $unit, string $field = 'unit'): void
    {
        $baseId = (int) ($product->unit_id ?? 0);
        $unitId = (int) ($unit->id ?? 0);
        if ($baseId <= 0 || ($unitId !== $baseId && (int) ($unit->base_unit ?? 0) !== $baseId)) {
            throw ValidationException::withMessages([$field => 'The selected unit does not belong to this product.']);
        }
        if ($unitId === $baseId && $unit->base_unit !== null) {
            throw ValidationException::withMessages([$field => 'The product base unit must be a root unit.']);
        }
        $this->factor($unit, $field);
    }

    /** Number of base units represented by one selected unit. */
    public function factor(object $unit, string $field = 'unit'): float
    {
        $operator = $unit->operator ?? null;
        $factor = (float) ($unit->operation_value ?? 0);
        if (!in_array($operator, ['*', '/'], true) || !is_finite($factor) || $factor <= 0) {
            throw ValidationException::withMessages([$field => 'Unit conversion requires a positive finite factor.']);
        }
        if (($unit->base_unit ?? null) === null && ($operator !== '*' || abs($factor - 1) > 0.000000001)) {
            throw ValidationException::withMessages([$field => 'A root unit must use multiplication by one.']);
        }
        return $operator === '*' ? $factor : 1 / $factor;
    }

    public function toBaseQuantity(float $quantity, object $unit): float
    {
        return $this->finite($quantity * $this->factor($unit));
    }

    public function fromBaseQuantity(float $quantity, object $unit): float
    {
        return $this->finite($quantity / $this->factor($unit));
    }

    public function priceToBase(float $price, object $unit): float
    {
        return $this->finite($price / $this->factor($unit));
    }

    public function priceFromBase(float $price, object $unit): float
    {
        return $this->finite($price * $this->factor($unit));
    }

    private function finite(float $value): float
    {
        if (!is_finite($value)) {
            throw ValidationException::withMessages(['unit' => 'The converted quantity or price is not finite.']);
        }
        return $value;
    }
}
