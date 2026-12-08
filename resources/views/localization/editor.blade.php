@extends('backend.layout.main')
@section('content')
<section class="container-fluid"><div class="card">
    <div class="card-header d-flex justify-content-between align-items-center"><div><h2 class="h4 mb-1">{{ __('Edit Translations') }} · {{ $language->name }}</h2><p class="text-muted mb-0">{{ __('Edit values, keep placeholders, or reset to the provided translation.') }}</p></div><a class="btn btn-outline-secondary" href="{{ route('languages') }}">{{ __('Back') }}</a></div>
    <div class="card-body">
        @include('localization.messages')
        <form method="GET" class="row mb-2" id="translation-search-form" data-loading="{{ __('Loading…') }}" data-error="{{ __('Something went wrong') }}" data-saved="{{ __('Translation saved.') }}" data-conflict="{{ __('This translation changed. Reload before saving.') }}" action="{{ route('languages.translations.index', ['language' => $language->locale]) }}">
            <div class="col-md-10 form-group"><label for="translation-query">{{ __('Search') }}</label><input class="form-control" id="translation-query" name="q" value="{{ request('q') }}" maxlength="200"></div>
            <div class="col-md-2 d-flex align-items-end form-group"><button class="btn btn-primary w-100">{{ __('Search') }}</button></div>
        </form>
        <p id="translation-search-status" class="text-muted small mb-3" role="status" aria-live="polite"></p>
        <div id="translation-results" aria-busy="false">@include('localization.entries')</div>
    </div>
</div></section>
@endsection
@push('scripts')
<script src="{{ global_asset('js/localization-editor.js') }}"></script>
@endpush
