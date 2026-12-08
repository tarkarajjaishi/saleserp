@props(['links', 'variant' => 'default'])

@if($links->isNotEmpty())
    @if($variant === 'default')
        <div class="flex flex-wrap justify-center gap-3">
            @foreach($links as $link)
                <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ ucfirst($link->platform) }}" class="h-12 w-12 rounded-full bg-[var(--vcard-surface)] flex items-center justify-center text-[var(--vcard-muted)] hover:bg-[var(--vcard-primary)] hover:text-white transition-colors border border-[var(--vcard-border)] shadow-sm focus:outline-none focus:ring-2 focus:ring-[var(--vcard-accent)] focus:ring-offset-2">
                    @include('vcardnfc::public.components.social-icon', ['platform' => $link->platform])
                </a>
            @endforeach
        </div>
    @elseif($variant === 'compact')
        <div class="flex flex-wrap gap-2">
            @foreach($links as $link)
                <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ ucfirst($link->platform) }}" class="text-[var(--vcard-muted)] hover:text-[var(--vcard-accent)] transition-colors p-1">
                    @include('vcardnfc::public.components.social-icon', ['platform' => $link->platform])
                </a>
            @endforeach
        </div>
    @endif
@endif
