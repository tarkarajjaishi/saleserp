@props(['service'])
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

<div class="bg-[var(--vcard-surface)] overflow-hidden rounded-2xl shadow-sm border border-[var(--vcard-border)] hover:shadow-md transition-shadow h-full flex flex-col">
    @if($service->image)
        <div class="relative w-full aspect-video bg-gray-100 shrink-0">
            <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="absolute inset-0 w-full h-full object-cover">
        </div>
    @endif
    <div class="p-5 flex flex-col flex-1">
        <h3 class="text-base font-bold text-[var(--vcard-primary-strong)] mb-2 break-words">{{ $service->title }}</h3>
        <div class="text-sm text-[var(--vcard-muted)] leading-relaxed flex-1 break-words whitespace-pre-line">{{ $service->description }}</div>
        @if(\Modules\VCardNfc\Support\ProfileData::http($service->url))
            <div class="mt-4 pt-4 border-t border-[var(--vcard-border)]">
                <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center text-sm font-semibold text-[var(--vcard-primary)] hover:text-[var(--vcard-primary-strong)]">
                    Learn More
                    <svg class="ml-1 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                </a>
            </div>
        @endif
    </div>
</div>
