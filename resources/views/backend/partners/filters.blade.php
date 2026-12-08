<div class="partner-filters" role="search" aria-label="{{ $pt('activity') }}">
    <div class="partner-search"><label for="partner-search">{{ $pt('search') }}</label><input id="partner-search" class="form-control" type="search" autocomplete="off"></div>
    <div class="partner-date-filter">
        <label for="partner-date-range">{{ __('db.date') }}</label>
        <input id="partner-date-range" class="daterangepicker-field form-control" type="text" autocomplete="off" readonly>
        <input id="partner-from" type="hidden">
        <input id="partner-to" type="hidden">
    </div>
    <button type="button" id="partner-reset" class="btn btn-outline-secondary">{{ $pt('reset') }}</button>
</div>
<p class="partner-hint">{{ $pt('filter_hint') }}</p>
<div id="partner-status" role="status" aria-live="polite" class="partner-status" hidden><span></span> <button type="button" id="partner-retry" class="btn btn-sm btn-outline-danger" hidden>{{ $pt('retry') }}</button></div>
