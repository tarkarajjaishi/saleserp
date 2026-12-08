@if(!empty($consumption['deducted']) && empty($consumption['requires_preparation']) && !empty($consumption['components']))
    <label class="d-block small mt-2">
        <input type="checkbox" name="restockable_product_sale_ids[]" value="{{ $sourceLineId }}" @checked($packagedConfirmed ?? false)>
        {{ __('I confirm this is a resellable packaged item, not prepared food.') }}
    </label>
    <small class="text-muted">{{ __('Without confirmation, the return is financial only. Original stock and costs are restored only for eligible packaged items.') }}</small>
@endif
