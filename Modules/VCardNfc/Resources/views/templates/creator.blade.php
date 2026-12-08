@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_description', e($vcard->bio ?? 'Connect with ' . $vcard->name))
@section('og_image', e($vcard->profile_photo_url ?: global_asset('vendor/vcardnfc/previews/default.png')))

@section('content')
<div class="vcard-template-creator min-h-screen bg-neutral-950 font-sans text-neutral-100 flex justify-center selection:bg-fuchsia-500 selection:text-white pb-20">
    <div class="w-full max-w-2xl bg-neutral-950 overflow-hidden relative shadow-2xl sm:rounded-b-3xl">
        <div class="pointer-events-none absolute inset-x-0 top-0 h-[520px] bg-[radial-gradient(circle_at_top_left,_rgba(217,70,239,0.22),_transparent_34%),radial-gradient(circle_at_top_right,_rgba(129,140,248,0.18),_transparent_32%)]"></div>

        <!-- HERO SECTION -->
        <div class="relative w-full @if($vcard->cover_image_url) h-64 sm:h-80 @else h-48 sm:h-56 @endif bg-black flex flex-col items-center justify-end overflow-hidden">
            @if($vcard->cover_image_url)
                <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="absolute inset-0 w-full h-full object-cover object-center saturate-110 contrast-105">
                <div class="absolute inset-0 bg-gradient-to-t from-neutral-950 via-neutral-950/45 to-transparent"></div>
                <div class="absolute inset-0 bg-gradient-to-br from-fuchsia-950/20 via-transparent to-indigo-950/25"></div>
            @else
                <div class="absolute inset-0 bg-gradient-to-br from-fuchsia-600 via-purple-700 to-indigo-800 opacity-60"></div>
                <div class="absolute inset-0 bg-gradient-to-t from-neutral-950 to-transparent"></div>
            @endif

            <!-- PROFILE PHOTO (Overlaps up) -->
            <div class="relative z-10 translate-y-1/3">
                <div class="w-36 h-36 sm:w-48 sm:h-48 rounded-[2rem] sm:rounded-[3rem] border-[6px] border-neutral-950 shadow-2xl shadow-black/50 bg-neutral-800 overflow-hidden rotate-3 hover:rotate-0 transition-transform duration-300">
                    @if($vcard->profile_photo_url)
                        <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-full h-full object-cover -rotate-3 hover:rotate-0 transition-transform duration-300 scale-105">
                    @else
                        <div class="w-full h-full bg-gradient-to-br from-fuchsia-500 to-purple-600 flex items-center justify-center text-white -rotate-3">
                            <span class="text-5xl font-black">{{ mb_substr($vcard->name, 0, 1) }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="relative px-6 sm:px-12 pt-16 sm:pt-24 pb-8 flex flex-col items-center text-center">

            <!-- IDENTITY -->
            <h1 class="text-4xl sm:text-5xl font-black tracking-tight text-white mb-2 drop-shadow-sm break-words">{{ $vcard->name }}</h1>

            @if($vcard->title || $vcard->company)
            <div class="inline-flex flex-wrap items-center justify-center gap-2 text-lg sm:text-xl font-semibold text-fuchsia-200 mb-6">
                @if($vcard->title)
                    <span>{{ $vcard->title }}</span>
                @endif
                @if($vcard->title && $vcard->company)
                    <span class="text-neutral-600">&bull;</span>
                @endif
                @if($vcard->company)
                    <span class="text-neutral-100">{{ $vcard->company }}</span>
                @endif
            </div>
            @endif

            @if($vcard->bio)
            <p class="text-base sm:text-lg text-neutral-200 max-w-lg mb-8 leading-relaxed break-words">
                {!! nl2br(e($vcard->bio)) !!}
            </p>
            @endif

            <!-- SOCIAL LINKS (Prominent Flex Wrap) -->
            @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="flex flex-wrap justify-center gap-4 mb-10 w-full max-w-lg">
                @foreach($vcard->socialLinks as $social)
                    <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer"
                       class="flex items-center justify-center w-14 h-14 rounded-2xl bg-white text-neutral-950 hover:bg-fuchsia-200 hover:-translate-y-1 hover:shadow-lg hover:shadow-fuchsia-500/30 transition-all duration-200">
                        @include('vcardnfc::public.components.social-icon', ['platform' => $social->platform, 'class' => 'w-6 h-6'])
                    </a>
                @endforeach
            </div>
            @endif

            <!-- QUICK ACTIONS -->
            <div class="w-full max-w-lg grid grid-cols-2 gap-3 mb-10">
                <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="col-span-2 sm:col-span-1 flex items-center justify-center gap-2 bg-gradient-to-r from-fuchsia-600 to-purple-600 hover:from-fuchsia-500 hover:to-purple-500 text-white py-4 px-6 rounded-2xl font-bold transition-all shadow-lg shadow-purple-500/25 hover:shadow-purple-500/40">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                    Save Contact
                </a>
                <button type="button" class="vcard-qr-trigger col-span-2 sm:col-span-1 flex items-center justify-center gap-2 bg-white/10 hover:bg-white/15 border border-white/15 text-white py-4 px-6 rounded-2xl font-bold transition-all">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
                    Share QR
                </button>
            </div>

            <!-- CONTACT SECTION -->
            @if($vcard->email || $vcard->phone || $vcard->whatsapp || $vcard->website || $vcard->address)
            <div class="w-full max-w-lg bg-white/[0.06] rounded-3xl p-6 sm:p-8 mb-10 text-left border border-white/10 shadow-2xl shadow-black/20">
                <h3 class="text-sm font-black uppercase tracking-widest text-fuchsia-200 mb-6">Contact</h3>
                <div class="space-y-4">
                    @if($vcard->email)
                    <a href="mailto:{{ $vcard->email }}" class="group flex items-center gap-4 p-3 -m-3 rounded-2xl hover:bg-white/10 transition-colors">
                        <div class="flex items-center justify-center w-12 h-12 rounded-xl bg-black/40 text-fuchsia-300 group-hover:bg-fuchsia-500/15">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-neutral-300">Email</p>
                            <p class="text-white font-medium break-all"><bdi dir="ltr">{{ $vcard->email }}</bdi></p>
                        </div>
                    </a>
                    @endif

                    @if($vcard->phone)
                    <a href="tel:{{ preg_replace('/[^0-9\+]/', '', $vcard->phone) }}" class="group flex items-center gap-4 p-3 -m-3 rounded-2xl hover:bg-white/10 transition-colors">
                        <div class="flex items-center justify-center w-12 h-12 rounded-xl bg-black/40 text-purple-300 group-hover:bg-purple-500/15">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-neutral-300">Phone</p>
                            <p class="text-white font-medium break-all"><bdi dir="ltr">{{ $vcard->phone }}</bdi></p>
                        </div>
                    </a>
                    @endif

                    @if($vcard->whatsapp)
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="group flex items-center gap-4 p-3 -m-3 rounded-2xl hover:bg-white/10 transition-colors">
                        <div class="flex items-center justify-center w-12 h-12 rounded-xl bg-black/40 text-green-300 group-hover:bg-green-500/15">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-neutral-300">WhatsApp</p>
                            <p class="text-white font-medium break-all"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></p>
                        </div>
                    </a>
                    @endif

                    @if($vcard->website)
                    <a href="{{ $vcard->website }}" target="_blank" rel="noopener noreferrer" class="group flex items-center gap-4 p-3 -m-3 rounded-2xl hover:bg-white/10 transition-colors">
                        <div class="flex items-center justify-center w-12 h-12 rounded-xl bg-black/40 text-indigo-300 group-hover:bg-indigo-500/15">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" /></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-neutral-300">Website</p>
                            <p class="text-white font-medium break-all">{{ str_replace(['https://', 'http://'], '', $vcard->website) }}</p>
                        </div>
                    </a>
                    @endif

                    @if($vcard->address)
                    <div class="flex items-start gap-4 p-3 -m-3 rounded-2xl">
                        <div class="flex items-center justify-center w-12 h-12 rounded-xl bg-black/40 text-pink-300 shrink-0">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                        </div>
                        <div class="flex-1 min-w-0 pt-1">
                            <p class="text-sm text-neutral-300">Address</p>
                            <p class="text-white font-medium leading-relaxed break-words">{!! nl2br(e($vcard->address)) !!}</p>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            <!-- SERVICES (Creative Grid) -->
            @if($vcard->services && $vcard->services->count() > 0)
            <div class="w-full max-w-lg mb-10">
                <h3 class="text-sm font-black uppercase tracking-widest text-fuchsia-200 mb-6 text-left">Offerings</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @foreach($vcard->services as $service)
                        <div class="group bg-white/[0.07] rounded-3xl overflow-hidden flex flex-col hover:bg-white/[0.11] transition-colors border border-white/10 shadow-xl shadow-black/15">
                            @if($service->image)
                                <div class="w-full h-40 bg-neutral-900 overflow-hidden relative">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                                </div>
                            @else
                                <div class="w-full h-24 bg-gradient-to-br from-fuchsia-900/40 to-indigo-900/40 flex items-center justify-center">
                                    <svg class="w-8 h-8 text-neutral-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                </div>
                            @endif
                            <div class="p-5 flex-1 flex flex-col text-left">
                                <h4 class="text-lg font-bold text-white mb-2">{{ $service->title }}</h4>
                                @if($service->description)
                                    <p class="text-sm text-neutral-200 flex-1 mb-4 leading-relaxed break-words">{{ $service->description }}</p>
                                @endif
                                @if($service->url)
                                    <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center text-sm font-bold text-fuchsia-400 hover:text-fuchsia-300 mt-auto">
                                        Explore
                                        <svg class="w-4 h-4 ml-1 group-hover:translate-x-1 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3" /></svg>
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

                        <div class="py-6 text-center text-neutral-500 w-full max-w-lg mt-8">
                <p class="text-xs font-medium tracking-wide">Powered by <span class="font-bold text-neutral-400">{{ app_identity() }}</span></p>
            </div>

        </div>
    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
