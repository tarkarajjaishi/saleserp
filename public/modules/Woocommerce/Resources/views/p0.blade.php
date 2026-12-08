@extends('backend.layout.main')
@section('content')
<div class="container-fluid">
@include('woocommerce::includes.nav')
<h1 class="h3 mt-3">{{ __('WooCommerce P0 activity & recovery') }}</h1>
@if(session('message'))<div class="alert alert-info">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<h2 class="h5">{{ __('Connection health') }}: {{ $health }}</h2>
<p>{{ __('Receipt acceptance is not business completion. Only a committed sale reference confirms import.') }}</p>
<p>{{ __('Supported: unpaid COD and approved Woo-reported paid orders; gated absolute stock publication after local commit.') }}</p>
<p>{{ __('Woo-reported collection is not verified bank settlement. Missing payment approval or clearing configuration, refunds, cancellation and FX remain visible for review.') }}</p>
<p>{{ __('Last API probe') }}: {{ $profile->probe_at ?? __('Never') }} · {{ __('Worker heartbeat') }}: {{ $profile->heartbeat_at ?? __('Never') }} · {{ __('Business items requiring review') }}: {{ $blocked }}</p>
<p>{{ __('Receipt states') }}: @foreach($receiptCounts as $state=>$count) {{ $state }}: {{ $count }} @endforeach</p>
<form method="post" action="{{ route('woocommerce.p0.probe') }}">@csrf<button class="btn btn-outline-primary">{{ __('Test read connection') }}</button></form>
</div></div>
<details class="card p-3"><summary>{{ __('Configure processing — explicit actor and credit policy') }}</summary>
<form method="post" action="{{ route('woocommerce.p0.configure') }}">@csrf
<input type="hidden" name="expected_version" value="{{ $profile->version ?? 0 }}">
<label>{{ __('Dedicated actor ID') }} <input name="actor_id" type="number" min="1" required value="{{ $profile->actor_id ?? '' }}"></label>
<label>{{ __('UTC cutover') }} <input name="cutover_at" type="datetime-local" required value="{{ $profile ? \Carbon\Carbon::parse($profile->cutover_at)->format('Y-m-d\TH:i') : now('UTC')->format('Y-m-d\TH:i') }}"></label>
<label>{{ __('New customer COD credit limit') }} <input name="cod_credit_limit" type="number" min="0" step="0.01" required value="{{ $profile->cod_credit_limit ?? 0 }}"></label>
<label><input type="checkbox" name="allow_customer_creation" value="1" @checked($profile?->allow_customer_creation)> {{ __('Allow validated regular customer creation') }}</label>
<label><input type="checkbox" name="enabled" value="1" @checked($profile?->enabled)> {{ __('Enable order processing') }}</label>
<label><input type="checkbox" name="stock_enabled" value="1" @checked($profile?->stock_enabled)> {{ __('Enable gated stock publication') }}</label>
<label><input type="checkbox" name="quiet_window_reviewed" value="1"> {{ __('I reviewed open orders and inventory during a controlled checkout quiet window') }}</label>
<label>{{ __('Review reason') }} <input name="reason" required maxlength="191"></label><button class="btn btn-primary">{{ __('Save configuration / pause') }}</button>
</form></details>
<details class="card p-3"><summary>{{ __('Approve an explicit product / variation mapping') }}</summary>
<p>{{ __('Use exact SKU and base unit. Existing mappings cannot be silently reassigned. Review stock ownership and open orders before baseline approval.') }}</p>
<form method="post" action="{{ route('woocommerce.p0.mapping') }}">@csrf
@foreach(['remote_product_id','remote_variation_id','product_id','product_variant_id','unit_id','safety_buffer'] as $field)
<label>{{ __(ucwords(str_replace('_',' ',$field))) }} <input name="{{ $field }}" type="number" min="0" required value="0"></label>
@endforeach
<label>{{ __('Exact remote SKU') }} <input name="remote_sku" required maxlength="191"></label>
<label><input type="checkbox" name="baseline_reviewed" value="1"> {{ __('I reviewed inventory ownership and all pre-cutover/open orders') }}</label>
<label>{{ __('Review reason') }} <input name="reason" required maxlength="191"></label><button class="btn btn-primary">{{ __('Validate and approve mapping') }}</button>
</form></details>
<div class="card p-3"><h2 class="h5">{{ __('Business orders') }}</h2>
<form method="post" action="{{ route('woocommerce.p0.retry') }}">@csrf
<label>{{ __('Woo order ID') }} <input name="order_id" type="number" min="1" required></label><label>{{ __('Retry/import reason') }} <input name="reason" required maxlength="191"></label><button class="btn btn-outline-primary">{{ __('Fetch current order and process safely') }}</button></form>
<div class="table-responsive"><table class="table"><thead><tr><th>{{ __('Woo ID') }}</th><th>{{ __('Business state') }}</th><th>{{ __('Collection / settlement') }}</th><th>{{ __('Reason / recovery') }}</th><th>{{ __('Local sale') }}</th><th>{{ __('Attempts') }}</th><th>{{ __('Observed') }}</th></tr></thead><tbody>
@foreach($orders as $order)<tr><td>{{ $order->remote_id }}</td><td>{{ $order->state }}</td><td>{{ $order->payment_state }}<br>{{ __('Bank settlement') }}: {{ $order->settlement_state }}<br>{{ $order->payment_result['provider'] ?? '' }} {{ $order->payment_result['payment_reference'] ?? '' }}</td><td>{{ $order->code }}<br>{{ $order->message }}</td><td>{{ $order->result['reference'] ?? '—' }}</td><td>{{ $order->attempts }}</td><td>{{ $order->observed_at }}</td></tr>@endforeach
</tbody></table></div>{{ $orders->links() }}</div>
<div class="card p-3"><h2 class="h5">{{ __('Stock mappings and publication') }}</h2><p>{{ __('Divergence never changes local inventory. Unresolved order demand blocks remote publication.') }}</p>
<div class="table-responsive"><table class="table"><thead><tr><th>{{ __('Mapping') }}</th><th>{{ __('Remote identity') }}</th><th>{{ __('Local identity') }}</th><th>{{ __('Publication state') }}</th><th>{{ __('Recovery') }}</th></tr></thead><tbody>
@foreach($maps as $map)@php($work=$stock->firstWhere('mapping_id',$map->id))<tr><td>{{ $map->id }} / {{ $map->remote_sku }}</td><td>{{ $map->remote_product_id }} / {{ $map->remote_variation_id }}</td><td>{{ $map->product_id }} / {{ $map->product_variant_id }}</td><td>{{ $work->state ?? 'pending' }} · {{ $work->code ?? '' }}<br>{{ __('Generation') }} {{ $work->generation ?? 0 }} / {{ $work->published_generation ?? 0 }}<br>{{ __('Observed / desired') }} {{ $work->observed_qty ?? '—' }} / {{ $work->target_qty ?? '—' }}</td><td><form method="post" action="{{ route('woocommerce.p0.stock') }}">@csrf<input type="hidden" name="mapping_id" value="{{ $map->id }}"><input name="reason" required placeholder="{{ __('Review reason') }}"><button class="btn btn-sm btn-outline-primary">{{ __('Recheck / retry') }}</button></form>
<details><summary>{{ __('Review changed baseline') }}</summary><form method="post" action="{{ route('woocommerce.p0.baseline') }}">@csrf
<input type="hidden" name="mapping_id" value="{{ $map->id }}"><input type="hidden" name="expected_version" value="{{ $map->version }}">
<p>{{ __('Pause stock publication first. Resolve open orders and establish inventory ownership before reviewing drift.') }}</p>
<label><input type="checkbox" name="quiet_window_reviewed" value="1" required>{{ __('Inventory and open orders reviewed during checkout quiet window') }}</label>
<label>{{ __('Review reason') }}<input name="reason" required maxlength="191"></label><button class="btn btn-sm btn-outline-secondary">{{ __('Record reviewed remote baseline') }}</button></form></details>
</td></tr>@endforeach
</tbody></table></div></div>
<div class="card p-3"><h2 class="h5">{{ __('Order reconciliation checkpoints') }}</h2><form method="post" action="{{ route('woocommerce.p0.scan') }}">@csrf<button class="btn btn-outline-primary">{{ __('Start bounded scan') }}</button></form>
@foreach($scans as $scan)<p>#{{ $scan->id }} {{ $scan->state }} · {{ __('Next page') }} {{ $scan->next_page }} · {{ $scan->code }}</p>@if($scan->state!=='complete')<form method="post" action="{{ route('woocommerce.p0.scan') }}">@csrf<input name="scan_id" type="hidden" value="{{ $scan->id }}"><button class="btn btn-sm btn-outline-primary">{{ __('Resume scan') }}</button></form>@endif @endforeach
</div></div>
@endsection
