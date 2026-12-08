<div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between" role="region" aria-label="{{ __('Active report scope') }}">
    <div class="mr-2"><strong>{{ __('Active scope') }}</strong><div id="{{ $contextId }}-summary" class="small" aria-live="polite"></div></div>
    <a href="{{ url()->current() }}?context_reset=1" id="{{ $contextId }}-reset" class="btn btn-sm btn-outline-secondary">{{ __('Reset report context') }}</a>
</div>
