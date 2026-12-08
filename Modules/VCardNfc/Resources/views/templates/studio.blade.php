@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('title', e($vcard->name . ' - ' . ($vcard->title ?? 'Portfolio')))
@section('og_title', e($vcard->name . ' - ' . ($vcard->title ?? 'Portfolio')))
@section('og_description', e($vcard->bio ?? 'View the portfolio of ' . $vcard->name))
@section('og_image', e($vcard->profile_photo_url ?: global_asset('vendor/vcardnfc/previews/default.png')))

@section('content')
<div class="vcard-template-studio min-h-screen bg-stone-100 font-sans text-stone-900 pb-24 selection:bg-stone-900 selection:text-white">

    <!-- HEADER / VISUAL IDENTITY -->
    <header class="w-full bg-white border-b border-stone-200">
        <div class="w-full @if($vcard->cover_image_url) h-72 sm:h-96 @else h-48 sm:h-64 @endif relative overflow-hidden bg-stone-200 flex items-center justify-center">
            @if($vcard->cover_image_url)
                <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover">
                <!-- Localized contrast for top actions if needed, but keeping it very clean -->
                <div class="absolute inset-x-0 top-0 h-32 bg-gradient-to-b from-black/40 to-transparent"></div>
            @else
                <div class="absolute inset-0 bg-stone-300"></div>
                <svg class="w-24 h-24 text-stone-400 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
            @endif
        </div>

        <div class="max-w-5xl mx-auto px-4 sm:px-8 relative -mt-20 sm:-mt-24 pb-12 flex flex-col sm:flex-row items-end gap-6 sm:gap-10">
            @if($vcard->profile_photo_url)
                <div class="w-40 h-40 sm:w-48 sm:h-48 shadow-xl bg-white p-2 shrink-0">
                    <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-full h-full object-cover">
                </div>
            @else
                <div class="w-40 h-40 sm:w-48 sm:h-48 shadow-xl bg-stone-900 p-2 shrink-0 flex items-center justify-center text-white">
                    <span class="text-6xl font-serif font-light">{{ mb_substr($vcard->name, 0, 1) }}</span>
                </div>
            @endif

            <div class="flex-1 pb-2">
                <h1 class="text-4xl sm:text-5xl font-serif font-semibold tracking-tight text-stone-900 mb-2">{{ $vcard->name }}</h1>
                @if($vcard->title || $vcard->company)
                    <p class="text-lg sm:text-xl text-stone-600 font-light">
                        @if($vcard->title)<span class="font-medium text-stone-800">{{ $vcard->title }}</span>@endif
                        @if($vcard->title && $vcard->company) <span class="mx-2 text-stone-300">/</span> @endif
                        @if($vcard->company){{ $vcard->company }}@endif
                    </p>
                @endif
            </div>

            <div class="flex flex-row gap-3 pb-2 w-full sm:w-auto">
                <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex-1 sm:flex-none flex items-center justify-center px-6 py-3 bg-stone-900 hover:bg-stone-800 text-white transition-colors text-sm font-semibold tracking-wide uppercase">
                    Save
                </a>
                <button type="button" class="vcard-qr-trigger flex-1 sm:flex-none flex items-center justify-center px-6 py-3 border border-stone-300 bg-white hover:bg-stone-50 text-stone-900 transition-colors text-sm font-semibold tracking-wide uppercase">
                    QR
                </button>
            </div>
        </div>
    </header>

    <div class="max-w-5xl mx-auto px-4 sm:px-8 mt-16">
        <!-- WORK / SERVICES (Visually Dominant) -->
        @if($vcard->services && $vcard->services->count() > 0)
            <div class="mb-24">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-10 border-b border-stone-300 pb-6">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.3em] text-stone-500 mb-3">Selected Work</p>
                        <h2 class="text-3xl sm:text-5xl font-serif font-semibold tracking-tight text-stone-950">Services with visual intent</h2>
                    </div>
                    <span class="text-sm font-semibold uppercase tracking-widest text-stone-500">{{ $vcard->services->count() }} {{ \Illuminate\Support\Str::plural('piece', $vcard->services->count()) }}</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 sm:gap-8">
                    @foreach($vcard->services as $service)
                        <article class="group flex flex-col bg-white border border-stone-200 shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-300 overflow-hidden @if($loop->first) md:col-span-2 @endif">
                            @if($service->image)
                                <div class="w-full @if($loop->first) aspect-video @else aspect-[4/3] @endif bg-stone-100 overflow-hidden relative">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700">
                                    <div class="absolute inset-0 bg-gradient-to-t from-black/35 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                                    <span class="absolute left-5 top-5 inline-flex h-10 w-10 items-center justify-center rounded-full bg-white/90 text-sm font-bold text-stone-950 shadow-sm">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                </div>
                            @else
                                <!-- Graceful fallback for missing image -->
                                <div class="w-full @if($loop->first) aspect-video @else aspect-[4/3] @endif bg-stone-950 text-white flex items-end border-b border-stone-100 relative overflow-hidden">
                                    <div class="absolute -right-8 -top-8 h-40 w-40 rounded-full border border-white/10"></div>
                                    <div class="absolute -left-10 bottom-10 h-32 w-32 rounded-full border border-white/10"></div>
                                    <span class="absolute left-5 top-5 inline-flex h-10 w-10 items-center justify-center rounded-full bg-white text-sm font-bold text-stone-950">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                    <h3 class="relative p-6 sm:p-8 text-3xl sm:text-5xl font-serif font-light leading-tight break-words">{{ $service->title }}</h3>
                                </div>
                            @endif
                            <div class="p-6 sm:p-8 flex flex-col flex-1">
                                <h3 class="text-xl sm:text-2xl font-semibold text-stone-950 mb-3 break-words">{{ $service->title }}</h3>
                                @if($service->description)
                                    <p class="text-stone-600 leading-relaxed mb-6 flex-1 break-words">{{ $service->description }}</p>
                                @endif
                                @if($service->url)
                                    <div class="mt-auto pt-4 border-t border-stone-100">
                                        <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center text-sm font-bold tracking-wide text-stone-950 hover:text-stone-500 transition-colors uppercase">
                                            View case study
                                            <svg class="w-4 h-4 ml-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="square" stroke-linejoin="miter" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3" /></svg>
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        @endif

        @if($vcard->bio)
            <div class="max-w-3xl mb-20 border-l-4 border-stone-900 pl-6 sm:pl-8">
                <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400 mb-6">About</h2>
                <p class="text-xl sm:text-2xl text-stone-800 font-serif leading-relaxed break-words">
                    {!! nl2br(e($vcard->bio)) !!}
                </p>
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-16 pb-12 border-b border-stone-200">
            <!-- CONTACT -->
            @if($vcard->email || $vcard->phone || $vcard->whatsapp || $vcard->website || $vcard->address)
            <div>
                <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400 mb-8">Contact Info</h2>
                <div class="space-y-6">
                    @if($vcard->email)
                        <div>
                            <p class="text-sm font-semibold text-stone-500 uppercase tracking-wider mb-1">Email</p>
                            <a href="mailto:{{ $vcard->email }}" class="text-lg text-stone-900 hover:text-stone-600 transition-colors border-b border-stone-900 pb-0.5 break-all"><bdi dir="ltr">{{ $vcard->email }}</bdi></a>
                        </div>
                    @endif
                    @if($vcard->phone)
                        <div>
                            <p class="text-sm font-semibold text-stone-500 uppercase tracking-wider mb-1">Phone</p>
                            <a href="tel:{{ preg_replace('/[^0-9\+]/', '', $vcard->phone) }}" class="text-lg text-stone-900 hover:text-stone-600 transition-colors break-all"><bdi dir="ltr">{{ $vcard->phone }}</bdi></a>
                        </div>
                    @endif
                    @if($vcard->whatsapp)
                        <div>
                            <p class="text-sm font-semibold text-stone-500 uppercase tracking-wider mb-1">WhatsApp</p>
                            <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="text-lg text-stone-900 hover:text-stone-600 transition-colors break-all"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></a>
                        </div>
                    @endif
                    @if($vcard->website)
                        <div>
                            <p class="text-sm font-semibold text-stone-500 uppercase tracking-wider mb-1">Website</p>
                            <a href="{{ $vcard->website }}" target="_blank" rel="noopener noreferrer" class="text-lg text-stone-900 hover:text-stone-600 transition-colors border-b border-stone-900 pb-0.5 break-all">{{ str_replace(['https://', 'http://'], '', $vcard->website) }}</a>
                        </div>
                    @endif
                    @if($vcard->address)
                        <div>
                            <p class="text-sm font-semibold text-stone-500 uppercase tracking-wider mb-1">Office</p>
                            <p class="text-lg text-stone-900 leading-relaxed break-words">{!! nl2br(e($vcard->address)) !!}</p>
                        </div>
                    @endif
                </div>
            </div>
            @endif

            <!-- SOCIAL PRESENCE -->
            @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div>
                <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400 mb-8">Social Presence</h2>
                <div class="flex flex-col gap-4">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 group p-4 border border-stone-200 bg-white hover:border-stone-900 transition-colors">
                            <div class="text-stone-400 group-hover:text-stone-900 transition-colors">
                                @include('vcardnfc::public.components.social-icon', ['platform' => $social->platform, 'class' => 'w-6 h-6'])
                            </div>
                            <span class="text-lg font-medium text-stone-900">{{ ucfirst($social->platform) }}</span>
                            <svg class="w-5 h-5 ml-auto text-stone-300 group-hover:text-stone-900 transition-colors" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="square" stroke-linejoin="miter" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" /></svg>
                        </a>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        <div class="pt-12">
                        <div class="py-6 text-center text-stone-500 border-t border-stone-200">
                <p class="text-xs font-medium tracking-wide">Powered by <span class="font-bold text-stone-700">{{ app_identity() }}</span></p>
            </div>
        </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
