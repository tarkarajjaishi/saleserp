@if (!empty($mrp_savings['has_mrp']))
    <tr class="receipt-savings-row">
        <td colspan="3">
            <div class="receipt-savings-total">
                <strong>@include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => $mrp_savings['label_key']])</strong>
                <strong class="receipt-line-amount"><bdi dir="ltr">{{ format_currency($mrp_savings['total_savings'], $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</bdi></strong>
            </div>
        </td>
    </tr>
@elseif (!empty($receipt_savings['has_savings']))
    <tr class="receipt-savings-row">
        <td colspan="3">
            <div class="receipt-savings-total">
                <strong>@include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => $receipt_savings['label_key']])</strong>
                <strong class="receipt-line-amount"><bdi dir="ltr">{{ format_currency($receipt_savings['total_savings'], $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</bdi></strong>
            </div>
            <div class="receipt-secondary receipt-savings-note">
                @include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => 'db.receipt_savings_included'])
            </div>
        </td>
    </tr>
@endif
