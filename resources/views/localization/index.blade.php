@extends('backend.layout.main')
@section('content')
<section class="container-fluid">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <div><h2 class="h4 mb-1">{{ __('Languages & Translations') }}</h2><p class="text-muted mb-0">{{ __('Manage your installed languages and translation values.') }}</p></div>
            <a class="btn btn-primary" href="{{ route('languages.create') }}">{{ __('Add Language') }}</a>
        </div>
        <div class="card-body">
            @include('localization.messages')
            <div class="table-responsive"><table class="table">
                <thead><tr><th>{{ __('Language') }}</th><th>{{ __('Coverage') }}</th><th>{{ __('Status') }}</th><th>{{ __('Actions') }}</th></tr></thead>
                <tbody>
                @forelse($languages as $language)
                    <tr><td><strong>{{ $language->name }}</strong><div class="text-muted">{{ $language->native_name }} · {{ $language->locale }}</div></td>
                        <td>{{ $language->translated }} / {{ $language->total }} <span class="text-muted">({{ $language->total ? round($language->translated / $language->total * 100) : 0 }}%)</span></td>
                        <td><span class="badge {{ $language->enabled ? 'badge-success' : 'badge-secondary' }}">{{ $language->enabled ? __('Active') : __('Disabled') }}</span> @if($language->locale === $defaultLocale)<span class="badge badge-primary">{{ __('Default') }}</span>@endif</td>
                        <td><div class="d-flex flex-wrap" style="gap: .5rem">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('languages.translations.index', $language->locale) }}">{{ __('Edit Translations') }}</a>
                            @if($language->enabled && $language->locale !== $defaultLocale)
                            <form method="POST" action="{{ route('languages.default') }}">@csrf<input type="hidden" name="locale" value="{{ $language->locale }}"><button class="btn btn-sm btn-outline-secondary">{{ __('Set Default') }}</button></form>
                            @endif
                            @if($language->locale !== 'en' && $language->locale !== $defaultLocale)
                            <form method="POST" action="{{ route('language.delete') }}">@csrf<input type="hidden" name="locale" value="{{ $language->locale }}"><input type="hidden" name="enabled" value="{{ $language->enabled ? '0' : '1' }}"><button class="btn btn-sm btn-outline-secondary">{{ $language->enabled ? __('Disable') : __('Enable') }}</button></form>
                            @endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="4">{{ __('English translations have not been initialized.') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <p class="text-muted mb-0">{{ __('English remains available as the fallback language. Disabling a language keeps your edits.') }}</p>
            <p class="text-muted mt-2 mb-0">{{ __('Default Language is the starting language for users without a valid personal selection. It keeps existing personal choices; English remains the fallback.') }}</p>
        </div>
    </div>
</section>
@endsection
