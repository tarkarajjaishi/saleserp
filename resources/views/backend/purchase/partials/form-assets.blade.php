@php
    $purchaseOldHeaders = collect(old())->only(['reference_no', 'created_at', 'warehouse_id', 'supplier_id', 'currency_id', 'exchange_rate', 'status', 'order_discount', 'order_tax_rate', 'shipping_cost', 'note', 'payment_status', 'pay_term_no', 'pay_term_period', 'due_date'])->all();
    $purchaseFormMessages = [
        'restoreBeforeSubmit' => __('db.Please finish restoring the purchase before submitting.'),
        'restoringLines' => __('db.Restoring your purchase lines…'),
        'restoreProductFailed' => __('db.A purchase product could not be restored: :code'),
        'restoreUnitFailed' => __('db.A purchase unit could not be restored for product :code'),
        'retainRecovery' => __('db.Keep this page open; your submitted lines are retained here.'),
        'retryRestore' => __('db.Retry restoring lines'),
        'createForbidden' => __('db.You do not have permission to create products.'),
        'optionsFailed' => __('db.Product details could not be loaded. Close this window and try again.'),
        'createdAndAdded' => __('db.Product created and added to the purchase.'),
        'createdButNotAdded' => __('db.The product was created, but could not be added to the purchase. Click Add to purchase to retry.'),
        'addToPurchase' => __('db.Add to purchase'),
        'createFailed' => __('db.The product could not be created. Check the details and try again.'),
        'restoreFailed' => __('db.Purchase lines could not be restored.'),
    ];
@endphp
<script>
window.purchaseFormConfig = {
    decimals: @json((int) gen_setting()->decimal),
    productOptionsUrl: @json(route('purchase-products.options')),
    productCreateUrl: @json(route('purchase-products.quick-create')),
    csrfToken: @json(csrf_token()),
    noTaxLabel: @json(__('db.No Tax')),
    addProductLabel: @json(__('db.add_product')),
    productUnitLabel: @json(__('db.Product Unit')),
    messages: @json($purchaseFormMessages),
    oldLines: @json(old('purchase_lines')),
    oldHeaders: @json($purchaseOldHeaders)
};
</script>
<script src="{{ global_asset('js/purchase-form.js') }}?v=20261028-messages-1"></script>
