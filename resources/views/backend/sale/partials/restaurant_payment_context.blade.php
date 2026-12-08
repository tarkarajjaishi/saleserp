@if(!empty($restaurantPaymentOrder))
@php
    $paymentOrder = $restaurantPaymentOrder;
    $reconciliation = app(\App\Services\ReceivableReconciliationService::class);
    $paymentBalance = $reconciliation->invoiceBalances([$paymentOrder->id])->get($paymentOrder->id);
    $paymentDue = max(0, (float) $paymentBalance->due);
    $paymentRate = (float) ($paymentOrder->exchange_rate ?: 1);
@endphp
<div id="restaurant-payment-context" class="alert alert-info" data-sale-id="{{ $paymentOrder->id }}">
    <strong>{{ $paymentOrder->reference_no }} · #{{ $paymentOrder->id }}</strong>
    <p>{{ $paymentOrder->customer->name }} · {{ $paymentOrder->warehouse->name }} · {{ $paymentOrder->table->name ?? '—' }}
        · {{ \App\Models\User::find($paymentOrder->waiter_id)?->name ?? '—' }}</p>
    <p>{{ __('db.Total') }}: {{ $paymentOrder->grand_total }} · {{ __('db.Paid') }}: {{ $paymentBalance->net_paid }} · {{ __('db.Due') }}: {{ $paymentDue }}</p>
    <p>{{ app()->getLocale() === 'ar' ? 'تحصيل على نفس الطلب دون استبدال أصناف المطبخ. المبلغ غير المدفوع يبقى مستحقاً؛ الآجل ليس دفعة.' : 'Collect against this same order without replacing kitchen items. Unpaid amounts remain due; credit is not a payment.' }}</p>
    <a class="btn btn-outline-primary" href="{{ url('pos/'.$paymentOrder->id).'?warehouse_id='.$paymentOrder->warehouse_id.'&workflow=restaurant&experience=restaurant' }}">{{ app()->getLocale() === 'ar' ? 'العودة للطلب' : 'Return to order' }}</a>
    @if($paymentDue > 0 && $reconciliation->canCollect($paymentOrder))
    <button type="button" class="btn btn-primary add-payment" data-toggle="modal" data-target="#add-payment"
        data-id="{{ $paymentOrder->id }}" data-due="{{ $paymentDue / $paymentRate }}"
        data-currency_id="{{ $paymentOrder->currency_id }}" data-currency_name="{{ $paymentOrder->currency->code ?? '' }}"
        data-exchange_rate="{{ $paymentRate }}" data-deposit="{{ $paymentOrder->customer->deposit - $paymentOrder->customer->expense }}"
        data-points="{{ $paymentOrder->customer->points }}">{{ __('db.Add Payment') }}</button>
    @endif
</div>
@endif
