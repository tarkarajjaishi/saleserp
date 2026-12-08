@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-slate-100 text-slate-900 vcard-template-corporate font-sans pb-16">
    <style>
        .corporate-navy { background-color: #0f172a; }
        .corporate-accent { color: #2563eb; }
        .corporate-border { border-color: #cbd5e1; }
    </style>

    <div class="max-w-xl mx-auto md:py-8 sm:px-4">

        <!-- Main Corporate Identity Container -->
        <div class="bg-white sm:rounded-xl shadow-lg border border-slate-200 overflow-hidden">

            <!-- Restrained Header Banner -->
            <div class="h-36 sm:h-44 bg-slate-900 relative overflow-hidden">
                @if($vcard->cover_image_url)
                    <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover">
                @else
                    <div class="w-full h-full bg-slate-900 flex items-center justify-center border-b border-slate-800">
                        <svg class="w-16 h-16 text-slate-700/50" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                    </div>
                @endif
            </div>

            <!-- Identity Section -->
            <div class="px-6 pb-6 pt-0 relative">
                <div class="-mt-12 sm:-mt-14 mb-4 flex justify-between items-end">
                    <div class="relative">
                        @if($vcard->profile_photo_url)
                            <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 sm:w-28 sm:h-28 rounded-lg object-cover border-4 border-white shadow-md">
                        @else
                            <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-lg bg-slate-800 border-4 border-white shadow-md flex items-center justify-center text-3xl font-bold text-slate-200">
                                {{ mb_strtoupper(mb_substr($vcard->name, 0, 1)) }}
                            </div>
                        @endif
                    </div>
                </div>

                <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 tracking-tight">{{ $vcard->name }}</h1>
                @if($vcard->title)
                    <p class="text-blue-600 font-semibold text-sm sm:text-base mt-0.5">{{ $vcard->title }}</p>
                @endif
                @if($vcard->company)
                    <p class="text-slate-500 font-medium text-xs sm:text-sm mt-0.5 uppercase tracking-wider">{{ $vcard->company }}</p>
                @endif

                @if($vcard->bio)
                    <div class="mt-4 p-4 rounded-lg bg-slate-50 border border-slate-200 text-slate-700 text-sm leading-relaxed">
                        {{ $vcard->bio }}
                    </div>
                @endif

                <!-- Unified Segmented Control Bar -->
                <div class="mt-6 border border-slate-200 rounded-lg overflow-hidden grid grid-cols-2 divide-x divide-y divide-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wider">
                    @if($vcard->phone)
                        <a href="tel:{{ $vcard->phone }}" class="flex items-center justify-center gap-2 p-3 text-slate-700 hover:bg-slate-100 hover:text-blue-600 transition-colors">
                            <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                            <span>Call</span>
                        </a>
                    @endif

                    @if($vcard->email)
                        <a href="mailto:{{ $vcard->email }}" class="flex items-center justify-center gap-2 p-3 text-slate-700 hover:bg-slate-100 hover:text-blue-600 transition-colors">
                            <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                            <span>Email</span>
                        </a>
                    @endif

                    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex items-center justify-center gap-2 p-3 bg-blue-600 text-white hover:bg-blue-700 transition-colors col-span-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Save VCF</span>
                    </a>

                    <button type="button" class="vcard-qr-trigger flex items-center justify-center gap-2 p-3 text-slate-700 hover:bg-slate-100 hover:text-blue-600 transition-colors col-span-1">
                        <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                        <span>QR Code</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Row-Based Contact Details -->
        @if($vcard->phone || $vcard->whatsapp || $vcard->email || $vcard->website || $vcard->address)
            <div class="mt-6 bg-white sm:rounded-xl shadow-sm border border-slate-200 divide-y divide-slate-100">
                @if($vcard->phone)
                    <div class="p-4 flex items-center justify-between gap-4">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider w-24 shrink-0">Phone</span>
                        <a href="tel:{{ $vcard->phone }}" class="text-sm font-semibold text-slate-800 hover:text-blue-600 truncate text-right">
                            <bdi dir="ltr">{{ $vcard->phone }}</bdi>
                        </a>
                    </div>
                @endif

                @if($vcard->whatsapp)
                    <div class="p-4 flex items-center justify-between gap-4">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider w-24 shrink-0">WhatsApp</span>
                        <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-slate-800 hover:text-emerald-600 truncate text-right">
                            <bdi dir="ltr">{{ $vcard->whatsapp }}</bdi>
                        </a>
                    </div>
                @endif

                @if($vcard->email)
                    <div class="p-4 flex items-center justify-between gap-4">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider w-24 shrink-0">Email</span>
                        <a href="mailto:{{ $vcard->email }}" class="text-sm font-semibold text-slate-800 hover:text-blue-600 truncate text-right">
                            <bdi dir="ltr">{{ $vcard->email }}</bdi>
                        </a>
                    </div>
                @endif

                @if($vcard->website)
                    <div class="p-4 flex items-center justify-between gap-4">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider w-24 shrink-0">Website</span>
                        <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-slate-800 hover:text-blue-600 truncate text-right">
                            {{ $vcard->website }}
                        </a>
                    </div>
                @endif

                @if($vcard->address)
                    <div class="p-4 flex items-start justify-between gap-4">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider w-24 shrink-0 mt-0.5">Location</span>
                        <span class="text-sm font-semibold text-slate-800 text-right whitespace-pre-wrap">{{ $vcard->address }}</span>
                    </div>
                @endif
            </div>
        @endif

        <!-- Social Networks -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="mt-6">
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3 text-center">Social Networks</p>
                <div class="flex justify-center gap-3 flex-wrap">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-10 h-10 rounded-lg bg-white border border-slate-200 flex items-center justify-center text-slate-600 hover:bg-slate-900 hover:text-white transition-all">
                            <span class="sr-only">{{ $social->platform }}</span>
                            @if($social->platform === 'linkedin')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                            @elseif($social->platform === 'twitter' || $social->platform === 'x')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                            @else
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Services Section -->
        @if($vcard->services && $vcard->services->count() > 0)
            <div class="mt-8">
                <h2 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-4 flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-blue-600"></span>
                    <span>Services</span>
                </h2>

                <div class="space-y-4">
                    @foreach($vcard->services as $service)
                        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden flex flex-col sm:flex-row">
                            @if($service->image)
                                <div class="sm:w-1/3 h-36 sm:h-auto shrink-0 bg-slate-100 border-b sm:border-b-0 sm:border-r border-slate-200">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover">
                                </div>
                            @endif
                            <div class="p-5 flex-grow flex flex-col justify-between">
                                <div>
                                    <h3 class="text-base font-bold text-slate-900 mb-1">{{ $service->title }}</h3>
                                    @if($service->description)
                                        <p class="text-slate-600 text-xs leading-relaxed mb-3">{{ $service->description }}</p>
                                    @endif
                                </div>
                                @if($service->price || $service->url)
                                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between mt-2">
                                        @if($service->price)
                                            <span class="text-sm font-bold text-slate-900">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                        @endif
                                        @if($service->url)
                                            <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto text-xs font-semibold text-blue-600 hover:underline">
                                                View Details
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
                    <div class="mt-10 text-center text-slate-400 text-xs">
                <p>Powered by <span class="text-slate-600 font-semibold">{{ app_identity() }}</span></p>
            </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
