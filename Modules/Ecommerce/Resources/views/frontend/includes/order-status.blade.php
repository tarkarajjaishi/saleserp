@php
    // Sale state is not delivery state. Keep the existing online cancellation
    // interpretation while showing the established restaurant states explicitly.
    $orderStatus = match ((int) $sale->sale_status) {
        1 => ['success', __('db.Complete')],
        2 => ['danger', __('db.Pending')],
        3 => ['warning', ($sale->sale_type ?? null) === 'online' ? __('Cancelled') : __('db.Draft')],
        4 => ['danger', __('db.Returned')],
        5 => ['info', __('db.Processing')],
        6 => ['info', __('Ready for service')],
        7 => ['primary', __('db.served')],
        default => ['secondary', __('Status unavailable')],
    };
@endphp
<span class="badge badge-{{ $orderStatus[0] }}">{{ $orderStatus[1] }}</span>
