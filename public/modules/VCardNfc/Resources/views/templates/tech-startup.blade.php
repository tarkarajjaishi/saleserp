@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-slate-950 text-slate-100 vcard-template-tech-startup font-sans pb-16 relative selection:bg-indigo-500 selection:text-white">
    <style>
        .tech-bg-primary { background-color: #0f172a; }
        .tech-bg-card { background-color: #1e293b; }
        .tech-border-accent { border-color: #334155; }
        .tech-text-accent { color: #818cf8; }
        .tech-gradient-glow { background: radial-gradient(circle at 50% 0%, rgba(99, 102, 241, 0.15), transparent 70%); }
    </style>

    <!-- Subtle Tech Grid Accent -->
    <div class="absolute inset-0 tech-gradient-glow pointer-events-none"></div>

    <div class="max-w-2xl mx-auto px-4 pt-6 sm:pt-10 relative z-10">

        <!-- Header Card -->
        <div class="bg-slate-900/90 rounded-2xl border border-slate-800 shadow-2xl overflow-hidden backdrop-blur-sm">
            <!-- Cover Image / Tech Header Banner -->
            <div class="h-36 sm:h-44 bg-gradient-to-r from-indigo-900 via-slate-900 to-cyan-950 relative overflow-hidden">
                @if($vcard->cover_image_url)
                    <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover opacity-40">
                @else
                    <div class="absolute inset-0 bg-[radial-gradient(#38bdf8_1px,transparent_1px)] [background-size:16px_16px] opacity-20"></div>
                @endif
                <div class="absolute top-4 right-4 bg-indigo-500/20 border border-indigo-400/30 text-indigo-300 text-xs font-mono px-3 py-1 rounded-full backdrop-blur-md">
                    <span>Technology</span>
                </div>
            </div>

            <!-- Profile & Identity Info -->
            <div class="px-6 pb-6 pt-0 relative">
                <!-- Overlapping Profile Avatar -->
                <div class="-mt-16 sm:-mt-20 mb-4 flex justify-between items-end">
                    <div class="relative">
                        @if($vcard->profile_photo_url)
                            <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl object-cover border-4 border-slate-900 shadow-xl">
                        @else
                            <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl bg-gradient-to-br from-indigo-600 to-cyan-600 border-4 border-slate-900 shadow-xl flex items-center justify-center text-3xl font-bold text-white font-mono">
                                {{ mb_strtoupper(mb_substr($vcard->name, 0, 2)) }}
                            </div>
                        @endif
                        <div class="absolute -bottom-1 -right-1 bg-cyan-500 p-1.5 rounded-lg text-slate-950 shadow-md">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        </div>
                    </div>
                </div>

                <!-- Identity Typography -->
                <h1 class="text-2xl sm:text-3xl font-bold text-white tracking-tight">{{ $vcard->name }}</h1>
                @if($vcard->title)
                    <p class="text-indigo-400 font-medium text-sm sm:text-base mt-1 flex items-center gap-2">
                        <span>{{ $vcard->title }}</span>
                    </p>
                @endif
                @if($vcard->company)
                    <p class="text-slate-400 text-xs sm:text-sm font-mono mt-0.5">{{ $vcard->company }}</p>
                @endif

                @if($vcard->bio)
                    <div class="mt-4 p-4 rounded-xl bg-slate-950/60 border border-slate-800/80 text-slate-300 text-sm leading-relaxed">
                        {{ $vcard->bio }}
                    </div>
                @endif

                <!-- Segmented Action Dock -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mt-6">
                    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="col-span-2 sm:col-span-2 flex items-center justify-center gap-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold py-3 px-4 rounded-xl shadow-lg shadow-indigo-600/30 transition-all text-sm group">
                        <svg class="w-4 h-4 transition-transform group-hover:-translate-y-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        <span>Save Contact</span>
                    </a>
                    <button type="button" class="vcard-qr-trigger col-span-2 sm:col-span-2 flex items-center justify-center gap-2 bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold py-3 px-4 rounded-xl border border-slate-700 transition-all text-sm">
                        <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                        <span>Share QR</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Contact Channels Section -->
        <div class="mt-6 space-y-2.5">
            @if($vcard->phone)
                <a href="tel:{{ $vcard->phone }}" class="flex items-center gap-4 p-4 rounded-xl bg-slate-900/80 border border-slate-800 hover:border-indigo-500/50 hover:bg-slate-900 transition-all group">
                    <div class="w-10 h-10 rounded-lg bg-indigo-500/10 border border-indigo-500/20 flex items-center justify-center text-indigo-400 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500 font-mono uppercase tracking-wider">Phone</p>
                        <p class="text-sm font-medium text-slate-200 truncate"><bdi dir="ltr">{{ $vcard->phone }}</bdi></p>
                    </div>
                </a>
            @endif

            @if($vcard->whatsapp)
                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-xl bg-slate-900/80 border border-slate-800 hover:border-emerald-500/50 hover:bg-slate-900 transition-all group">
                    <div class="w-10 h-10 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-1.157 4.228 4.225-1.115z"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500 font-mono uppercase tracking-wider">WhatsApp</p>
                        <p class="text-sm font-medium text-slate-200 truncate"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></p>
                    </div>
                </a>
            @endif

            @if($vcard->email)
                <a href="mailto:{{ $vcard->email }}" class="flex items-center gap-4 p-4 rounded-xl bg-slate-900/80 border border-slate-800 hover:border-indigo-500/50 hover:bg-slate-900 transition-all group">
                    <div class="w-10 h-10 rounded-lg bg-indigo-500/10 border border-indigo-500/20 flex items-center justify-center text-indigo-400 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500 font-mono uppercase tracking-wider">Email</p>
                        <p class="text-sm font-medium text-slate-200 truncate"><bdi dir="ltr">{{ $vcard->email }}</bdi></p>
                    </div>
                </a>
            @endif

            @if($vcard->website)
                <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-xl bg-slate-900/80 border border-slate-800 hover:border-cyan-500/50 hover:bg-slate-900 transition-all group">
                    <div class="w-10 h-10 rounded-lg bg-cyan-500/10 border border-cyan-500/20 flex items-center justify-center text-cyan-400 group-hover:scale-105 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500 font-mono uppercase tracking-wider">Website</p>
                        <p class="text-sm font-medium text-slate-200 truncate">{{ $vcard->website }}</p>
                    </div>
                </a>
            @endif

            @if($vcard->address)
                <div class="flex items-center gap-4 p-4 rounded-xl bg-slate-900/80 border border-slate-800">
                    <div class="w-10 h-10 rounded-lg bg-slate-800 border border-slate-700 flex items-center justify-center text-slate-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500 font-mono uppercase tracking-wider">Location</p>
                        <p class="text-sm font-medium text-slate-200 whitespace-pre-wrap">{{ $vcard->address }}</p>
                    </div>
                </div>
            @endif
        </div>

        <!-- Social Links -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="mt-8">
                <p class="text-xs font-mono text-slate-500 uppercase tracking-widest mb-3 text-center">Connect</p>
                <div class="flex justify-center gap-3 flex-wrap">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 rounded-xl bg-slate-900 border border-slate-800 flex items-center justify-center text-slate-400 hover:text-indigo-400 hover:border-indigo-500/50 transition-all shadow-sm">
                            <span class="sr-only">{{ $social->platform }}</span>
                            @if($social->platform === 'linkedin')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                            @elseif($social->platform === 'github')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0024 12c0-6.63-5.37-12-12-12z"/></svg>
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

        <!-- Capabilities / Services Section -->
        @if($vcard->services && $vcard->services->count() > 0)
            <div class="mt-10">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-sm font-mono text-slate-400 uppercase tracking-wider flex items-center gap-2">
                        <span class="w-1.5 h-1.5 rounded-full bg-cyan-400"></span>
                        <span>Capabilities &amp; Products</span>
                    </h2>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @foreach($vcard->services as $service)
                        <div class="bg-slate-900/90 rounded-xl border border-slate-800 overflow-hidden flex flex-col hover:border-slate-700 transition-colors">
                            @if($service->image)
                                <div class="h-36 overflow-hidden bg-slate-950">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover">
                                </div>
                            @endif
                            <div class="p-5 flex-1 flex flex-col">
                                <h3 class="text-base font-bold text-white mb-1">{{ $service->title }}</h3>
                                @if($service->description)
                                    <p class="text-slate-400 text-xs leading-relaxed flex-1 mb-3">{{ $service->description }}</p>
                                @endif
                                @if($service->price || $service->url)
                                    <div class="pt-3 border-t border-slate-800/80 flex items-center justify-between mt-auto">
                                        @if($service->price)
                                            <span class="text-xs font-mono font-bold text-cyan-400">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                        @endif
                                        @if($service->url)
                                            <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto text-xs font-semibold text-indigo-400 hover:text-indigo-300 inline-flex items-center gap-1">
                                                <span>Explore</span>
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
                    <div class="mt-12 text-center text-slate-600 text-xs font-mono">
                <p>Powered by <span class="text-slate-400 font-semibold">{{ app_identity() }}</span></p>
            </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
