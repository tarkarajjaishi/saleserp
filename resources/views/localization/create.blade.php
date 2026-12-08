@extends('backend.layout.main')
@section('content')
<section class="container-fluid"><div class="card mx-auto" style="max-width: 720px">
    <div class="card-header"><h2 class="h4 mb-1">{{ __('Add Language') }}</h2><p class="text-muted mb-0">{{ __('Select a provided language to add its translations.') }}</p></div>
    <div class="card-body">
        @include('localization.messages')
        @if(count($available))
        <form method="POST" action="{{ route('languages.store') }}" id="language-install-form">@csrf
            <div class="form-group"><label for="provided-locale">{{ __('Language') }}</label>
                <select class="form-control selectpicker" data-live-search="true" name="locale" id="provided-locale" required>
                    <option value="">{{ __('Select a language') }}</option>
                    @foreach($available as $locale => $metadata)<option value="{{ $locale }}" {{ old('locale') === $locale ? 'selected' : '' }}>{{ $metadata['name'] }} — {{ $metadata['native_name'] }}</option>@endforeach
                </select>
                <small class="form-text text-muted">{{ __('Only provided languages can be added. You can edit their translations afterwards.') }}</small>
            </div>
            <button class="btn btn-primary" id="install-language-button">{{ __('Add Language') }}</button>
            <a class="btn btn-outline-secondary" href="{{ route('languages') }}">{{ __('Back') }}</a>
            <p id="language-install-progress" role="status" class="mt-3 mb-0" hidden>{{ __('Adding translations. Please wait…') }}</p>
        </form>
        @else
            <p>{{ __('All provided languages have been added.') }}</p><a class="btn btn-outline-primary" href="{{ route('languages') }}">{{ __('Back') }}</a>
        @endif
    </div>
</div></section>
@endsection
@push('scripts')
<script>document.getElementById('language-install-form')?.addEventListener('submit', function () { document.getElementById('install-language-button').disabled = true; document.getElementById('language-install-progress').hidden = false; });</script>
@endpush
