@php
    $restaurantArabic = app()->getLocale() === 'ar';
    $restaurantLabels = $restaurantArabic ? [
        'eyebrow' => 'نقطة بيع المطعم', 'floor' => 'الصالة', 'active_order' => 'الطلب النشط', 'takeaway' => 'سفري', 'kitchen' => 'المطبخ', 'settlement' => 'التسوية',
        'floor_title' => 'مساء الخير، '.(auth()->user()->name ?? 'الفريق').'.', 'floor_help' => 'اختر طاولة متاحة لطلب جديد أو افتح الطلب الحالي.',
        'refresh' => 'تحديث الصالة', 'classic' => 'النقطة الكلاسيكية', 'loading' => 'جارٍ تحميل حالة الطاولات الفعلية…',
        'available' => 'متاحة', 'occupied' => 'مشغولة', 'preparing' => 'قيد التحضير', 'ready' => 'جاهزة للتقديم', 'zones' => 'المناطق', 'all_zones' => 'الكل',
        'order_title' => 'إضافة أصناف', 'order_help' => 'القائمة والطلب الحالي في مساحة واحدة؛ تبقى الأصناف المرسلة محفوظة.',
        'no_order' => 'لم يتم اختيار طلب نشط', 'no_order_help' => 'اختر طاولة من الصالة أو ابدأ طلباً خارجياً بشكل صريح.',
        'takeaway_title' => 'طلبات السفري والتوصيل', 'takeaway_help' => 'فتح هذا القسم لا ينشئ طلباً. اختر نوع الخدمة للبدء.', 'start' => 'بدء الطلب',
        'offsite_help' => 'طلب مستقل بلا طاولة؛ يُحفظ عند إضافة الأصناف وإرسال الطلب.',
        'kitchen_title' => 'عبء المطبخ المباشر', 'kitchen_help' => 'التذاكر الفعلية؛ حالة التحضير مستقلة عن الدفع.',
        'settlement_title' => 'ملخص وتسوية الطلب', 'settlement_help' => 'الدفعات الفعلية المسجلة في دفتر المبيعات.',
        'transfer' => 'اختر طاولة متاحة. يعاد التحقق منها داخل المعاملة.', 'transfer_action' => 'نقل الطاولة',
        'order_locked' => 'الأصناف المرسلة محفوظة. أضف أصنافاً جديدة ثم أرسل الكورس التالي فقط.',
        'course_action' => 'إرسال الكورس المضاف', 'course_status' => 'لن يعاد إرسال الأصناف السابقة إلى المطبخ.',
        'fallback' => 'طرق الدفع أو الإجراءات غير المتاحة هنا تبقى متاحة عبر المسار الكلاسيكي المصرّح به.',
        'payment_fallback' => 'اللوحة المختصرة تدعم النقد والبطاقة. استخدم التحصيل الكلاسيكي لنفس الطلب للطرق الأخرى.',
    ] : [
        'eyebrow' => 'Restaurant POS', 'floor' => 'Floor', 'active_order' => 'Active Order', 'takeaway' => 'Takeaway', 'kitchen' => 'Kitchen', 'settlement' => 'Settlement',
        'floor_title' => 'Good evening, '.(auth()->user()->name ?? 'team').'.', 'floor_help' => 'Choose an available table for a new order or resume its current order.',
        'refresh' => 'Refresh floor', 'classic' => 'Classic POS', 'loading' => 'Loading authoritative table status…',
        'available' => 'Available', 'occupied' => 'Occupied', 'preparing' => 'Preparing', 'ready' => 'Ready for service', 'zones' => 'Zones', 'all_zones' => 'All',
        'order_title' => 'Add items', 'order_help' => 'Menu and current order share one workspace; submitted courses stay preserved.',
        'no_order' => 'No active order selected', 'no_order_help' => 'Choose a table from Floor or explicitly start a table-free order.',
        'takeaway_title' => 'Takeaway & delivery', 'takeaway_help' => 'Opening this view does not create an order. Choose a service to begin.', 'start' => 'Start order',
        'offsite_help' => 'A separate table-free order, persisted only when products are added and submitted.',
        'kitchen_title' => 'Live kitchen workload', 'kitchen_help' => 'Actual tickets; preparation remains independent from payment.',
        'settlement_title' => 'Order summary & settlement', 'settlement_help' => 'Actual tenders recorded in the sale-payment ledger.',
        'transfer' => 'Choose an available table. Availability is rechecked transactionally.', 'transfer_action' => 'Transfer table',
        'order_locked' => 'Submitted items are preserved. Add products, then send only the next course.',
        'course_action' => 'Send added course', 'course_status' => 'Previously submitted items will not be sent again.',
        'fallback' => 'Payment methods and operations not exposed here remain available through the authorized Classic workflow.',
        'payment_fallback' => 'The compact panel supports cash and card. Use Classic collection on this same order for other methods.',
    ];
    $restaurantCurrency = collect($currency_list ?? [])->firstWhere('id', (int) (gen_setting()->currency ?? 0));
    $restaurantCurrentService = isset($lims_sale_data) && !empty($lims_sale_data->service_id) ? collect($service_list ?? [])->firstWhere('id', (int) $lims_sale_data->service_id) : null;
    $restaurantInitialView = isset($lims_sale_data) ? (!empty($restaurantCurrentService->requires_table) ? 'order' : 'takeaway') : 'floor';
@endphp

<section id="pos-restaurant-floor" class="pos-restaurant-shell"
    data-floor-url="{{ route('tables.floorplan_status') }}" data-resume-url="{{ url('pos') }}"
    data-warehouse-id="{{ (int) $selectedPosWarehouseId }}" data-current-sale-id="{{ isset($lims_sale_data) ? (int) $lims_sale_data->id : '' }}"
    data-order-locked="{{ isset($lims_sale_data) && (int) $lims_sale_data->sale_status === 1 ? 'true' : 'false' }}"
    data-initial-view="{{ $restaurantInitialView }}" data-currency="{{ e($restaurantCurrency->symbol ?? '') }}"
    data-kitchen-url="{{ route('restaurant.kitchen.board.data') }}" data-csrf-token="{{ csrf_token() }}"
    @if(isset($lims_sale_data)) data-settlement-url="{{ route('restaurant.orders.settlement.show', $lims_sale_data->id) }}" data-payment-url="{{ route('restaurant.orders.settlement.pay', $lims_sale_data->id) }}" data-complete-url="{{ route('restaurant.orders.settlement.complete', $lims_sale_data->id) }}" data-course-url="{{ route('restaurant.orders.courses.store', $lims_sale_data->id) }}" data-transfer-url="{{ route('restaurant.orders.transfer', $lims_sale_data->id) }}" @endif>
    <nav class="pos-restaurant-subnav" aria-label="{{ $restaurantLabels['eyebrow'] }}" role="tablist">
        @foreach(['floor', 'order', 'takeaway', 'kitchen', 'settlement'] as $view)
            @php $labelKey = $view === 'order' ? 'active_order' : $view; @endphp
            <button type="button" role="tab" data-restaurant-view="{{ $view }}" aria-selected="{{ $restaurantInitialView === $view ? 'true' : 'false' }}" class="{{ $restaurantInitialView === $view ? 'is-active' : '' }}">
                {{ $restaurantLabels[$labelKey] }}
                @if($view === 'order')<span class="pos-restaurant-count" data-active-order-count>{{ isset($lims_sale_data) ? 1 : 0 }}</span>@endif
                @if($view === 'kitchen')<span class="pos-restaurant-count" data-kds-count>0</span>@endif
            </button>
        @endforeach
        @if(!$posExperience->switchingAllowed)<a href="{{ request()->fullUrlWithQuery(['experience' => 'classic', 'workflow' => 'restaurant']) }}" class="pos-restaurant-classic-link"><i class="dripicons-store"></i> {{ $restaurantLabels['classic'] }}</a>@endif
    </nav>

    <div class="pos-restaurant-workspace">
        <section class="pos-restaurant-view" data-restaurant-panel="floor" {{ $restaurantInitialView !== 'floor' ? 'hidden' : '' }}>
            <header class="pos-restaurant-pagehead">
                <div><p class="pos-restaurant-eyebrow">{{ $restaurantLabels['eyebrow'] }} · {{ $restaurantLabels['floor'] }}</p><h1 id="pos-restaurant-floor-title">{{ $restaurantLabels['floor_title'] }}</h1><p>{{ $restaurantLabels['floor_help'] }}</p></div>
                <div class="pos-restaurant-legend">@foreach(['available', 'occupied', 'preparing', 'ready'] as $state)<span><i class="is-{{ $state }}"></i>{{ $restaurantLabels[$state] }}</span>@endforeach<button type="button" class="btn btn-outline-secondary" data-restaurant-floor-refresh><i class="dripicons-clockwise"></i> {{ $restaurantLabels['refresh'] }}</button></div>
            </header>
            <div class="pos-restaurant-floorbar"><div class="pos-restaurant-zones" data-restaurant-zones aria-label="{{ $restaurantLabels['zones'] }}"></div><div class="pos-restaurant-floor__summary" aria-live="polite"><span><strong data-floor-count="available">0</strong> {{ $restaurantLabels['available'] }}</span><span><strong data-floor-count="occupied">0</strong> {{ $restaurantLabels['occupied'] }}</span><span><strong data-floor-count="ready">0</strong> {{ $restaurantLabels['ready'] }}</span></div></div>
            <div class="pos-restaurant-floor__status" data-restaurant-floor-status role="status">{{ $restaurantLabels['loading'] }}</div><div class="pos-restaurant-floor__grid" data-restaurant-floor-grid></div>
        </section>

        <section class="pos-restaurant-view pos-restaurant-order-view" data-restaurant-panel="order" {{ $restaurantInitialView !== 'order' ? 'hidden' : '' }}>
            <header class="pos-restaurant-orderhead"><div><p class="pos-restaurant-eyebrow">{{ $restaurantLabels['active_order'] }}</p><h1>{{ $restaurantLabels['order_title'] }}</h1><p>{{ $restaurantLabels['order_help'] }}</p></div></header>
            <div class="pos-restaurant-empty" data-restaurant-order-empty {{ isset($lims_sale_data) ? 'hidden' : '' }}><i class="dripicons-view-list-large"></i><h2>{{ $restaurantLabels['no_order'] }}</h2><p>{{ $restaurantLabels['no_order_help'] }}</p><button type="button" class="btn btn-primary" data-restaurant-go-floor>{{ $restaurantLabels['floor'] }}</button></div>
            @if(isset($lims_sale_data) && in_array((int) $lims_sale_data->sale_status, [5, 6], true))<div class="pos-restaurant-coursebar"><span><strong>{{ $restaurantLabels['order_locked'] }}</strong><small data-restaurant-course-status>{{ $restaurantLabels['course_status'] }}</small></span><button type="button" class="btn btn-primary" data-restaurant-course-submit disabled>{{ $restaurantLabels['course_action'] }}</button></div>@endif
            <div data-restaurant-order-mount></div>
        </section>

        <section class="pos-restaurant-view pos-restaurant-takeaway-view" data-restaurant-panel="takeaway" {{ $restaurantInitialView !== 'takeaway' ? 'hidden' : '' }}>
            <header class="pos-restaurant-pagehead"><div><p class="pos-restaurant-eyebrow">{{ $restaurantLabels['eyebrow'] }}</p><h1>{{ $restaurantLabels['takeaway_title'] }}</h1><p>{{ $restaurantLabels['takeaway_help'] }}</p></div></header>
            <div class="pos-restaurant-services">@foreach($service_list as $service) @continue(!empty($service->requires_table))<article class="pos-restaurant-service"><span><i class="{{ ($service->fulfillment_type ?? '') === 'delivery' ? 'dripicons-location' : 'dripicons-shopping-bag' }}"></i><strong>{{ $service->name }}</strong><small>{{ $restaurantLabels['offsite_help'] }}</small></span><button type="button" class="btn btn-primary" data-restaurant-service="{{ (int) $service->id }}" data-requires-table="0" data-fulfillment-type="{{ e($service->fulfillment_type ?? 'other') }}">{{ $restaurantLabels['start'] }}</button></article>@endforeach</div>
            <div data-restaurant-takeaway-mount></div>
        </section>

        <section class="pos-restaurant-view" data-restaurant-panel="kitchen" {{ $restaurantInitialView !== 'kitchen' ? 'hidden' : '' }}>
            <header class="pos-restaurant-pagehead"><div><p class="pos-restaurant-eyebrow">{{ $restaurantLabels['eyebrow'] }} · {{ $restaurantLabels['kitchen'] }}</p><h1>{{ $restaurantLabels['kitchen_title'] }}</h1><p>{{ $restaurantLabels['kitchen_help'] }}</p></div></header>
            <details class="pos-restaurant-kds" data-restaurant-kds open><summary><strong>{{ $restaurantLabels['kitchen_title'] }}</strong></summary><div class="pos-restaurant-kds__status" data-kds-status role="status"></div><div class="pos-restaurant-kds__board" data-kds-board></div></details>
        </section>

        <section class="pos-restaurant-view" data-restaurant-panel="settlement" {{ $restaurantInitialView !== 'settlement' ? 'hidden' : '' }}>
            <header class="pos-restaurant-pagehead"><div><p class="pos-restaurant-eyebrow">{{ $restaurantLabels['eyebrow'] }} · {{ $restaurantLabels['settlement'] }}</p><h1>{{ $restaurantLabels['settlement_title'] }}</h1><p>{{ $restaurantLabels['settlement_help'] }}</p></div></header>
            @if(isset($lims_sale_data))
                <div class="pos-restaurant-settlement" data-restaurant-settlement>
                    <div class="pos-settlement-heading"><span><strong>{{ $restaurantLabels['settlement_title'] }}</strong><small>{{ $restaurantLabels['settlement_help'] }}</small></span><strong data-settlement-balance>—</strong></div>
                    <div data-settlement-status role="status"></div><div class="pos-settlement-metrics" data-settlement-metrics></div>
                    <div class="pos-settlement-layout">
                        <section class="pos-settlement-order"><h2>{{ $restaurantArabic ? 'الفاتورة الحالية' : 'Current bill' }}</h2><div data-settlement-order-lines></div><footer><span>{{ $restaurantArabic ? 'الإجمالي' : 'Total' }}</span><strong data-settlement-order-total>—</strong></footer></section>
                        <section class="pos-settlement-payment"><h2>{{ $restaurantArabic ? 'حالة الطلب والدفع' : 'Order & payment status' }}</h2><div class="pos-settlement-state" data-settlement-state></div><div class="pos-settlement-ledger" data-settlement-ledger></div>
                            <div class="pos-settlement-actions"><label><span>{{ __('db.Amount') }}</span><input type="number" min="0.01" step="0.01" class="form-control" data-settlement-amount></label><label><span>{{ __('db.Payment Method') }}</span><select class="form-control" data-settlement-method><option value="1">{{ __('db.Cash') }}</option><option value="3">{{ __('db.Credit Card') }}</option></select></label><button type="button" class="btn btn-outline-primary" data-settlement-pay>{{ __('db.Add Payment') }}</button><button type="button" class="btn btn-primary" data-settlement-complete>{{ __('db.Complete Sale') }}</button></div>
                            <div class="pos-settlement-transfer"><select class="form-control" data-transfer-table aria-label="{{ $restaurantLabels['transfer_action'] }}"></select><button type="button" class="btn btn-light" data-transfer-submit disabled><i class="dripicons-swap"></i> {{ $restaurantLabels['transfer_action'] }}</button><p><i class="dripicons-warning"></i> {{ $restaurantLabels['transfer'] }}</p></div>
                            <p class="pos-settlement-classic-fallback">{{ $restaurantLabels['payment_fallback'] }} @can('sale-payment-add') @can('sales-index') <a data-restaurant-payment-fallback href="{{ url('sales').'?restaurant_payment='.$lims_sale_data->id }}">{{ $restaurantArabic ? 'فتح التحصيل الكلاسيكي لنفس الطلب' : 'Open Classic collection for this order' }}</a> @endcan @endcan</p>
                        </section>
                    </div>
                </div>
            @else<div class="pos-restaurant-empty"><i class="dripicons-card"></i><h2>{{ $restaurantLabels['no_order'] }}</h2><p>{{ $restaurantLabels['no_order_help'] }}</p></div>@endif
        </section>
    </div>
</section>
