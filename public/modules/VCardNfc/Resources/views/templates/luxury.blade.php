@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-stone-950 text-stone-100 vcard-template-luxury font-serif pb-20">
    <style>
        .luxury-border { border-color: rgba(255, 255, 255, 0.12); }
        .luxury-bg-card { background-color: #09090b; }
    </style>

    <div class="max-w-xl mx-auto sm:py-8 sm:px-4">

        <!-- Main Editorial Card -->
        <div class="bg-black sm:rounded-none border border-stone-800/80 shadow-2xl overflow-hidden">

            <!-- Full-Bleed Cover Hero -->
            <div class="h-56 sm:h-64 bg-stone-900 relative overflow-hidden">
                @if($vcard->cover_image_url)
                    <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover grayscale opacity-90">
                    <div class="absolute inset-0 bg-gradient-to-t from-black via-black/40 to-transparent"></div>
                @else
                    <div class="w-full h-full bg-gradient-to-b from-stone-900 to-black flex items-center justify-center border-b border-stone-800/60">
                        <div class="w-16 h-16 rounded-full border border-stone-700/60 flex items-center justify-center">
                            <span class="text-xl font-serif text-stone-500 font-light">V</span>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Identity Header -->
            <div class="px-6 sm:px-8 pb-8 pt-0 relative">
                <div class="-mt-16 sm:-mt-20 mb-6 flex justify-between items-end">
                    <div class="relative">
                        @if($vcard->profile_photo_url)
                            <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-28 h-28 sm:w-32 sm:h-32 object-cover border-2 border-black shadow-2xl">
                        @else
                            <div class="w-28 h-28 sm:w-32 sm:h-32 bg-stone-900 border-2 border-black shadow-2xl flex items-center justify-center text-4xl font-serif font-light text-stone-300">
                                {{ mb_strtoupper(mb_substr($vcard->name, 0, 1)) }}
                            </div>
                        @endif
                    </div>
                </div>

                <h1 class="text-3xl sm:text-4xl font-serif font-normal text-white tracking-wide uppercase">{{ $vcard->name }}</h1>
                @if($vcard->title)
                    <p class="text-stone-400 font-sans text-xs tracking-widest uppercase mt-2 font-medium">{{ $vcard->title }}</p>
                @endif
                @if($vcard->company)
                    <p class="text-stone-500 font-sans text-xs tracking-widest uppercase mt-1">{{ $vcard->company }}</p>
                @endif

                @if($vcard->bio)
                    <div class="mt-6 pt-6 border-t border-stone-800/80 text-stone-300 text-sm leading-relaxed font-serif font-light italic">
                        &ldquo;{{ $vcard->bio }}&rdquo;
                    </div>
                @endif

                <!-- Restrained Primary Action Dock -->
                <div class="grid grid-cols-2 gap-4 mt-8 font-sans">
                    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex items-center justify-center gap-2 bg-stone-100 hover:bg-white text-black font-semibold py-3.5 px-4 transition-all text-xs uppercase tracking-widest">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Save Contact</span>
                    </a>
                    <button type="button" class="vcard-qr-trigger flex items-center justify-center gap-2 bg-stone-900 hover:bg-stone-800 text-stone-200 font-semibold py-3.5 px-4 border border-stone-800 transition-all text-xs uppercase tracking-widest">
                        <svg class="w-4 h-4 text-stone-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                        <span>Share QR</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Contact Directory -->
        @if($vcard->phone || $vcard->whatsapp || $vcard->email || $vcard->website || $vcard->address)
            <div class="mt-6 bg-black border border-stone-800/80 divide-y divide-stone-900 font-sans">
                @if($vcard->phone)
                    <a href="tel:{{ $vcard->phone }}" class="flex items-center justify-between p-4 hover:bg-stone-950 transition-colors group">
                        <span class="text-xs font-semibold text-stone-500 uppercase tracking-widest">Phone</span>
                        <span class="text-sm font-light text-stone-200 group-hover:text-white truncate"><bdi dir="ltr">{{ $vcard->phone }}</bdi></span>
                    </a>
                @endif

                @if($vcard->whatsapp)
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between p-4 hover:bg-stone-950 transition-colors group">
                        <span class="text-xs font-semibold text-stone-500 uppercase tracking-widest">WhatsApp</span>
                        <span class="text-sm font-light text-stone-200 group-hover:text-emerald-400 truncate"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></span>
                    </a>
                @endif

                @if($vcard->email)
                    <a href="mailto:{{ $vcard->email }}" class="flex items-center justify-between p-4 hover:bg-stone-950 transition-colors group">
                        <span class="text-xs font-semibold text-stone-500 uppercase tracking-widest">Email</span>
                        <span class="text-sm font-light text-stone-200 group-hover:text-white truncate"><bdi dir="ltr">{{ $vcard->email }}</bdi></span>
                    </a>
                @endif

                @if($vcard->website)
                    <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between p-4 hover:bg-stone-950 transition-colors group">
                        <span class="text-xs font-semibold text-stone-500 uppercase tracking-widest">Website</span>
                        <span class="text-sm font-light text-stone-200 group-hover:text-white truncate">{{ $vcard->website }}</span>
                    </a>
                @endif

                @if($vcard->address)
                    <div class="flex items-start justify-between p-4">
                        <span class="text-xs font-semibold text-stone-500 uppercase tracking-widest mt-0.5">Location</span>
                        <span class="text-sm font-light text-stone-200 text-right whitespace-pre-wrap">{{ $vcard->address }}</span>
                    </div>
                @endif
            </div>
        @endif

        <!-- Social Networks -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="mt-8 font-sans text-center">
                <p class="text-xs font-semibold text-stone-600 uppercase tracking-widest mb-4">Social Presence</p>
                <div class="flex justify-center gap-4 flex-wrap">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 border border-stone-800 flex items-center justify-center text-stone-400 hover:text-white hover:border-stone-500 transition-all">
                            <span class="sr-only">{{ $social->platform }}</span>
                            @if($social->platform === 'instagram')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                            @elseif($social->platform === 'linkedin')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                            @else
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Services Catalogue -->
        @if($vcard->services && $vcard->services->count() > 0)
            <div class="mt-10 font-sans">
                <p class="text-xs font-semibold text-stone-500 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <span class="w-1.5 h-1.5 bg-stone-400 rounded-full"></span>
                    <span>Catalogue & Services</span>
                </p>

                <div class="space-y-4">
                    @foreach($vcard->services as $service)
                        <div class="bg-black border border-stone-800/80 overflow-hidden flex flex-col sm:flex-row">
                            @if($service->image)
                                <div class="sm:w-1/3 h-40 sm:h-auto shrink-0 bg-stone-900">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover grayscale">
                                </div>
                            @endif
                            <div class="p-5 flex-grow flex flex-col justify-between">
                                <div>
                                    <h3 class="text-base font-serif font-normal text-white mb-1 tracking-wide">{{ $service->title }}</h3>
                                    @if($service->description)
                                        <p class="text-stone-400 text-xs font-light leading-relaxed mb-3">{{ $service->description }}</p>
                                    @endif
                                </div>
                                @if($service->price || $service->url)
                                    <div class="pt-3 border-t border-stone-900 flex items-center justify-between mt-2">
                                        @if($service->price)
                                            <span class="text-sm font-light text-stone-200">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                        @endif
                                        @if($service->url)
                                            <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto text-xs font-medium text-stone-300 hover:text-white uppercase tracking-wider underline">
                                                Inquire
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

        <!-- Footer Branding -->
                    <div class="mt-14 text-center text-stone-600 text-xs font-sans">
                <p>Powered by <span class="text-stone-400 font-medium">{{ app_identity() }}</span></p>
            </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
