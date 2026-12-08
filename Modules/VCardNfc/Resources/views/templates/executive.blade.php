@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_description', e($vcard->bio ?? 'Connect with ' . $vcard->name))
@section('og_image', e($vcard->profile_photo_url ?: global_asset('vendor/vcardnfc/previews/default.png')))

@section('content')
<div class="vcard-template-executive min-h-screen bg-slate-50 py-0 sm:py-8 lg:py-12 font-sans text-slate-800">
    <div class="mx-auto max-w-3xl px-0 sm:px-6 lg:px-8">
        <div class="bg-white sm:rounded-2xl shadow-2xl overflow-hidden flex flex-col relative">

            <!-- 1. CORPORATE COVER / HEADER -->
            <div class="relative w-full h-48 sm:h-56 bg-slate-900 flex items-center justify-center border-b-4 border-amber-500 overflow-hidden">
                @if($vcard->cover_image_url)
                    <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="absolute inset-0 w-full h-full object-cover object-center">
                    <!-- Restrained gradient just for the top area where the company text might appear -->
                    <div class="absolute inset-0 bg-gradient-to-b from-slate-900/60 via-transparent to-transparent h-1/2"></div>
                @else
                    <div class="absolute inset-0 bg-gradient-to-t from-slate-900/80 to-transparent"></div>
                @endif

                @if($vcard->company)
                <!-- Optional company identity in header -->
                <div class="absolute top-6 right-6 z-10 text-right">
                    <span class="text-amber-500/90 text-sm font-semibold tracking-widest uppercase shadow-sm drop-shadow-md">{{ $vcard->company }}</span>
                </div>
                @endif
            </div>

            <!-- Profile & Identity -->
            <div class="px-6 sm:px-12 relative -mt-16 sm:-mt-20">
                <div class="flex flex-col sm:flex-row gap-6 items-start sm:items-end">
                    <!-- Profile Image overlaps header and white area -->
                    <div class="relative z-10">
                        <div class="w-32 h-32 sm:w-40 sm:h-40 rounded-full border-4 border-white shadow-md bg-white overflow-hidden flex-shrink-0">
                            @if($vcard->profile_photo_url)
                                <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full bg-slate-200 flex items-center justify-center text-slate-400">
                                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- 2. IDENTITY HIERARCHY -->
                    <div class="flex-1 pb-2 w-full text-left">
                        <h1 class="text-3xl sm:text-4xl font-serif font-bold text-slate-900 leading-tight">{{ $vcard->name }}</h1>
                        <div class="mt-1 flex flex-col sm:flex-row sm:items-center sm:gap-2 text-base sm:text-lg text-slate-600">
                            @if($vcard->title)
                                <span class="font-medium text-amber-600">{{ $vcard->title }}</span>
                            @endif
                            @if($vcard->title && $vcard->company)
                                <span class="hidden sm:inline-block text-slate-300">&bull;</span>
                            @endif
                            @if($vcard->company)
                                <span class="font-normal">{{ $vcard->company }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- 4. QUICK ACTION ROW -->
                <div class="mt-8 pt-6 border-t border-slate-100">
                    <div class="grid grid-cols-2 sm:flex sm:flex-row gap-3">
                        @if($vcard->phone)
                            <a href="tel:{{ preg_replace('/[^0-9\+]/', '', $vcard->phone) }}" class="flex-1 flex items-center justify-center gap-2 bg-slate-900 hover:bg-slate-800 text-white py-3 px-4 rounded shadow-sm transition-colors text-sm font-medium">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                                Call
                            </a>
                        @endif
                        @if($vcard->email)
                            <a href="mailto:{{ $vcard->email }}" class="flex-1 flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 text-slate-800 py-3 px-4 rounded shadow-sm transition-colors text-sm font-medium border border-slate-200">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                Email
                            </a>
                        @endif
                        @if($vcard->website)
                            <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex-1 flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 text-slate-800 py-3 px-4 rounded shadow-sm transition-colors text-sm font-medium border border-slate-200">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" /></svg>
                                Website
                            </a>
                        @endif
                        <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex-1 sm:flex-none flex items-center justify-center gap-2 bg-amber-500 hover:bg-amber-600 text-slate-900 py-3 px-6 rounded shadow-sm transition-colors text-sm font-semibold">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                            Save
                        </a>
                        <button type="button" class="vcard-qr-trigger flex-1 sm:flex-none flex items-center justify-center gap-2 bg-slate-100 hover:bg-slate-200 text-slate-800 py-3 px-4 rounded shadow-sm transition-colors text-sm font-medium border border-slate-200">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
                            QR
                        </button>
                    </div>
                </div>
            </div>

            <div class="px-6 sm:px-12 py-8 mt-4 grid grid-cols-1 md:grid-cols-2 gap-8">
                <!-- Left Column -->
                <div class="space-y-8">
                    <!-- 3. CONTACT PRESENTATION -->
                    @if($vcard->phone || $vcard->email || $vcard->website || $vcard->whatsapp || $vcard->address)
                    <div>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400 mb-4 border-b border-slate-100 pb-2">Contact Info</h3>
                        <ul class="space-y-4">
                            @if($vcard->phone)
                            <li class="flex items-start gap-4">
                                <div class="mt-1 flex-shrink-0 w-8 h-8 rounded-full bg-slate-50 flex items-center justify-center text-amber-500 border border-slate-100">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                                </div>
                                <div class="break-all">
                                    <span class="block text-xs text-slate-500 font-medium uppercase tracking-wide">Phone</span>
                                    <a href="tel:{{ preg_replace('/[^0-9\+]/', '', $vcard->phone) }}" class="text-slate-800 hover:text-amber-600 font-medium transition-colors"><bdi dir="ltr">{{ $vcard->phone }}</bdi></a>
                                </div>
                            </li>
                            @endif

                            @if($vcard->whatsapp)
                            <li class="flex items-start gap-4">
                                <div class="mt-1 flex-shrink-0 w-8 h-8 rounded-full bg-slate-50 flex items-center justify-center text-amber-500 border border-slate-100">
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                                </div>
                                <div class="break-all">
                                    <span class="block text-xs text-slate-500 font-medium uppercase tracking-wide">WhatsApp</span>
                                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="text-slate-800 hover:text-amber-600 font-medium transition-colors"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></a>
                                </div>
                            </li>
                            @endif

                            @if($vcard->email)
                            <li class="flex items-start gap-4">
                                <div class="mt-1 flex-shrink-0 w-8 h-8 rounded-full bg-slate-50 flex items-center justify-center text-amber-500 border border-slate-100">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                </div>
                                <div class="break-all">
                                    <span class="block text-xs text-slate-500 font-medium uppercase tracking-wide">Email</span>
                                    <a href="mailto:{{ $vcard->email }}" class="text-slate-800 hover:text-amber-600 font-medium transition-colors"><bdi dir="ltr">{{ $vcard->email }}</bdi></a>
                                </div>
                            </li>
                            @endif

                            @if($vcard->website)
                            <li class="flex items-start gap-4">
                                <div class="mt-1 flex-shrink-0 w-8 h-8 rounded-full bg-slate-50 flex items-center justify-center text-amber-500 border border-slate-100">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" /></svg>
                                </div>
                                <div class="break-all">
                                    <span class="block text-xs text-slate-500 font-medium uppercase tracking-wide">Website</span>
                                    <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="text-slate-800 hover:text-amber-600 font-medium transition-colors">{{ str_replace(['https://', 'http://'], '', $vcard->website) }}</a>
                                </div>
                            </li>
                            @endif

                            @if($vcard->address)
                            <li class="flex items-start gap-4">
                                <div class="mt-1 flex-shrink-0 w-8 h-8 rounded-full bg-slate-50 flex items-center justify-center text-amber-500 border border-slate-100">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                                </div>
                                <div class="break-words">
                                    <span class="block text-xs text-slate-500 font-medium uppercase tracking-wide">Address</span>
                                    <a href="https://maps.google.com/?q={{ urlencode($vcard->address) }}" target="_blank" rel="noopener noreferrer" class="text-slate-800 hover:text-amber-600 font-medium transition-colors">{{ $vcard->address }}</a>
                                </div>
                            </li>
                            @endif
                        </ul>
                    </div>
                    @endif

                    <!-- Social Links -->
                    @if($vcard->socialLinks->isNotEmpty())
                    <div>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400 mb-4 border-b border-slate-100 pb-2">Social Profiles</h3>
                        <div class="flex flex-wrap gap-3">
                            @foreach($vcard->socialLinks as $link)
                            <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" class="w-10 h-10 rounded bg-slate-900 text-white flex items-center justify-center hover:bg-slate-800 hover:text-amber-400 transition-colors shadow-sm" aria-label="{{ $link->platform }}">
                                <!-- Minimal implementation of social icon mapping, fallback to generic link -->
                                @switch(strtolower($link->platform))
                                    @case('facebook')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M22.675 0h-21.35c-.732 0-1.325.593-1.325 1.325v21.351c0 .731.593 1.324 1.325 1.324h11.495v-9.294h-3.128v-3.622h3.128v-2.671c0-3.1 1.893-4.788 4.659-4.788 1.325 0 2.463.099 2.795.143v3.24l-1.918.001c-1.504 0-1.795.715-1.795 1.763v2.312h3.587l-.467 3.622h-3.12v9.293h6.116c.73 0 1.323-.593 1.323-1.325v-21.35c0-.732-.593-1.325-1.325-1.325z"/></svg>
                                        @break
                                    @case('twitter')
                                    @case('x')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.008 4.15H5.078z"/></svg>
                                        @break
                                    @case('linkedin')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
                                        @break
                                    @case('instagram')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg>
                                        @break
                                    @case('youtube')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 00-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 00.502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 002.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 002.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
                                        @break
                                    @case('github')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg>
                                        @break
                                    @default
                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" /></svg>
                                @endswitch
                            </a>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>

                <!-- Right Column -->
                <div class="space-y-8">
                    <!-- 5. ABOUT SECTION -->
                    @if($vcard->bio)
                    <div class="bg-slate-900 rounded-xl p-6 sm:p-8 shadow-lg text-white">
                        <h3 class="text-sm font-bold uppercase tracking-wider text-amber-500 mb-4 border-b border-slate-700 pb-2">Professional Profile</h3>
                        <p class="text-sm sm:text-base text-slate-300 leading-relaxed whitespace-pre-line">{{ $vcard->bio }}</p>
                    </div>
                    @endif
                </div>
            </div>

            <!-- 5. SERVICES SECTION -->
            @if($vcard->services->isNotEmpty())
            <div class="px-6 sm:px-12 py-8 bg-slate-900 mt-4 border-t-4 border-slate-800">
                <h3 class="text-sm font-bold uppercase tracking-wider text-amber-500 mb-6 text-center">Expertise & Offerings</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    @foreach($vcard->services as $service)
                    <div class="bg-slate-800 rounded-xl p-6 border border-slate-700 hover:border-amber-500/50 transition-colors shadow-md flex flex-col h-full">
                        @if($service->image)
                            <div class="h-40 -mx-6 -mt-6 mb-4 rounded-t-xl overflow-hidden bg-slate-900">
                                <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover">
                            </div>
                        @endif
                        <h4 class="text-lg font-serif font-bold text-white mb-2">{{ $service->title }}</h4>
                        @if($service->description)
                            <p class="text-sm text-slate-300 flex-1 whitespace-pre-line">{{ $service->description }}</p>
                        @endif
                        @if($service->price)
                            <p class="text-sm font-semibold text-amber-500 mt-4">{{ $service->price }}</p>
                        @endif
                        @if($service->url)
                            <a href="{{ str_starts_with($service->url, 'http') ? $service->url : 'https://' . $service->url }}" target="_blank" rel="noopener noreferrer" class="mt-4 inline-block bg-white hover:bg-amber-50 text-slate-900 text-xs font-bold uppercase tracking-wider py-2 px-4 rounded transition-colors text-center shadow-sm">View Details</a>
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

                        <div class="py-6 text-center bg-slate-50 border-t border-slate-100">
                <p class="text-xs text-slate-400 font-medium tracking-wide">Powered by <span class="text-slate-600 font-bold">{{ app_identity() }}</span></p>
            </div>
        </div>
    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
