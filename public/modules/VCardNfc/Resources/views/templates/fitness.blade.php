@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-zinc-950 text-zinc-100 vcard-template-fitness font-sans pb-16 relative">
    <style>
        .fitness-bg-primary { background-color: #09090b; }
        .fitness-bg-card { background-color: #18181b; }
        .fitness-border-accent { border-color: #f97316; }
        .fitness-text-accent { color: #f97316; }
        .fitness-bg-accent { background-color: #f97316; }
    </style>

    <div class="max-w-xl mx-auto px-4 pt-6 sm:pt-10 flex flex-col">

        <!-- Hero Card -->
        <div class="order-1 bg-zinc-900 rounded-3xl border border-zinc-800 shadow-2xl overflow-hidden">
            <!-- Cover Header -->
            <div class="h-44 sm:h-52 bg-zinc-800 relative overflow-hidden">
                @if($vcard->cover_image_url)
                    <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-zinc-900 via-zinc-900/40 to-transparent"></div>
                @else
                    <div class="w-full h-full bg-gradient-to-br from-orange-950 via-zinc-900 to-black flex items-center justify-center">
                        <svg class="w-16 h-16 text-orange-500/20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    </div>
                @endif
            </div>

            <!-- Profile & Identity -->
            <div class="px-6 pb-6 pt-0 relative">
                <div class="-mt-16 sm:-mt-20 mb-4 flex justify-between items-end">
                    <div class="relative">
                        @if($vcard->profile_photo_url)
                            <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl object-cover border-4 border-zinc-900 shadow-xl">
                        @else
                            <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl bg-zinc-800 border-4 border-zinc-900 shadow-xl flex items-center justify-center text-3xl font-black text-orange-500">
                                {{ mb_strtoupper(mb_substr($vcard->name, 0, 2)) }}
                            </div>
                        @endif
                        <div class="absolute -bottom-1 -right-1 bg-orange-500 p-1.5 rounded-lg text-zinc-950">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        </div>
                    </div>
                </div>

                <h1 class="text-2xl sm:text-3xl font-black text-white uppercase tracking-tight">{{ $vcard->name }}</h1>
                @if($vcard->title)
                    <p class="text-orange-500 font-bold text-sm sm:text-base tracking-wide uppercase mt-0.5">{{ $vcard->title }}</p>
                @endif
                @if($vcard->company)
                    <p class="text-zinc-400 text-xs sm:text-sm font-medium mt-0.5">{{ $vcard->company }}</p>
                @endif

                @if($vcard->bio)
                    <div class="mt-4 p-4 rounded-2xl bg-zinc-950/80 border border-zinc-800 text-zinc-300 text-sm leading-relaxed">
                        {{ $vcard->bio }}
                    </div>
                @endif

                <!-- Actions Bar -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mt-6">
                    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="col-span-2 sm:col-span-2 flex items-center justify-center gap-2 bg-orange-500 hover:bg-orange-600 text-zinc-950 font-black py-3.5 px-4 rounded-xl shadow-lg shadow-orange-500/20 transition-all text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        <span>Save Contact</span>
                    </a>
                    <button type="button" class="vcard-qr-trigger col-span-2 sm:col-span-2 flex items-center justify-center gap-2 bg-zinc-800 hover:bg-zinc-700 text-white font-bold py-3.5 px-4 rounded-xl border border-zinc-700 transition-all text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                        <span>Share QR</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Contact Channels Section -->
        @if($vcard->phone || $vcard->whatsapp || $vcard->email || $vcard->website || $vcard->address)
            <div class="order-3 mt-6 space-y-2.5">
                @if($vcard->phone)
                    <a href="tel:{{ $vcard->phone }}" class="flex items-center gap-4 p-4 rounded-2xl bg-zinc-900/90 border border-zinc-800 hover:border-orange-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-xl bg-orange-500/10 border border-orange-500/20 flex items-center justify-center text-orange-500 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-zinc-500 uppercase font-bold tracking-wider">Phone</p>
                            <p class="text-sm font-semibold text-zinc-200 truncate"><bdi dir="ltr">{{ $vcard->phone }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->whatsapp)
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-2xl bg-zinc-900/90 border border-zinc-800 hover:border-emerald-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-1.157 4.228 4.225-1.115z"/></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-zinc-500 uppercase font-bold tracking-wider">WhatsApp</p>
                            <p class="text-sm font-semibold text-zinc-200 truncate"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->email)
                    <a href="mailto:{{ $vcard->email }}" class="flex items-center gap-4 p-4 rounded-2xl bg-zinc-900/90 border border-zinc-800 hover:border-orange-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-xl bg-orange-500/10 border border-orange-500/20 flex items-center justify-center text-orange-500 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-zinc-500 uppercase font-bold tracking-wider">Email</p>
                            <p class="text-sm font-semibold text-zinc-200 truncate"><bdi dir="ltr">{{ $vcard->email }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->website)
                    <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-2xl bg-zinc-900/90 border border-zinc-800 hover:border-orange-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-xl bg-orange-500/10 border border-orange-500/20 flex items-center justify-center text-orange-500 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-zinc-500 uppercase font-bold tracking-wider">Website</p>
                            <p class="text-sm font-semibold text-zinc-200 truncate">{{ $vcard->website }}</p>
                        </div>
                    </a>
                @endif

                @if($vcard->address)
                    <div class="flex items-center gap-4 p-4 rounded-2xl bg-zinc-900/90 border border-zinc-800">
                        <div class="w-10 h-10 rounded-xl bg-zinc-800 border border-zinc-700 flex items-center justify-center text-zinc-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-zinc-500 uppercase font-bold tracking-wider">Location</p>
                            <p class="text-sm font-semibold text-zinc-200 whitespace-pre-wrap">{{ $vcard->address }}</p>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <!-- Social Media -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="order-4 mt-8">
                <p class="text-xs font-bold text-zinc-500 uppercase tracking-widest mb-3 text-center">Connect</p>
                <div class="flex justify-center gap-3 flex-wrap">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 rounded-xl bg-zinc-900 border border-zinc-800 flex items-center justify-center text-zinc-400 hover:text-orange-500 hover:border-orange-500/50 transition-all">
                            <span class="sr-only">{{ $social->platform }}</span>
                            @if($social->platform === 'linkedin')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                            @elseif($social->platform === 'instagram')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                            @elseif($social->platform === 'youtube')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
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
            <div class="order-2 mt-8">
                <h2 class="text-xs font-black text-zinc-400 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-orange-500"></span>
                    <span>Services</span>
                </h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @foreach($vcard->services as $service)
                        <div class="bg-zinc-900 rounded-2xl border border-zinc-800 overflow-hidden flex flex-col hover:border-zinc-700 transition-colors">
                            @if($service->image)
                                <div class="h-36 overflow-hidden bg-zinc-950">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover">
                                </div>
                            @endif
                            <div class="p-5 flex-1 flex flex-col">
                                <h3 class="text-base font-bold text-white mb-1">{{ $service->title }}</h3>
                                @if($service->description)
                                    <p class="text-zinc-400 text-xs leading-relaxed flex-1 mb-3">{{ $service->description }}</p>
                                @endif
                                @if($service->price || $service->url)
                                    <div class="pt-3 border-t border-zinc-800 flex items-center justify-between mt-auto">
                                        @if($service->price)
                                            <span class="text-xs font-bold text-orange-500">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                        @endif
                                        @if($service->url)
                                            <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto text-xs font-bold text-orange-500 hover:underline inline-flex items-center gap-1">
                                                <span>View</span>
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

        <!-- Footer Branding -->
                    <div class="order-5 mt-12 text-center text-zinc-600 text-xs">
                <p>Powered by <span class="text-zinc-400 font-semibold">{{ app_identity() }}</span></p>
            </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
