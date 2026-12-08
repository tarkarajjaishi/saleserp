@props(['vcard', 'size' => 'h-32 w-32'])

<div class="relative {{ $size }} mx-auto">
    @if($vcard->profile_photo)
        <img
            src="{{ $vcard->profile_photo_url }}"
            alt="{{ $vcard->name }}"
            class="h-full w-full rounded-full object-cover border-4 border-[var(--vcard-surface)] shadow-lg"
        >
    @else
        <div class="flex h-full w-full items-center justify-center rounded-full bg-[var(--vcard-primary)] text-white text-4xl sm:text-5xl font-bold border-4 border-[var(--vcard-surface)] shadow-lg">
            {{ mb_strtoupper(mb_substr($vcard->name, 0, 1)) }}
        </div>
    @endif
</div>
