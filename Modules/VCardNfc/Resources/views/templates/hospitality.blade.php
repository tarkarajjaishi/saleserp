@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-stone-100 vcard-template-hospitality font-sans pb-12">
    <style>
        .hospitality-bg-primary { background-color: #854d0e; }
        .hospitality-text-primary { color: #854d0e; }
        .hospitality-border-primary { border-color: #854d0e; }
        .hospitality-bg-secondary { background-color: #fefce8; }
    </style>

    <!-- Cover Image Background -->
    @if($vcard->cover_image_url)
        <div class="h-80 w-full relative">
            <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
        </div>
    @else
        <div class="h-64 w-full bg-stone-800 relative">
            <div class="absolute inset-0 opacity-20" style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 20px 20px;"></div>
        </div>
    @endif

    <!-- Main Identity Card (Overlapping) -->
    <div class="max-w-xl mx-auto px-4 sm:px-6 -mt-32 relative z-10">
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden text-center">
            <div class="p-8">
                @if($vcard->profile_photo_url)
                    <div class="mx-auto w-24 h-24 mb-4">
                        <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-full h-full rounded-full object-cover shadow-sm border-2 border-stone-100">
                    </div>
                @endif

                <h1 class="text-3xl font-bold text-stone-900 tracking-tight">{{ $vcard->name }}</h1>
                @if($vcard->title)
                    <p class="text-lg font-medium hospitality-text-primary mt-2">{{ $vcard->title }}</p>
                @endif
                @if($vcard->company)
                    <p class="text-stone-500 text-sm mt-1 uppercase tracking-widest font-semibold">{{ $vcard->company }}</p>
                @endif

                @if($vcard->bio)
                    <div class="mt-6 text-stone-600 italic">
                        "{{ $vcard->bio }}"
                    </div>
                @endif
            </div>

            <div class="bg-stone-50 border-t border-stone-100 p-4 flex flex-col sm:flex-row gap-3 justify-center">
                <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="inline-flex justify-center items-center px-6 py-3 rounded-xl hospitality-bg-primary text-white font-medium hover:opacity-90 transition-opacity shadow-sm flex-1 max-w-[200px] mx-auto sm:mx-0">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    Save Contact
                </a>
                <button type="button" class="vcard-qr-trigger inline-flex justify-center items-center px-6 py-3 rounded-xl bg-white border border-stone-200 text-stone-700 font-medium hover:bg-stone-50 transition-colors shadow-sm flex-1 max-w-[200px] mx-auto sm:mx-0">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                    QR Code
                </button>
            </div>
        </div>
    </div>

    <!-- Quick Actions (Call/Website) -->
    <div class="max-w-xl mx-auto px-4 sm:px-6 mt-6 flex justify-center gap-4">
        @if($vcard->phone)
            <a href="tel:{{ $vcard->phone }}" class="flex flex-col items-center justify-center bg-white p-4 rounded-2xl shadow-sm w-32 hover:shadow-md transition-shadow">
                <div class="w-10 h-10 rounded-full hospitality-bg-secondary hospitality-text-primary flex items-center justify-center mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                </div>
                <span class="text-sm font-semibold text-stone-800">Call Us</span>
            </a>
        @endif
        @if($vcard->website)
            <a href="{{ $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex flex-col items-center justify-center bg-white p-4 rounded-2xl shadow-sm w-32 hover:shadow-md transition-shadow">
                <div class="w-10 h-10 rounded-full hospitality-bg-secondary hospitality-text-primary flex items-center justify-center mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
                </div>
                <span class="text-sm font-semibold text-stone-800">Visit Site</span>
            </a>
        @endif
    </div>

    <!-- Contact & Location -->
    <div class="max-w-xl mx-auto px-4 sm:px-6 mt-8 space-y-4">
        @if($vcard->email)
            <div class="bg-white p-5 rounded-2xl shadow-sm flex items-center">
                <div class="w-10 h-10 rounded-full hospitality-bg-secondary hospitality-text-primary flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                </div>
                <div class="ml-4 overflow-hidden">
                    <p class="text-xs text-stone-500 uppercase tracking-wider font-semibold">Email</p>
                    <a href="mailto:{{ $vcard->email }}" class="text-stone-900 font-medium truncate block hover:hospitality-text-primary"><bdi dir="ltr">{{ $vcard->email }}</bdi></a>
                </div>
            </div>
        @endif
        @if($vcard->address)
            <div class="bg-white p-5 rounded-2xl shadow-sm flex items-start">
                <div class="w-10 h-10 rounded-full hospitality-bg-secondary hospitality-text-primary flex items-center justify-center shrink-0 mt-1">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                </div>
                <div class="ml-4">
                    <p class="text-xs text-stone-500 uppercase tracking-wider font-semibold mb-1">Location</p>
                    <p class="text-stone-900 font-medium whitespace-pre-wrap">{{ $vcard->address }}</p>
                    <a href="https://maps.google.com/?q={{ urlencode($vcard->address) }}" target="_blank" rel="noopener noreferrer" class="text-sm mt-2 inline-flex items-center hospitality-text-primary font-medium hover:underline">
                        View on Map <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                </div>
            </div>
        @endif
    </div>

    <!-- Social Links -->
    @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
        <div class="max-w-xl mx-auto px-4 sm:px-6 mt-8">
            <div class="flex justify-center gap-4 flex-wrap">
                @foreach($vcard->socialLinks as $social)
                    <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-12 h-12 rounded-full bg-white shadow-sm flex items-center justify-center text-stone-600 hover:hospitality-bg-primary hover:text-white transition-colors">
                        <span class="sr-only">{{ $social->platform }}</span>
                        @if($social->platform === 'linkedin')
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                        @elseif($social->platform === 'twitter' || $social->platform === 'x')
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.008 5.925H5.034z"/></svg>
                        @elseif($social->platform === 'facebook')
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M9 8h-3v4h3v12h5v-12h3.642l.358-4h-4v-1.667c0-.955.192-1.333 1.115-1.333h2.885v-5h-3.808c-3.596 0-5.192 1.583-5.192 4.615v3.385z"/></svg>
                        @elseif($social->platform === 'instagram')
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                        @else
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Services -->
    @if($vcard->services && $vcard->services->count() > 0)
        <div class="max-w-xl mx-auto px-4 sm:px-6 mt-10">
            <h2 class="text-xl font-bold text-stone-900 mb-4 text-center">Offerings & Services</h2>
            <div class="space-y-6">
                @foreach($vcard->services as $service)
                    <div class="bg-white rounded-2xl shadow-sm overflow-hidden flex flex-col md:flex-row group">
                        @if($service->image)
                            <div class="md:w-1/3 h-48 md:h-auto shrink-0">
                                <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover">
                            </div>
                        @endif
                        <div class="p-6 flex-grow flex flex-col justify-center">
                            <h3 class="text-xl font-bold text-stone-900 mb-2">{{ $service->title }}</h3>
                            @if($service->description)
                                <p class="text-stone-600 text-sm mb-4">{{ $service->description }}</p>
                            @endif
                            @if($service->price || $service->url)
                                <div class="flex items-center gap-4 mt-auto pt-2">
                                    @if($service->price)
                                        <span class="font-bold hospitality-text-primary text-lg">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                    @endif
                                    @if($service->url)
                                        <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto text-sm font-medium bg-stone-900 text-white px-4 py-2 rounded-lg hover:bg-stone-800 transition-colors">
                                            Book Now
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

    <div class="max-w-xl mx-auto mt-8">
                    <div class="py-6 text-center text-stone-500">
                <p class="text-xs font-medium tracking-wide">Powered by <span class="font-bold text-stone-700">{{ app_identity() }}</span></p>
            </div>
    </div>

    @include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
</div>
@endsection
