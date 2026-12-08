@php($issuedContext = is_string($context) ? json_decode($context, true) : $context)
<small class="d-block text-muted">
    @if($issuedContext)
        {{ app()->getLocale() === 'ar' ? 'موقع الإصدار:' : 'Issued at:' }}
        {{ $issuedContext['table'] ?? $issuedContext['service'] ?? '—' }}
    @else
        {{ app()->getLocale() === 'ar' ? 'موقع الإصدار القديم غير مسجل' : 'Legacy issued location not recorded' }}
    @endif
</small>
