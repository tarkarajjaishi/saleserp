@props(['icon', 'label', 'value', 'url' => null, 'isAddress' => false])

<div class="flex items-start gap-3 text-[var(--vcard-text)] group">
    <div class="mt-0.5 flex-shrink-0 bg-[var(--vcard-background)] p-2 rounded-full text-[var(--vcard-muted)] group-hover:text-[var(--vcard-accent)] transition-colors border border-[var(--vcard-border)]">
        {!! $icon !!}
    </div>
    <div class="flex flex-col flex-1 min-w-0">
        @if($label)
            <span class="text-xs uppercase tracking-wider text-[var(--vcard-muted)] font-semibold">{{ $label }}</span>
        @endif
        @if($url)
            <a href="{{ $url }}" {!! str_starts_with($url, 'http') ? 'target="_blank" rel="noopener noreferrer"' : '' !!} class="text-sm font-medium hover:text-[var(--vcard-accent)] {{ $isAddress ? 'whitespace-pre-line break-words' : 'break-all' }} focus:outline-none focus:underline">
                <bdi dir="{{ in_array($label, ['Phone', 'WhatsApp', 'Email']) ? 'ltr' : 'auto' }}">{{ $value }}</bdi>
            </a>
        @else
            <span class="text-sm font-medium {{ $isAddress ? 'whitespace-pre-line break-words' : 'break-all' }}">
                <bdi dir="{{ in_array($label, ['Phone', 'WhatsApp', 'Email']) ? 'ltr' : 'auto' }}">{{ $value }}</bdi>
            </span>
        @endif
    </div>
</div>
