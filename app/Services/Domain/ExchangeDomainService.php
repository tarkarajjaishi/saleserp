<?php

namespace App\Services\Domain;

use App\Models\SaleExchange;
use App\Models\ProductExchange;
use App\Models\Sale;
use App\Models\Product;
use App\Models\Product_Sale;
use App\Models\Product_Warehouse;
use App\Models\ProductVariant;
use App\Models\ProductBatch;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\InvoiceService;
use App\Services\ZatcaIntegrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class ExchangeDomainService
{
    protected InvoiceService $invoiceService;
    protected AccountingService $accountingService;

    public function __construct(?InvoiceService $invoiceService = null, ?AccountingService $accountingService = null)
    {
        $this->invoiceService = $invoiceService ?? app(InvoiceService::class);
        $this->accountingService = $accountingService ?? app(AccountingService::class);
    }

    /**
     * Create a product exchange transaction, update stock, adjust sale grand total & paid amount, post accounting entries.
     *
     * @param array $data
     * @param User|null $user
     * @return SaleExchange
     */
    public function createExchange(array $data, ?User $user = null): SaleExchange
    {
        app(ZatcaIntegrationService::class)->assertExchangeAvailable();

        return DB::transaction(function () use ($data, $user) {
            // Historical fiscal identities remain immutable after a mode switch
            // or module removal. Check both the header and linked return lines;
            // omitting sale_id must not bypass the durable document lock.
            $zatca = app(ZatcaIntegrationService::class);
            $zatca->assertExchangeAvailable();
            $sourceSaleIds = Product_Sale::whereIn('id', (array) ($data['product_sale_id'] ?? []))
                ->pluck('sale_id')->all();
            if (!empty($data['sale_id']) && is_numeric($data['sale_id'])) {
                $sourceSaleIds[] = (int) $data['sale_id'];
            }
            // Safety lookup only: a warehouse visibility scope must not hide a
            // fiscal source supplied through a forged return-line identifier.
            foreach (Sale::withoutGlobalScopes()->withTrashed()->whereIn('id', $sourceSaleIds)->orderBy('id')->lockForUpdate()->get() as $sourceSale) {
                $zatca->assertExchangeAvailable((int) $sourceSale->id);
            }
            $userId = $user ? $user->id : (Auth::id() ?? 1);

            // The browser's reference_no identifies the source sale. An exchange
            // needs its own unique reference, including multiple exchanges in one second.
            $referenceNo = $this->invoiceService->generateInvoiceName('exc-', false, true);

            $saleObj = null;
            if (!empty($data['sale_id']) && is_numeric($data['sale_id'])) {
                $saleObj = Sale::whereNull('deleted_at')
                    ->select('id', 'warehouse_id', 'customer_id', 'biller_id', 'currency_id', 'grand_total', 'paid_amount', 'payment_status', 'exchange_rate', 'reference_no')
                    ->lockForUpdate()
                    ->find($data['sale_id']);
            }
            if (!$saleObj) {
                throw \Illuminate\Validation\ValidationException::withMessages(['sale_id' => 'A valid source sale is required for an exchange.']);
            }
            app(\App\Services\WarehouseAccessService::class)->authorizeWarehouse((int) $saleObj->warehouse_id);

            // Different source sales may exchange the same stock. Lock shared
            // product identities in stable order before reading mutable balances.
            $products = Product::whereIn('id', (array) ($data['product_id'] ?? []))
                ->orderBy('id')->lockForUpdate()->get();
            if ($products->contains(fn (Product $product) => $product->type === 'combo')) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'product_id' => 'Combo exchanges are not supported. Use a sale return and a separate new sale.',
                ]);
            }

            // Exchanges do not yet record FIFO allocation reversals. Never update
            // physical stock while leaving imported quantity and cost unchanged.
            $importedSource = \App\Models\SaleImportCostAllocation::whereIn(
                'product_sale_id', (array) ($data['product_sale_id'] ?? [])
            )->exists();
            $importedStock = \App\Models\ImportStockLayer::where('warehouse_id', $saleObj->warehouse_id)
                ->whereIn('product_id', (array) ($data['product_id'] ?? []))
                ->where('remaining_qty', '>', 0)->exists();
            if ($importedSource || $importedStock) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'product_id' => 'Imported stock exchanges are not supported. Use a sale return and a separate new sale.',
                ]);
            }

            foreach ((array) ($data['qty'] ?? []) as $index => $quantity) {
                if (!is_numeric($quantity) || (float) $quantity <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["qty.{$index}" => 'Exchange quantity must be greater than zero.']);
                }
            }

            $productIds = array_values((array) ($data['product_id'] ?? []));
            $lineTypes = array_values((array) ($data['type'] ?? []));
            $lineCodes = array_values((array) ($data['product_code'] ?? []));
            $lineQty = array_values((array) ($data['qty'] ?? []));
            $lineUnits = array_values((array) ($data['sale_unit'] ?? []));
            $lineCount = count($productIds);
            if ($lineCount === 0 || count($lineTypes) !== $lineCount || count($lineCodes) !== $lineCount
                || count($lineQty) !== $lineCount || count($lineUnits) !== $lineCount) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'product_id' => 'Exchange product rows are incomplete or misaligned.',
                ]);
            }
            foreach ($productIds as $index => $productId) {
                if (!filter_var($productId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    || !in_array($lineTypes[$index], ['return', 'new'], true)
                    || trim((string) $lineCodes[$index]) === '') {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "product_id.{$index}" => 'The exchange product identity is invalid.',
                    ]);
                }
            }

            $exchangeData = [
                'reference_no' => $referenceNo,
                'sale_id' => $saleObj->id,
                'customer_id' => $saleObj->customer_id,
                'warehouse_id' => $saleObj->warehouse_id,
                'biller_id' => $saleObj->biller_id,
                'user_id' => $userId,
                'item' => count($data['product_id'] ?? []),
                'total_qty' => array_sum($data['qty'] ?? []),
                'total_discount' => $data['total_discount'] ?? 0.00,
                'total_tax' => $data['total_tax'] ?? 0.00,
                'amount' => $data['amount'] ?? 0.00,
                'payment_type' => $data['payment_type'] ?? null,
                'order_tax_rate' => $data['order_tax_rate'] ?? 0.00,
                'order_tax' => $data['order_tax'] ?? 0.00,
                'grand_total' => $data['grand_total'] ?? 0.00,
                'exchange_note' => $data['exchange_note'] ?? null,
                'staff_note' => $data['staff_note'] ?? null,
                'created_at' => isset($data['created_at']) ? normalize_to_sql_datetime($data['created_at']) : date('Y-m-d H:i:s'),
            ];

            $exchangeObj = SaleExchange::create($exchangeData);

            $typeArray = $data['type'] ?? [];
            $productIdList = $data['product_id'] ?? [];
            $productBatchIdList = $data['product_batch_id'] ?? [];
            $imeiList = $data['imei_number'] ?? [];
            $productCodeList = $data['product_code'] ?? [];
            $qtyList = $data['qty'] ?? [];
            $saleUnitList = $data['sale_unit'] ?? [];
            $netUnitPriceList = $data['net_unit_price'] ?? [];
            $discountList = $data['discount'] ?? [];
            $taxRateList = $data['tax_rate'] ?? [];
            $taxList = $data['tax'] ?? [];
            $totalList = $data['subtotal'] ?? [];
            $productSaleIdList = $data['product_sale_id'] ?? [];
            $isExchangeList = $data['is_exchange'] ?? [];

            foreach ($productIdList as $index => $proId) {
                $prodType = $typeArray[$index] ?? 'new';

                if ($prodType === 'return') {
                    $prodCodeVal = $productCodeList[$index] ?? null;
                    $shouldReturn = $prodCodeVal && (empty($isExchangeList) || in_array($prodCodeVal, $isExchangeList));

                    if ($shouldReturn) {
                        $origSaleId = $productSaleIdList[$index] ?? null;
                        $origProductSale = $origSaleId
                            ? Product_Sale::whereKey($origSaleId)->lockForUpdate()->first()
                            : null;
                        if (!$origProductSale
                            || (int) $origProductSale->sale_id !== (int) $saleObj->id
                            || (int) $origProductSale->product_id !== (int) $proId) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "product_sale_id.{$index}" => 'The returned item is not an original line from this sale.',
                            ]);
                        }

                        $this->processReturnProduct(
                            $proId,
                            $index,
                            $exchangeObj->id,
                            $saleObj->warehouse_id,
                            $qtyList,
                            $saleUnitList,
                            $netUnitPriceList,
                            $discountList,
                            $taxRateList,
                            $taxList,
                            $totalList,
                            $productCodeList,
                            $productBatchIdList,
                            $imeiList,
                            $origProductSale
                        );
                    }
                } elseif ($prodType === 'new') {
                    $this->processNewProduct(
                        $proId,
                        $index,
                        $exchangeObj->id,
                            $saleObj->warehouse_id,
                        $qtyList,
                        $saleUnitList,
                        $netUnitPriceList,
                        $discountList,
                        $taxRateList,
                        $taxList,
                        $totalList,
                        $productCodeList,
                        $productBatchIdList,
                        $imeiList
                    );
                }
            }

            $returnedTotal = $exchangeObj->products()->where('type', 'returned')->sum('total');
            $newTotal = $exchangeObj->products()->where('type', 'new')->sum('total');
            $lineTax = $exchangeObj->products()->sum('tax');
            $lineDiscount = $exchangeObj->products()->sum('discount');
            $difference = round((float) $newTotal - (float) $returnedTotal, (int) config('decimal', 2));
            $requestedSettlement = max(0, (float) ($data['amount'] ?? 0));
            $settlementAmount = min(abs($difference), $requestedSettlement);

            // The browser may preview these values, but the persisted settlement
            // must be derived from the locked, authoritative exchange lines.
            $exchangeObj->item = $exchangeObj->products()->count();
            $exchangeObj->total_qty = $exchangeObj->products()->sum('qty');
            $exchangeObj->total_tax = $lineTax;
            $exchangeObj->total_discount = $lineDiscount;
            $exchangeObj->grand_total = $newTotal;
            $exchangeObj->amount = $settlementAmount;
            $exchangeObj->payment_type = $settlementAmount > 0
                ? ($difference > 0 ? 'receive' : ($difference < 0 ? 'pay' : null))
                : null;
            $exchangeObj->save();

            if ($saleObj) {
                $previousGrandTotal = (float) $saleObj->grand_total;
                $previousPaidAmount = (float) $saleObj->paid_amount;
                $adjustedGrandTotal = max(0, $previousGrandTotal - $returnedTotal + $newTotal);
                $paidAmount = $previousPaidAmount;

                if ($exchangeObj->payment_type === 'receive' && $exchangeObj->amount > 0) {
                    $paidAmount += (float) $exchangeObj->amount;
                } elseif ($exchangeObj->payment_type === 'pay' && $exchangeObj->amount > 0) {
                    $overpaidAfterExchange = max(0, $previousPaidAmount - $adjustedGrandTotal);
                    $refundAmount = min((float) $exchangeObj->amount, $overpaidAfterExchange);
                    $paidAmount -= $refundAmount;

                    if (bccomp((string) $refundAmount, (string) $exchangeObj->amount, 4) !== 0) {
                        $exchangeObj->amount = $refundAmount;
                        if ($refundAmount <= 0) {
                            $exchangeObj->payment_type = null;
                        }
                        $exchangeObj->save();
                    }
                }

                $saleObj->grand_total = $adjustedGrandTotal;
                $saleObj->paid_amount = max(0, $paidAmount);
                $saleObj->payment_status = app(\App\Services\SalePaymentStatusService::class)->derive(
                    (float) $saleObj->grand_total,
                    (float) $saleObj->paid_amount,
                    (int) ($saleObj->sale_status ?? 1)
                );
                $saleObj->save();

                if (in_array($exchangeObj->payment_type, ['receive', 'pay'], true) && (float) $exchangeObj->amount > 0) {
                    $accountId = (int) ($data['account_id'] ?? 0);
                    if ($accountId <= 0) {
                        $accountId = (int) (\App\Models\Account::where('is_active', true)
                            ->where('is_default', true)->value('id') ?? 0);
                    }
                    if ($accountId <= 0) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'account_id' => 'An active settlement account is required for the exchange difference.',
                        ]);
                    }
                    $method = $exchangeObj->payment_type === 'receive' ? 'Exchange Receipt' : 'Exchange Refund';
                    $paymentId = DB::table('payments')->insertGetId([
                        'user_id' => $userId,
                        'sale_id' => $saleObj->id,
                        'sale_exchange_id' => $exchangeObj->id,
                        'account_id' => $accountId,
                        'payment_reference' => $this->invoiceService->generateInvoiceName('spr-exc-'),
                        'amount' => $exchangeObj->amount,
                        'currency_id' => $saleObj->currency_id,
                        'exchange_rate' => $saleObj->exchange_rate ?: 1,
                        'change' => 0,
                        'paying_method' => $method,
                        'payment_note' => "Settlement for exchange {$exchangeObj->reference_no}",
                        'payment_at' => $exchangeObj->created_at,
                        'accounting_status' => 'posted',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    if (!$paymentId) {
                        throw new \RuntimeException('Exchange settlement payment could not be recorded.');
                    }
                }
                app(\App\Services\SalePaymentIntegrity::class)->refreshTotals($saleObj->fresh());
            }

            $accountingResult = $this->accountingService->recordSaleExchange($exchangeObj);
            if (!$accountingResult->success) {
                throw new \App\Exceptions\AccountingException($accountingResult->error);
            }

            return $exchangeObj;
        }, 3);
    }

    private function processNewProduct(
        $product_id,
        $index,
        $exchange_id,
        $warehouse_id,
        $qty,
        $sale_unit,
        $net_unit_price,
        $discount,
        $tax_rate,
        $tax,
        $total,
        $product_code,
        $product_batch_id,
        $imei_number
    ) {
        $product = Product::whereKey($product_id)->where('is_active', true)->lockForUpdate()->first();
        if (!$product) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                "product_id.{$index}" => 'The selected replacement product is invalid or inactive.',
            ]);
        }

        $saleUnitId = 0;
        $quantity = floatval($qty[$index] ?? 0);
        $tracksStock = !in_array($product->type, ['service', 'digital'], true);
        $unitObj = null;

        if (!empty($sale_unit[$index]) && $sale_unit[$index] != 'n/a') {
            $unitObj = Unit::where('unit_name', $sale_unit[$index])->orWhere('unit_code', $sale_unit[$index])->first();
        }
        if ($tracksStock) {
            // The replacement must obey the same product unit hierarchy as a
            // normal sale. Unknown units must never silently become base units.
            if (!$unitObj || ((int) $unitObj->id !== (int) $product->unit_id
                && (int) $unitObj->base_unit !== (int) $product->unit_id)
                || !in_array($unitObj->operator, ['*', '/'], true)
                || (float) $unitObj->operation_value <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "sale_unit.{$index}" => 'The replacement unit must belong to the product unit hierarchy with a valid conversion.',
                ]);
            }
            $saleUnitId = $unitObj->id;
            $quantity = $unitObj->operator === '*'
                ? $quantity * (float) $unitObj->operation_value
                : $quantity / (float) $unitObj->operation_value;
        }

        $productWarehouse = null;
        $productVariant = null;
        $variantId = null;
        $batch = null;
        $batchId = !empty($product_batch_id[$index]) ? (int) $product_batch_id[$index] : null;

        if (!$tracksStock) {
            // Non-stock products participate financially in an exchange, but must
            // not create physical product or warehouse inventory movements.
        } elseif ($product->type === 'combo') {
            $this->moveComboComponents($product, $warehouse_id, $quantity, -1);
        } else {
            if ($product->is_variant) {
                $productVariant = ProductVariant::select('id', 'variant_id', 'qty', 'additional_price')
                ->FindExactProductWithCode($product_id, $product_code[$index] ?? '')
                ->lockForUpdate()->first();
                if (!$productVariant) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "product_code.{$index}" => 'The selected variant is invalid.',
                    ]);
                }
                $variantId = (int) $productVariant->variant_id;
            }

            if ($product->is_batch) {
                if (!$batchId) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "product_batch_id.{$index}" => 'A valid batch is required for this replacement product.',
                    ]);
                }
                $batch = ProductBatch::whereKey($batchId)->where('product_id', $product_id)
                    ->lockForUpdate()->first();
                if (!$batch || (float) $batch->qty < $quantity) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "product_batch_id.{$index}" => 'The selected batch is invalid or has insufficient stock.',
                    ]);
                }
            } elseif ($batchId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "product_batch_id.{$index}" => 'This replacement product does not use batches.',
                ]);
            }

            $stockQuery = Product_Warehouse::where('warehouse_id', $warehouse_id)
                ->where('product_id', $product_id)
                ->when($variantId, fn ($query) => $query->where('variant_id', $variantId), fn ($query) => $query->whereNull('variant_id'))
                ->when($batchId, fn ($query) => $query->where('product_batch_id', $batchId), fn ($query) => $query->whereNull('product_batch_id'));
            $productWarehouse = $stockQuery->lockForUpdate()->first();
            if (!$productWarehouse || (float) $productWarehouse->qty < $quantity || (float) $product->qty < $quantity
                || ($productVariant && (float) $productVariant->qty < $quantity)) {
                throw \Illuminate\Validation\ValidationException::withMessages(["qty.{$index}" => 'Warehouse stock is insufficient.']);
            }

            $requestedImeis = array_values(array_filter(array_map('trim', explode(',', (string) ($imei_number[$index] ?? '')))));
            if ($product->is_imei) {
                if (abs($quantity - round($quantity)) > 0.000001 || count($requestedImeis) !== (int) round($quantity)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "imei_number.{$index}" => 'Select exactly one available IMEI or serial number for each replacement unit.',
                    ]);
                }
                $availableImeis = array_values(array_filter(array_map('trim', explode(',', (string) $productWarehouse->imei_number))));
                foreach ($requestedImeis as $imei) {
                    $position = array_search($imei, $availableImeis, true);
                    if ($position === false) {
                        throw \Illuminate\Validation\ValidationException::withMessages(["imei_number.{$index}" => 'An IMEI is not available in the source warehouse.']);
                    }
                    unset($availableImeis[$position]);
                }
                $productWarehouse->imei_number = implode(',', $availableImeis);
            } elseif ($requestedImeis) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "imei_number.{$index}" => 'This replacement product does not use IMEI or serial identities.',
                ]);
            }

            $product->qty -= $quantity;
            $product->save();
            if ($productVariant) {
                $productVariant->qty -= $quantity;
                $productVariant->save();
            }
            if ($batch) {
                $batch->qty -= $quantity;
                $batch->save();
            }
            $productWarehouse->qty -= $quantity;
            $productWarehouse->save();
        }

        $authoritativeUnitPrice = (float) $product->price;
        if ($productWarehouse && $product->is_diffPrice && $productWarehouse->price !== null) {
            $authoritativeUnitPrice = (float) $productWarehouse->price;
        } elseif ($productVariant) {
            $authoritativeUnitPrice += (float) $productVariant->additional_price;
        }
        $authoritativeTaxRate = (float) (DB::table('taxes')->where('id', $product->tax_id)->value('rate') ?? 0);
        $taxMethod = (int) ($product->tax_method ?: 1);
        $authoritativeNetPrice = $taxMethod === 2 && $authoritativeTaxRate > 0
            ? $authoritativeUnitPrice * (100 / (100 + $authoritativeTaxRate))
            : $authoritativeUnitPrice;
        $authoritativeTax = $taxMethod === 2
            ? ($authoritativeUnitPrice - $authoritativeNetPrice) * $quantity
            : $authoritativeNetPrice * ($authoritativeTaxRate / 100) * $quantity;
        $authoritativeTotal = $taxMethod === 2
            ? $authoritativeUnitPrice * $quantity
            : ($authoritativeNetPrice * $quantity) + $authoritativeTax;
        $decimals = (int) config('decimal', 2);

        ProductExchange::create([
            'exchange_id' => $exchange_id,
            'product_id' => $product_id,
            'variant_id' => $variantId,
            'product_batch_id' => $batchId,
            'imei_number' => trim((string) ($imei_number[$index] ?? '')) ?: null,
            'qty' => $quantity,
            'sale_unit_id' => $saleUnitId,
            'net_unit_price' => round($authoritativeNetPrice, $decimals),
            'discount' => 0,
            'tax_rate' => $authoritativeTaxRate,
            'tax' => round($authoritativeTax, $decimals),
            'total' => round($authoritativeTotal, $decimals),
            'type' => 'new',
        ]);
    }

    private function processReturnProduct(
        $product_id,
        $index,
        $exchange_id,
        $warehouse_id,
        $qty,
        $sale_unit,
        $net_unit_price,
        $discount,
        $tax_rate,
        $tax,
        $total,
        $product_code,
        $product_batch_id,
        $imei_number,
        $original_product_sale = null
    ) {
        $product = Product::whereKey($product_id)->lockForUpdate()->first();
        if (!$product || !$original_product_sale) {
            throw new \Exception("Product not found: {$product_id}");
        }

        $saleUnitId = 0;
        $quantity = floatval($qty[$index] ?? 0);

        if (!empty($sale_unit[$index]) && $sale_unit[$index] != 'n/a') {
            $unitObj = Unit::where('unit_name', $sale_unit[$index])->orWhere('unit_code', $sale_unit[$index])->first();
            if ($unitObj) {
                $saleUnitId = $unitObj->id;
                if ($unitObj->operator == '*') {
                    $quantity = floatval($qty[$index]) * floatval($unitObj->operation_value);
                } elseif ($unitObj->operator == '/') {
                    $quantity = floatval($qty[$index]) / floatval($unitObj->operation_value);
                }
            }
        }

        if ((int) $saleUnitId !== (int) $original_product_sale->sale_unit_id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                "sale_unit.{$index}" => 'The return unit must match the original sale line.',
            ]);
        }

        $originalQuantity = (float) $original_product_sale->qty;
        $originalUnit = Unit::find($original_product_sale->sale_unit_id);
        if ($originalUnit?->operator === '*') $originalQuantity *= (float) $originalUnit->operation_value;
        elseif ($originalUnit?->operator === '/') $originalQuantity /= (float) $originalUnit->operation_value;
        $alreadyReturned = (float) ProductExchange::where('source_product_sale_id', $original_product_sale->id)
            ->where('type', 'returned')
            ->lockForUpdate()
            ->sum('qty');
        $returnedQuantity = (float) $original_product_sale->return_qty;
        if ($originalUnit?->operator === '*') $returnedQuantity *= (float) $originalUnit->operation_value;
        elseif ($originalUnit?->operator === '/') $returnedQuantity /= (float) $originalUnit->operation_value;
        $alreadyReturned += $returnedQuantity;
        if ($quantity > ($originalQuantity - $alreadyReturned + 0.000001)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                "qty.{$index}" => 'The cumulative exchanged quantity exceeds the original sale line.',
            ]);
        }

        $productWarehouse = null;
        $variantId = $original_product_sale->variant_id ?? null;
        $batchId = $original_product_sale->product_batch_id ?: null;
        if (!empty($product_batch_id[$index]) && (int) $product_batch_id[$index] !== (int) $batchId) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                "product_batch_id.{$index}" => 'The returned batch must match the original sale line.',
            ]);
        }
        $requestedImeis = array_values(array_filter(array_map('trim', explode(',', (string) ($imei_number[$index] ?? '')))));
        $soldImeis = array_values(array_filter(array_map('trim', explode(',', (string) $original_product_sale->imei_number))));
        foreach ($requestedImeis as $imei) {
            if (!in_array($imei, $soldImeis, true)
                || ProductExchange::where('source_product_sale_id', $original_product_sale->id)->where('imei_number', 'like', '%' . $imei . '%')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(["imei_number.{$index}" => 'The returned IMEI is not available on the original sale line.']);
            }
        }
        $tracksStock = !in_array($product->type, ['service', 'digital'], true);

        if (!$tracksStock) {
            // See processNewProduct(): digital/service exchanges have no stock.
        } elseif ($product->is_variant && $variantId) {
            $product->qty += $quantity;
            $product->save();

            $pv = ProductVariant::where([
                ['product_id', $product_id],
                ['variant_id', $variantId],
            ])->lockForUpdate()->first();
            if ($pv) {
                $pv->qty += $quantity;
                $pv->save();
            }
            $productWarehouse = Product_Warehouse::FindProductWithVariant(
                $product_id,
                $variantId,
                $warehouse_id
            )->lockForUpdate()->first();
        } elseif ($batchId) {
            $product->qty += $quantity;
            $product->save();
            $batch = ProductBatch::whereKey($batchId)->where('product_id', $product_id)->lockForUpdate()->firstOrFail();
            $batch->qty += $quantity;
            $batch->save();
            $productWarehouse = Product_Warehouse::where('warehouse_id', $warehouse_id)
                ->where('product_id', $product_id)
                ->where('product_batch_id', $batchId)
                ->lockForUpdate()
                ->firstOrFail();
        } else {
            $product->qty += $quantity;
            $product->save();

            $productWarehouse = Product_Warehouse::FindProductWithoutVariant(
                $product_id,
                $warehouse_id
            )->lockForUpdate()->first();
        }

        if ($productWarehouse) {
            $productWarehouse->qty += $quantity;
            if ($requestedImeis) {
                $availableImeis = array_values(array_filter(array_map('trim', explode(',', (string) $productWarehouse->imei_number))));
                $productWarehouse->imei_number = implode(',', array_values(array_unique(array_merge($availableImeis, $requestedImeis))));
            }
            $productWarehouse->save();
        }

        $ratio = $originalQuantity > 0 ? $quantity / $originalQuantity : 0;
        $authoritativeTotal = round((float) $original_product_sale->total * $ratio, (int) config('decimal', 2));

        ProductExchange::create([
            'exchange_id' => $exchange_id,
            'source_product_sale_id' => $original_product_sale->id,
            'product_id' => $product_id,
            'variant_id' => $variantId,
            'product_batch_id' => $batchId,
            'imei_number' => $requestedImeis ? implode(',', $requestedImeis) : null,
            'qty' => $quantity,
            'sale_unit_id' => $saleUnitId,
            'net_unit_price' => (float) $original_product_sale->net_unit_price,
            'discount' => round((float) $original_product_sale->discount * $ratio, (int) config('decimal', 2)),
            'tax_rate' => (float) $original_product_sale->tax_rate,
            'tax' => round((float) $original_product_sale->tax * $ratio, (int) config('decimal', 2)),
            'total' => $authoritativeTotal,
            'type' => 'returned',
        ]);
    }
}
