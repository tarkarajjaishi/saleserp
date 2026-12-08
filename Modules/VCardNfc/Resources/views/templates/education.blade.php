@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-stone-50 text-stone-900 vcard-template-education font-serif pb-16">
    <style>
        .edu-border-accent { border-color: #78350f; } /* Warm Amber / Bookbinding Accent */
        .edu-text-accent { color: #92400e; }
        .edu-bg-accent { background-color: #fffbeb; }
        .font-sans-alt { font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
    </style>

    <div class="max-w-2xl mx-auto px-4 pt-8 sm:pt-12">

        <!-- Education Masthead Card -->
        <div class="bg-white rounded-xl shadow-md border border-stone-200 overflow-hidden">
            <!-- Subtle top accent -->
            <div class="h-3 bg-gradient-to-r from-amber-800 via-amber-900 to-stone-900"></div>

            <div class="p-6 sm:p-10">
                <!-- Header / Identity -->
                <div class="flex flex-col sm:flex-row gap-6 items-start sm:items-center">
                    @if($vcard->profile_photo_url)
                        <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 sm:w-28 sm:h-28 rounded-lg object-cover border-2 border-stone-300 shadow-sm shrink-0">
                    @else
                        <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-lg bg-stone-100 border-2 border-stone-300 shadow-sm shrink-0 flex items-center justify-center text-3xl text-amber-900 font-bold font-serif">
                            {{ mb_strtoupper(mb_substr($vcard->name, 0, 1)) }}
                        </div>
                    @endif

                    <div class="flex-1 min-w-0">
                        <div class="inline-block text-xs font-sans-alt font-semibold text-amber-800 uppercase tracking-widest bg-amber-50 px-2.5 py-1 rounded border border-amber-200/80 mb-2">
                            Education
                        </div>
                        <h1 class="text-3xl sm:text-4xl font-normal text-stone-900 leading-tight tracking-tight">{{ $vcard->name }}</h1>
                        @if($vcard->title)
                            <p class="text-base text-amber-900 font-medium mt-1 font-sans-alt">{{ $vcard->title }}</p>
                        @endif
                        @if($vcard->company)
                            <p class="text-sm text-stone-600 font-sans-alt mt-0.5">{{ $vcard->company }}</p>
                        @endif
                    </div>
                </div>

                <!-- Profile overview -->
                @if($vcard->bio)
                    <div class="mt-6 pt-6 border-t border-stone-200 text-stone-700 leading-relaxed text-sm sm:text-base italic">
                        &ldquo;{{ $vcard->bio }}&rdquo;
                    </div>
                @endif

                <!-- Understated Actions Bar -->
                <div class="grid grid-cols-2 gap-3 mt-8 pt-6 border-t border-stone-200 font-sans-alt text-xs uppercase tracking-wider">
                    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex items-center justify-center gap-2 bg-stone-900 hover:bg-stone-800 text-white font-semibold py-3 px-4 rounded-lg transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Save Contact</span>
                    </a>
                    <button type="button" class="vcard-qr-trigger flex items-center justify-center gap-2 bg-amber-50 hover:bg-amber-100 text-amber-900 font-semibold py-3 px-4 rounded-lg border border-amber-200 transition-colors">
                        <svg class="w-4 h-4 text-amber-800" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                        <span>Share QR</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Contact Details -->
        <div class="mt-6 space-y-3 font-sans-alt">
            @if($vcard->email)
                <a href="mailto:{{ $vcard->email }}" class="flex items-center gap-4 p-4 rounded-xl bg-white shadow-sm border border-stone-200 hover:border-amber-700 transition-colors group">
                    <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-900 flex items-center justify-center group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Email</p>
                        <p class="text-sm font-medium text-stone-900 truncate"><bdi dir="ltr">{{ $vcard->email }}</bdi></p>
                    </div>
                </a>
            @endif

            @if($vcard->phone)
                <a href="tel:{{ $vcard->phone }}" class="flex items-center gap-4 p-4 rounded-xl bg-white shadow-sm border border-stone-200 hover:border-amber-700 transition-colors group">
                    <div class="w-10 h-10 rounded-lg bg-stone-100 text-stone-700 flex items-center justify-center group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Office Phone</p>
                        <p class="text-sm font-medium text-stone-900 truncate"><bdi dir="ltr">{{ $vcard->phone }}</bdi></p>
                    </div>
                </a>
            @endif

            @if($vcard->whatsapp)
                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-xl bg-white shadow-sm border border-stone-200 hover:border-emerald-600 transition-colors group">
                    <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-800 flex items-center justify-center group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-1.157 4.228 4.225-1.115z"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">WhatsApp</p>
                        <p class="text-sm font-medium text-stone-900 truncate"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></p>
                    </div>
                </a>
            @endif

            @if($vcard->website)
                <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-xl bg-white shadow-sm border border-stone-200 hover:border-amber-700 transition-colors group">
                    <div class="w-10 h-10 rounded-lg bg-amber-50 text-amber-900 flex items-center justify-center group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Website</p>
                        <p class="text-sm font-medium text-stone-900 truncate">{{ $vcard->website }}</p>
                    </div>
                </a>
            @endif

            @if($vcard->address)
                <div class="flex items-center gap-4 p-4 rounded-xl bg-white shadow-sm border border-stone-200">
                    <div class="w-10 h-10 rounded-lg bg-stone-100 text-stone-600 flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Location</p>
                        <p class="text-sm font-medium text-stone-900 whitespace-pre-wrap">{{ $vcard->address }}</p>
                    </div>
                </div>
            @endif
        </div>

        <!-- Social Networks -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="mt-8 font-sans-alt">
                <p class="text-xs font-semibold text-stone-400 uppercase tracking-widest mb-3 text-center">Social Networks</p>
                <div class="flex justify-center gap-3 flex-wrap">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 rounded-full bg-white shadow-sm border border-stone-200 flex items-center justify-center text-stone-700 hover:border-amber-800 hover:text-amber-900 transition-colors">
                            <span class="sr-only">{{ $social->platform }}</span>
                            @if($social->platform === 'linkedin')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                            @elseif($social->platform === 'twitter' || $social->platform === 'x')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.008 5.925H5.034z"/></svg>
                            @else
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Expertise and services -->
        @if($vcard->services && $vcard->services->count() > 0)
            <div class="mt-10">
                <div class="flex items-center gap-3 mb-4">
                    <h2 class="text-sm font-sans-alt font-bold text-amber-900 uppercase tracking-widest">Expertise &amp; Services Index</h2>
                    <div class="flex-1 h-px bg-stone-300"></div>
                </div>

                <div class="space-y-4">
                    @foreach($vcard->services as $service)
                        <div class="bg-white rounded-xl shadow-sm border border-stone-200 overflow-hidden p-5 flex flex-col sm:flex-row gap-5 items-start">
                            @if($service->image)
                                <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full sm:w-32 h-32 rounded-lg object-cover shrink-0 border border-stone-200">
                            @endif
                            <div class="flex-1 min-w-0">
                                <h3 class="text-lg font-bold text-stone-900 mb-1 font-serif">{{ $service->title }}</h3>
                                @if($service->description)
                                    <p class="text-stone-600 text-xs sm:text-sm font-sans-alt leading-relaxed mb-3">{{ $service->description }}</p>
                                @endif
                                @if($service->price || $service->url)
                                    <div class="flex items-center justify-between pt-2 border-t border-stone-100 font-sans-alt text-xs">
                                        @if($service->price)
                                            <span class="font-bold text-stone-800">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                        @endif
                                        @if($service->url)
                                            <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto font-semibold text-amber-900 hover:underline inline-flex items-center gap-1">
                                                <span>View Details</span>
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Footer -->
                    <div class="mt-12 text-center text-stone-500 text-xs font-sans-alt">
                <p>Powered by <span class="text-stone-700 font-semibold">{{ app_identity() }}</span></p>
            </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
