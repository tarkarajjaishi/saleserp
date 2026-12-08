@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-stone-950 text-stone-100 vcard-template-speaker font-sans pb-16">
    <style>
        .speaker-bg-card { background-color: #1c1917; }
        .speaker-border { border-color: #292524; }
        .speaker-accent { color: #a855f7; }
    </style>

    <div class="max-w-xl mx-auto md:py-6 sm:px-4 flex flex-col">

        <!-- Stage Card Header -->
        <div class="order-1 bg-stone-900 sm:rounded-2xl border border-stone-800 shadow-2xl overflow-hidden">

            <!-- Stage Visual Hero Banner -->
            <div class="h-48 sm:h-56 bg-stone-900 relative overflow-hidden">
                @if($vcard->cover_image_url)
                    <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-stone-900 via-stone-900/40 to-transparent"></div>
                @else
                    <div class="w-full h-full bg-gradient-to-tr from-purple-950 via-stone-900 to-stone-950 flex items-center justify-center">
                        <svg class="w-20 h-20 text-purple-500/20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 100-6 3 3 0 000 6z"></path></svg>
                    </div>
                @endif
            </div>

            <!-- Profile & Identity -->
            <div class="px-6 pb-6 pt-0 relative">
                <div class="-mt-14 sm:-mt-16 mb-4 flex justify-between items-end">
                    <div class="relative">
                        @if($vcard->profile_photo_url)
                            <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl object-cover border-4 border-stone-900 shadow-xl ring-2 ring-purple-500/30">
                        @else
                            <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl bg-purple-950 border-4 border-stone-900 shadow-xl ring-2 ring-purple-500/30 flex items-center justify-center text-3xl font-bold text-purple-400">
                                {{ mb_strtoupper(mb_substr($vcard->name, 0, 1)) }}
                            </div>
                        @endif
                    </div>
                </div>

                <h1 class="text-2xl sm:text-3xl font-bold text-white tracking-tight">{{ $vcard->name }}</h1>
                @if($vcard->title)
                    <p class="text-purple-400 font-semibold text-sm sm:text-base mt-0.5">{{ $vcard->title }}</p>
                @endif
                @if($vcard->company)
                    <p class="text-stone-400 text-xs sm:text-sm mt-0.5">{{ $vcard->company }}</p>
                @endif

                @if($vcard->bio)
                    <div class="mt-4 p-4 rounded-xl bg-stone-950/80 border border-stone-800 text-stone-300 text-sm leading-relaxed">
                        {{ $vcard->bio }}
                    </div>
                @endif

                <!-- Primary Action Bar -->
                <div class="grid grid-cols-2 gap-3 mt-6">
                    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex items-center justify-center gap-2 bg-purple-600 hover:bg-purple-700 text-white font-bold py-3.5 px-4 rounded-xl shadow-lg shadow-purple-600/20 transition-all text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Save Contact</span>
                    </a>
                    <button type="button" class="vcard-qr-trigger flex items-center justify-center gap-2 bg-stone-800 hover:bg-stone-700 text-stone-200 font-bold py-3.5 px-4 rounded-xl border border-stone-700 transition-all text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                        <span>Share QR</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Contact Channels -->
        @if($vcard->phone || $vcard->whatsapp || $vcard->email || $vcard->website || $vcard->address)
            <div class="order-3 mt-6 space-y-2.5">
                @if($vcard->phone)
                    <a href="tel:{{ $vcard->phone }}" class="flex items-center gap-4 p-4 rounded-xl bg-stone-900 border border-stone-800 hover:border-purple-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-lg bg-purple-500/10 border border-purple-500/20 flex items-center justify-center text-purple-400 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-500 uppercase font-bold tracking-wider">Phone</p>
                            <p class="text-sm font-semibold text-stone-200 truncate"><bdi dir="ltr">{{ $vcard->phone }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->whatsapp)
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-xl bg-stone-900 border border-stone-800 hover:border-emerald-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-1.157 4.228 4.225-1.115z"/></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-500 uppercase font-bold tracking-wider">WhatsApp</p>
                            <p class="text-sm font-semibold text-stone-200 truncate"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->email)
                    <a href="mailto:{{ $vcard->email }}" class="flex items-center gap-4 p-4 rounded-xl bg-stone-900 border border-stone-800 hover:border-purple-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-lg bg-purple-500/10 border border-purple-500/20 flex items-center justify-center text-purple-400 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-500 uppercase font-bold tracking-wider">Email</p>
                            <p class="text-sm font-semibold text-stone-200 truncate"><bdi dir="ltr">{{ $vcard->email }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->website)
                    <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-xl bg-stone-900 border border-stone-800 hover:border-purple-500/50 transition-all group">
                        <div class="w-10 h-10 rounded-lg bg-purple-500/10 border border-purple-500/20 flex items-center justify-center text-purple-400 group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-500 uppercase font-bold tracking-wider">Website</p>
                            <p class="text-sm font-semibold text-stone-200 truncate">{{ $vcard->website }}</p>
                        </div>
                    </a>
                @endif

                @if($vcard->address)
                    <div class="flex items-center gap-4 p-4 rounded-xl bg-stone-900 border border-stone-800">
                        <div class="w-10 h-10 rounded-lg bg-stone-800 flex items-center justify-center text-stone-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-500 uppercase font-bold tracking-wider">Location</p>
                            <p class="text-sm font-semibold text-stone-200 whitespace-pre-wrap">{{ $vcard->address }}</p>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <!-- Social Channels -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="order-4 mt-8">
                <p class="text-xs font-bold text-stone-500 uppercase tracking-widest mb-3 text-center">Social Networks</p>
                <div class="flex justify-center gap-3 flex-wrap">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 rounded-xl bg-stone-900 border border-stone-800 flex items-center justify-center text-stone-400 hover:text-purple-400 hover:border-purple-500/50 transition-all">
                            <span class="sr-only">{{ $social->platform }}</span>
                            @if($social->platform === 'youtube')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 00-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 00.502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 002.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 002.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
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

        <!-- Topics & Services Section -->
        @if($vcard->services && $vcard->services->count() > 0)
            <div class="order-2 mt-8">
                <h2 class="text-xs font-bold text-stone-400 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-purple-500"></span>
                    <span>Topics & Services</span>
                </h2>

                <div class="space-y-4">
                    @foreach($vcard->services as $service)
                        <div class="bg-stone-900 rounded-2xl border border-stone-800 overflow-hidden flex flex-col sm:flex-row">
                            @if($service->image)
                                <div class="sm:w-1/3 h-40 sm:h-auto shrink-0 bg-stone-800">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover">
                                </div>
                            @endif
                            <div class="p-5 flex-grow flex flex-col justify-between">
                                <div>
                                    <h3 class="text-base font-bold text-white mb-1">{{ $service->title }}</h3>
                                    @if($service->description)
                                        <p class="text-stone-400 text-xs leading-relaxed mb-3">{{ $service->description }}</p>
                                    @endif
                                </div>
                                @if($service->price || $service->url)
                                    <div class="pt-3 border-t border-stone-800 flex items-center justify-between mt-2">
                                        @if($service->price)
                                            <span class="text-sm font-bold text-purple-400">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                        @endif
                                        @if($service->url)
                                            <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto text-xs font-semibold text-purple-400 hover:underline">
                                                Learn More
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
                    <div class="order-5 mt-12 text-center text-stone-500 text-xs">
                <p>Powered by <span class="text-stone-400 font-semibold">{{ app_identity() }}</span></p>
            </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
