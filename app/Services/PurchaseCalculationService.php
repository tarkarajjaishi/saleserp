<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductPurchase;
use App\Models\Purchase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Authoritative calculation for newly submitted ordinary purchase rows. */
class PurchaseCalculationService
{
    public function __construct(private PurchaseAmountCalculator $amounts, private UnitConversionService $units) {}

    public static function amountScale(): int
    {
        return max(0, min(4, (int) (gen_setting()->decimal ?? 2)));
    }

    public function prepare(array $data, ?Purchase $existingPurchase = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $data['product_id'] ?? [])));
        $products = Product::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $existingLines = $existingPurchase
            ? ProductPurchase::where('purchase_id', $existingPurchase->id)->get()->keyBy('id') : collect();
        $seenLineIds = [];
        $scale = self::amountScale();
        $totals = ['total_cost' => '0', 'total_tax' => '0', 'total_discount' => '0', 'total_qty' => '0'];

        foreach ($data['product_id'] ?? [] as $index => $id) {
            try {
                $product = $products->get((int) $id);
                if (!$product || !$product->is_active) {
                    throw new InvalidArgumentException('The selected product is unavailable.');
                }
                $taxMethod = (int) $product->tax_method;
                $oldLineId = $data['product_purchase_id'][$index] ?? null;
                if ($existingPurchase && $oldLineId) {
                    $oldLine = $existingLines->get((int) $oldLineId);
                    if (!$oldLine || (int) $oldLine->product_id !== (int) $id || isset($seenLineIds[$oldLineId])) {
                        throw new InvalidArgumentException('The existing product row does not belong to this purchase or was submitted twice.');
                    }
                    $seenLineIds[$oldLineId] = true;
                    $taxMethod = (int) ($oldLine->tax_method_snapshot ?? $taxMethod);
                }
                $this->units->resolveForProduct($product, (string) ($data['purchase_unit'][$index] ?? ''), 'purchase_unit.'.$index);
                $code = (string) ($data['product_code'][$index] ?? '');
                if ($product->is_variant) {
                    if (!ProductVariant::FindExactProductWithCode($product->id, $code)->exists()) {
                        throw new InvalidArgumentException('The product variant code does not belong to the selected product.');
                    }
                } elseif ($code !== (string) $product->code) {
                    throw new InvalidArgumentException('The product code does not belong to the selected product.');
                }
                $qty = $this->amounts->number($data['qty'][$index], 'Quantity', true);
                $received = $this->amounts->number($data['recieved'][$index], 'Received quantity');
                if (bccomp($received, $qty, PurchaseAmountCalculator::UNIT_SCALE) > 0) {
                    throw new InvalidArgumentException('Received quantity cannot exceed the purchased quantity.');
                }
                $status = (int) ($data['status'] ?? 0);
                if (!in_array($status, [1, 2, 3, 4], true)
                    || ($status === 1 && bccomp($received, $qty, PurchaseAmountCalculator::UNIT_SCALE) !== 0)
                    || (in_array($status, [3, 4], true) && bccomp($received, '0', PurchaseAmountCalculator::UNIT_SCALE) !== 0)) {
                    throw new InvalidArgumentException('Received quantity does not match the selected purchase status.');
                }
                $unitDiscount = $data['unit_discount'][$index] ?? null;
                if ($unitDiscount === null || $unitDiscount === '') {
                    $unitDiscount = $this->amounts->round(bcdiv(
                        $this->amounts->number($data['discount'][$index] ?? '0', 'Line discount'),
                        $qty, PurchaseAmountCalculator::WORK_SCALE
                    ), PurchaseAmountCalculator::UNIT_SCALE);
                }
                $rawCost = $data['raw_unit_cost'][$index] ?? null;
                if ($rawCost === null || $rawCost === '') {
                    // Backward compatibility: the old unit_cost is AFTER line
                    // discount and includes tax, whereas net_unit_cost excludes it.
                    $oldCost = $taxMethod === 1
                        ? $data['net_unit_cost'][$index] : $data['unit_cost'][$index];
                    $rawCost = bcadd($this->amounts->number($oldCost, 'Unit cost'),
                        $this->amounts->number($unitDiscount, 'Unit discount'), PurchaseAmountCalculator::UNIT_SCALE);
                }
                $line = $this->amounts->line([
                    'qty' => $qty, 'raw_unit_cost' => $rawCost, 'unit_discount' => $unitDiscount,
                    'tax_rate' => $data['tax_rate'][$index] ?? '0',
                ], $taxMethod, $scale);
                foreach ($line as $field => $value) $data[$field][$index] = $value;
                $data['net_unit_price'][$index] = $this->amounts->number($data['net_unit_price'][$index] ?? '0', 'Product price');
                $data['net_unit_margin'][$index] = $this->amounts->margin($data['net_unit_margin'][$index] ?? '0');
                if (($data['net_unit_margin_type'][$index] ?? '') === 'percentage'
                    && bccomp($data['net_unit_margin'][$index], '-100', PurchaseAmountCalculator::UNIT_SCALE) < 0) {
                    throw new InvalidArgumentException('A percentage profit margin cannot be less than -100.');
                }
                $totals['total_cost'] = bcadd($totals['total_cost'], $line['subtotal'], PurchaseAmountCalculator::WORK_SCALE);
                $totals['total_tax'] = bcadd($totals['total_tax'], $line['tax'], PurchaseAmountCalculator::WORK_SCALE);
                $totals['total_discount'] = bcadd($totals['total_discount'], $line['discount'], PurchaseAmountCalculator::WORK_SCALE);
                $totals['total_qty'] = bcadd($totals['total_qty'], $qty, PurchaseAmountCalculator::WORK_SCALE);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['purchase_lines.'.$index => 'Product row '.($index + 1).': '.$e->getMessage()]);
            }
        }
        if (!$ids) throw ValidationException::withMessages(['product_id' => 'A purchase must contain at least one product.']);

        try {
            foreach ($totals as $field => $value) {
                $data[$field] = $this->amounts->round($value, $field === 'total_qty' ? 6 : $scale);
            }
            $data = array_replace($data, $this->amounts->header($data['total_cost'], $data['order_tax_rate'] ?? '0',
                $data['order_discount'] ?? '0', $data['shipping_cost'] ?? '0', $scale));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['grand_total' => $e->getMessage()]);
        }
        $data['item'] = count($data['product_id']);
        return $data;
    }
}
