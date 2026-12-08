<?php

namespace App\Services\Domain;

use App\Models\{Product, ProductBatch, ProductTransfer, ProductVariant, Product_Warehouse, Transfer, Unit};
use App\Services\{ImportCostAllocationService, InvoiceService};
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\ValidationException;

class TransferDomainService
{
    public function __construct(private InvoiceService $invoiceService) {}

    public function createTransfer(array $data, $user = null): Transfer
    {
        return DB::transaction(function () use ($data, $user) {
            $lines = $this->validatedLines($data);
            app(\App\Services\StockIdentityService::class)->lockProducts(array_column($lines, 'product_id'));
            $status = $this->status($data['status'] ?? 1);
            $transfer = Transfer::create(array_merge($data, [
                'user_id' => $user?->id ?? Auth::id() ?? 1,
                'reference_no' => $data['reference_no'] ?? $this->invoiceService->generateInvoiceName('tr-'),
                'created_at' => empty($data['created_at']) ? now() : normalize_to_sql_datetime($data['created_at']),
                'item' => count($lines), 'status' => $status,
                'completed_at' => $status === 1
                    ? (empty($data['created_at']) ? now() : normalize_to_sql_datetime($data['created_at']))
                    : null,
            ]));
            foreach ($lines as $attributes) {
                $line = ProductTransfer::create($attributes + ['transfer_id' => $transfer->id]);
                $this->applyLine($transfer, $line, $status, 1);
                if ($status === 1) app(ImportCostAllocationService::class)->allocateTransferCost($transfer, $line);
            }
            return $transfer->refresh();
        }, 3);
    }

    public function completePending(Transfer $transfer): Transfer
    {
        return DB::transaction(function () use ($transfer) {
            $locked = Transfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->status !== 2) throw ValidationException::withMessages(['status' => 'Only pending transfers can be completed.']);
            app(\App\Services\StockIdentityService::class)->lockProducts(ProductTransfer::where('transfer_id', $locked->id)->pluck('product_id'));
            foreach (ProductTransfer::where('transfer_id', $locked->id)->orderBy('id')->lockForUpdate()->get() as $line) {
                $this->applyLine($locked, $line, 1, 1);
                app(ImportCostAllocationService::class)->allocateTransferCost($locked, $line);
            }
            $locked->update(['status' => 1, 'completed_at' => now()]);
            return $locked;
        }, 3);
    }

    public function replaceTransfer(Transfer $transfer, array $data, $user = null): Transfer
    {
        return DB::transaction(function () use ($transfer, $data, $user) {
            $locked = Transfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $data['reference_no'] = $locked->reference_no;
            $data['created_at'] = $data['created_at'] ?? $locked->created_at;
            $data['document'] = $data['document'] ?? $locked->document;
            app(\App\Services\StockIdentityService::class)->lockProducts(array_merge((array) ($data['product_id'] ?? []), ProductTransfer::where('transfer_id', $locked->id)->pluck('product_id')->all()));
            $this->deleteTransfer($locked);
            return $this->createTransfer($data, $user);
        }, 3);
    }

    public function deleteTransfer(Transfer $transfer): ?string
    {
        return DB::transaction(function () use ($transfer) {
            $locked = Transfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            app(\App\Services\StockIdentityService::class)->lockProducts(ProductTransfer::where('transfer_id', $locked->id)->pluck('product_id'));
            app(ImportCostAllocationService::class)->validateAndReverseTransfer($locked);
            foreach (ProductTransfer::where('transfer_id', $locked->id)->orderBy('id')->lockForUpdate()->get() as $line) {
                $this->applyLine($locked, $line, (int) $locked->status, -1);
                $line->delete();
            }
            $document = $locked->document;
            $locked->delete();
            return $document;
        }, 3);
    }

    private function validatedLines(array $data): array
    {
        $ids = array_values((array) ($data['product_id'] ?? []));
        $qtys = array_values((array) ($data['qty'] ?? []));
        $units = array_values((array) ($data['purchase_unit'] ?? []));
        if (!$ids || count($ids) !== count($qtys) || count($ids) !== count($units)) throw ValidationException::withMessages(['product_id' => 'Transfer line arrays must have matching non-zero lengths.']);
        if ((int) ($data['from_warehouse_id'] ?? 0) <= 0 || (int) ($data['to_warehouse_id'] ?? 0) <= 0 || (int) $data['from_warehouse_id'] === (int) $data['to_warehouse_id']) throw ValidationException::withMessages(['to_warehouse_id' => 'Transfer warehouses must be valid and distinct.']);

        $result = [];
        foreach ($ids as $i => $id) {
            $product = Product::findOrFail((int) $id);
            $qty = BigDecimal::of((string) ($qtys[$i] ?? 0));
            if ($qty->isLessThanOrEqualTo(BigDecimal::zero())) throw ValidationException::withMessages(['qty' => 'Transfer quantity must be greater than zero.']);
            $unit = Unit::where('unit_name', $units[$i])->first() ?? Unit::where('unit_code', $units[$i])->first() ?? (is_numeric($units[$i]) ? Unit::find((int) $units[$i]) : null);
            if (!$unit || (float) $unit->operation_value <= 0 || !in_array($unit->operator, ['*', '/'], true)) throw ValidationException::withMessages(['purchase_unit' => 'Transfer unit conversion is invalid.']);
            $allowed = Unit::where('base_unit', $product->unit_id)->pluck('id')->push((int) $product->unit_id);
            if (!$allowed->contains((int) $unit->id)) throw ValidationException::withMessages(['purchase_unit' => 'Transfer unit does not belong to the product unit family.']);
            $baseQty = $unit->operator === '*' ? $qty->multipliedBy((string) $unit->operation_value) : $qty->dividedBy((string) $unit->operation_value, 6);

            $variantId = null;
            if ($product->is_variant) {
                $variant = ProductVariant::where('product_id', $product->id)->where('item_code', (string) ($data['product_code'][$i] ?? ''))->first();
                if (!$variant && !empty($data['product_variant_id'][$i])) $variant = ProductVariant::whereKey((int) $data['product_variant_id'][$i])->where('product_id', $product->id)->first();
                if (!$variant) throw ValidationException::withMessages(['product_code' => 'Transfer variant does not belong to the product.']);
                $variantId = (int) $variant->variant_id;
            }
            $batchId = !empty($data['product_batch_id'][$i]) ? (int) $data['product_batch_id'][$i] : null;
            if ($batchId && !ProductBatch::whereKey($batchId)->where('product_id', $product->id)->exists()) throw ValidationException::withMessages(['product_batch_id' => 'Transfer batch does not belong to the product.']);
            if ($product->is_batch && !$batchId) throw ValidationException::withMessages(['product_batch_id' => 'A batch is required for this product.']);

            $result[] = [
                'product_id' => $product->id, 'variant_id' => $variantId, 'product_batch_id' => $batchId,
                'imei_number' => $this->serialString($data['imei_number'][$i] ?? null), 'qty' => (string) $qty,
                'base_qty' => (string) $baseQty, 'purchase_unit_id' => $unit->id, 'unit_operator' => $unit->operator,
                'unit_operation_value' => $unit->operation_value, 'net_unit_cost' => $data['net_unit_cost'][$i] ?? 0,
                'tax_rate' => $data['tax_rate'][$i] ?? 0, 'tax' => $data['tax'][$i] ?? 0, 'total' => $data['subtotal'][$i] ?? 0,
            ];
        }
        return $result;
    }

    private function applyLine(Transfer $transfer, ProductTransfer $line, int $status, int $direction): void
    {
        if ($status === 2) return;
        $qty = BigDecimal::of((string) ($line->base_qty ?? $this->legacyBaseQty($line)));
        $source = $this->stockRow($line, (int) $transfer->from_warehouse_id, false);
        $destination = $status === 1 ? $this->stockRow($line, (int) $transfer->to_warehouse_id, true) : null;
        if ($direction === 1) {
            if (BigDecimal::of((string) $source->qty)->isLessThan($qty)) throw ValidationException::withMessages(['qty' => 'Insufficient source warehouse stock.']);
            $this->assertSerials($source, $line->imei_number);
            $source->qty = (string) BigDecimal::of((string) $source->qty)->minus($qty);
            $source->imei_number = $this->removeSerials($source->imei_number, $line->imei_number);
            if ($destination) {
                $destination->qty = (string) BigDecimal::of((string) $destination->qty)->plus($qty);
                $destination->imei_number = $this->addSerials($destination->imei_number, $line->imei_number);
            }
        } else {
            if ($destination && BigDecimal::of((string) $destination->qty)->isLessThan($qty)) throw ValidationException::withMessages(['qty' => 'Destination stock was consumed; transfer cannot be deleted.']);
            if ($destination) {
                $this->assertSerials($destination, $line->imei_number);
                $destination->qty = (string) BigDecimal::of((string) $destination->qty)->minus($qty);
                $destination->imei_number = $this->removeSerials($destination->imei_number, $line->imei_number);
            }
            $source->qty = (string) BigDecimal::of((string) $source->qty)->plus($qty);
            $source->imei_number = $this->addSerials($source->imei_number, $line->imei_number);
        }
        $source->save();
        $destination?->save();
    }

    private function stockRow(ProductTransfer $line, int $warehouseId, bool $create): Product_Warehouse
    {
        $identities = app(\App\Services\StockIdentityService::class);
        $stock = $identities->find((int) $line->product_id, $warehouseId, $line->variant_id ?: null, $line->product_batch_id ?: null);
        if ($stock) return $stock;
        if (!$create) throw ValidationException::withMessages(['stock' => 'Source warehouse stock tuple is missing.']);
        return $identities->initialize(['product_id' => $line->product_id, 'warehouse_id' => $warehouseId, 'variant_id' => $line->variant_id, 'product_batch_id' => $line->product_batch_id]);
    }

    private function legacyBaseQty(ProductTransfer $line): string
    {
        $unit = $line->unit;
        return (string) (($unit && $unit->operator === '*') ? (float) $line->qty * (float) $unit->operation_value : (float) $line->qty / max((float) ($unit?->operation_value ?? 1), .000001));
    }

    private function status(mixed $status): int
    {
        $status = (int) $status;
        if (!in_array($status, [1, 2, 3], true)) throw ValidationException::withMessages(['status' => 'Invalid transfer status.']);
        return $status;
    }

    private function serialString(mixed $serials): ?string { $v = $this->serialArray((string) $serials); return $v ? implode(',', $v) : null; }
    private function serialArray(?string $serials): array { return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $serials)), 'strlen'))); }
    private function assertSerials(Product_Warehouse $stock, ?string $serials): void { if (array_diff($this->serialArray($serials), $this->serialArray($stock->imei_number))) throw ValidationException::withMessages(['imei_number' => 'One or more serial numbers are not owned by the source warehouse.']); }
    private function addSerials(?string $current, ?string $serials): ?string { $v = array_values(array_unique(array_merge($this->serialArray($current), $this->serialArray($serials)))); return $v ? implode(',', $v) : null; }
    private function removeSerials(?string $current, ?string $serials): ?string { $v = array_values(array_diff($this->serialArray($current), $this->serialArray($serials))); return $v ? implode(',', $v) : null; }
}
