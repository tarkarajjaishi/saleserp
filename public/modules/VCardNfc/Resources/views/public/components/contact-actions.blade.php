@props(['vcard', 'variant' => 'primary'])

@if($variant === 'primary')
<div class="flex flex-col sm:flex-row gap-3">
    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex-1 flex justify-center items-center gap-2 rounded-xl bg-[var(--vcard-primary)] px-4 py-3.5 text-sm font-bold text-white shadow-md hover:bg-[var(--vcard-primary-strong)] hover:-translate-y-0.5 transition-all focus:outline-none focus:ring-2 focus:ring-[var(--vcard-accent)] focus:ring-offset-2">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
        </svg>
        Save Contact
    </a>
    <button type="button" class="vcard-qr-trigger sm:w-auto w-full flex justify-center items-center rounded-xl bg-[var(--vcard-surface)] px-4 py-3.5 text-sm font-bold text-[var(--vcard-text)] shadow-sm hover:bg-[var(--vcard-background)] border border-[var(--vcard-border)] hover:border-[var(--vcard-muted)] transition-all focus:outline-none focus:ring-2 focus:ring-[var(--vcard-accent)] focus:ring-offset-2" aria-label="Show QR Code">
        <svg class="h-5 w-5 mr-2 sm:mr-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
        </svg>
        <span class="sm:hidden">Share via QR</span>
    </button>
</div>
@endif
