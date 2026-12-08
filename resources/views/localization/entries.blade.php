        @forelse($entries as $entry)
        <div class="border rounded p-3 mb-3" data-translation-card>
            <div class="d-flex justify-content-between flex-wrap mb-2"><small class="text-muted text-break">{{ $entry->kind === 'json' ? $entry->key : ($entry->namespace === '*' ? '' : $entry->namespace.'::').$entry->group.'.'.$entry->key }}</small><span><span data-entry-customized class="badge badge-primary {{ $entry->customized ? '' : 'd-none' }}">{{ __('Customized') }}</span> <span data-entry-review class="badge badge-warning {{ $entry->needs_review ? '' : 'd-none' }}">{{ __('Needs review') }}</span></span></div>
            <div class="row"><div class="col-md-5 mb-3"><strong>{{ __('English source') }}</strong><p class="text-break">{{ $entry->source }}</p><strong>{{ __('Provided translation') }}</strong><p class="text-muted text-break mb-0" dir="{{ $language->direction }}">{{ $entry->supplied_value ?? __('Uses English fallback') }}</p></div>
                <div class="col-md-7"><form method="POST" action="{{ route('language.translations.update') }}" data-translation-entry>@csrf
                    <input type="hidden" name="id" value="{{ $entry->id }}"><input type="hidden" name="version" value="{{ $entry->version }}">
                    <input type="hidden" name="q" value="{{ request('q') }}"><input type="hidden" name="page" value="{{ request('page', 1) }}">
                    <label for="translation-value-{{ $entry->id }}">{{ __('Your translation') }}</label>
                    <textarea id="translation-value-{{ $entry->id }}" class="form-control mb-2" dir="{{ $language->direction }}" name="value" rows="2" maxlength="10000">{{ old('id') == $entry->id ? old('value') : ($entry->customized ? $entry->custom_value : $entry->supplied_value) }}</textarea>
                    <button class="btn btn-sm btn-primary">{{ __('Save') }}</button><button class="btn btn-sm btn-outline-secondary" name="reset" value="1">{{ __('Reset to provided') }}</button>
                    <small class="text-muted d-block mt-2">{{ __('A blank value uses the English fallback.') }}</small>
                    @if(\App\Localization\TranslationValueValidator::tokens($entry->source))<small class="d-block text-muted">{{ __('Keep placeholders') }}: {{ implode(', ', \App\Localization\TranslationValueValidator::tokens($entry->source)) }}</small>@endif
                    <p class="small mt-2 mb-0" role="status" aria-live="polite" data-entry-feedback></p>
                </form></div>
            </div>
        </div>
        @empty<p>{{ __('No translations match your search.') }}</p>@endforelse
        {{ $entries->links('pagination::bootstrap-4') }}
