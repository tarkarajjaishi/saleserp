<tr class="receipt-payment-row">
    <td colspan="3">
        <div class="receipt-payment-fields">
            <span>
                @include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => 'db.Paid By']):
                {{ $payment_data->paying_method }}
            </span>
            <span>
                @include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => 'db.Amount']):
                <bdi dir="ltr">{{ format_currency($payment_data->amount + $payment_data->change, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</bdi>
            </span>
            <span>
                @include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => 'db.Change']):
                <bdi dir="ltr">{{ format_currency($payment_data->change, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</bdi>
            </span>
        </div>
    </td>
</tr>
