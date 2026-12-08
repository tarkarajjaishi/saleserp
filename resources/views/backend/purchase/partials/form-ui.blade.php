<style>
/* Fit the supported 11 integer + 6 fractional digits, padding and number controls.
   Keep the same size on focus; narrow screens scroll the surrounding table. */
#myTable .qty, #myTable .recieved { box-sizing: border-box; min-width: calc(20ch + 2.5rem); width: calc(20ch + 2.5rem); max-width: none !important; padding: .375rem .5rem !important; font-variant-numeric: tabular-nums; direction: ltr; text-align: center; }
#myTable td.net_unit_cost, #myTable td.net_unit_price, #myTable td.sub-total { white-space: nowrap; direction: ltr; }
#myTable .batch-no, #myTable .expired-date { min-width: 110px; }
#editModal input[type=number], #purchase-product-modal input[type=number], #purchase-product-modal input[name=code] { direction: ltr; text-align: start; }
#purchase-product-modal [data-product-errors] { white-space: pre-line; }
.purchase-create-product-button { flex: 0 0 auto; min-width: 44px; }
</style>
@can('products-add')
<div id="purchase-product-modal" tabindex="-1" role="dialog" aria-labelledby="purchase-product-modal-title" class="modal fade">
    <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><h5 id="purchase-product-modal-title" class="modal-title">{{ __('db.add_product') }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="{{ __('db.Close') }}">&times;</button></div>
        <form id="purchase-quick-product-form">
            @csrf
            <div class="modal-body">
                <div class="alert alert-danger" role="alert" data-product-errors hidden></div>
                <div class="row">
                    <div class="col-md-6 form-group"><label for="purchase-product-name">{{ __('db.Product Name') }} *</label><input id="purchase-product-name" name="name" class="form-control" maxlength="191" required></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-code">{{ __('db.Product Code') }} *</label><input id="purchase-product-code" name="code" class="form-control" maxlength="191" required autocomplete="off"></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-category">{{ __('db.Category') }} *</label><select id="purchase-product-category" name="category_id" class="form-control" required></select></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-unit">{{ __('db.Product Unit') }} *</label><select id="purchase-product-unit" name="unit_id" class="form-control" required></select></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-purchase-unit">{{ __('db.Purchase Unit') }}</label><select id="purchase-product-purchase-unit" name="purchase_unit_id" class="form-control" required></select></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-sale-unit">{{ __('db.Sale Unit') }}</label><select id="purchase-product-sale-unit" name="sale_unit_id" class="form-control" required></select></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-cost">{{ __('db.Product Cost') }} * <small class="text-muted d-block" data-product-base-amount-label></small></label><input id="purchase-product-cost" type="number" name="cost" class="form-control" step="any" min="0" value="0" required></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-price">{{ __('db.product_price') }} * <small class="text-muted d-block" data-product-base-amount-label></small></label><input id="purchase-product-price" type="number" name="price" class="form-control" step="any" min="0" value="0" required></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-tax">{{ __('db.Tax Rate') }}</label><select id="purchase-product-tax" name="tax_id" class="form-control"></select></div>
                    <div class="col-md-6 form-group"><label for="purchase-product-tax-method">{{ __('db.Tax Method') }}</label><select id="purchase-product-tax-method" name="tax_method" class="form-control"><option value="1">{{ __('db.Exclusive') }}</option><option value="2">{{ __('db.Inclusive') }}</option></select></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('db.Close') }}</button><button type="submit" class="btn btn-primary">{{ __('db.add_product') }}</button></div>
        </form>
    </div></div>
</div>
@endcan
