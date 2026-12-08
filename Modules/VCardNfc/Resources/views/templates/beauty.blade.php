@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('content')
<div class="min-h-screen bg-stone-50 text-stone-900 vcard-template-beauty font-sans pb-16">
    <style>
        .beauty-bg-primary { background-color: #fff1f2; }
        .beauty-text-accent { color: #e11d48; }
        .beauty-border-accent { border-color: #fecdd3; }
        .beauty-bg-accent { background-color: #e11d48; }
    </style>

    <div class="max-w-xl mx-auto md:py-8 sm:px-4 flex flex-col">

        <!-- Card Container -->
        <div class="order-1 bg-white sm:rounded-3xl shadow-xl overflow-hidden border border-rose-100/80">

            <!-- Hero Banner -->
            <div class="h-44 sm:h-52 bg-rose-50 relative overflow-hidden">
                @if($vcard->cover_image_url)
                    <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover">
                @else
                    <div class="w-full h-full bg-gradient-to-r from-rose-100 via-pink-50 to-stone-100 flex items-center justify-center">
                        <svg class="w-16 h-16 text-rose-300/60" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path></svg>
                    </div>
                @endif
            </div>

            <!-- Profile & Identity -->
            <div class="px-6 pb-6 pt-0 relative">
                <div class="-mt-14 sm:-mt-16 mb-4 flex justify-between items-end">
                    <div class="relative">
                        @if($vcard->profile_photo_url)
                            <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 sm:w-28 sm:h-28 rounded-full object-cover border-4 border-white shadow-md">
                        @else
                            <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-full bg-rose-100 border-4 border-white shadow-md flex items-center justify-center text-3xl font-serif font-bold text-rose-600">
                                {{ mb_strtoupper(mb_substr($vcard->name, 0, 1)) }}
                            </div>
                        @endif
                    </div>
                </div>

                <h1 class="text-2xl sm:text-3xl font-serif font-bold text-stone-900 tracking-tight">{{ $vcard->name }}</h1>
                @if($vcard->title)
                    <p class="text-rose-600 font-medium text-sm sm:text-base mt-0.5">{{ $vcard->title }}</p>
                @endif
                @if($vcard->company)
                    <p class="text-stone-500 text-xs sm:text-sm mt-0.5">{{ $vcard->company }}</p>
                @endif

                @if($vcard->bio)
                    <div class="mt-4 p-4 rounded-2xl bg-rose-50/50 border border-rose-100 text-stone-700 text-sm leading-relaxed">
                        {{ $vcard->bio }}
                    </div>
                @endif

                <!-- Primary Action Buttons -->
                <div class="grid grid-cols-2 gap-3 mt-6">
                    <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="flex items-center justify-center gap-2 bg-rose-600 hover:bg-rose-700 text-white font-semibold py-3 px-4 rounded-2xl shadow-lg shadow-rose-600/20 transition-all text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Save Contact</span>
                    </a>
                    <button type="button" class="vcard-qr-trigger flex items-center justify-center gap-2 bg-stone-100 hover:bg-stone-200 text-stone-800 font-semibold py-3 px-4 rounded-2xl border border-stone-200 transition-all text-xs uppercase tracking-wider">
                        <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                        <span>Share QR</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Contact Channels -->
        @if($vcard->phone || $vcard->whatsapp || $vcard->email || $vcard->website || $vcard->address)
            <div class="order-4 mt-6 space-y-2.5">
                @if($vcard->phone)
                    <a href="tel:{{ $vcard->phone }}" class="flex items-center gap-4 p-4 rounded-2xl bg-white shadow-sm border border-rose-100/80 hover:border-rose-300 transition-colors group">
                        <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Phone</p>
                            <p class="text-sm font-semibold text-stone-800 truncate"><bdi dir="ltr">{{ $vcard->phone }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->whatsapp)
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-2xl bg-white shadow-sm border border-rose-100/80 hover:border-emerald-400 transition-colors group">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-1.157 4.228 4.225-1.115z"/></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">WhatsApp</p>
                            <p class="text-sm font-semibold text-stone-800 truncate"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->email)
                    <a href="mailto:{{ $vcard->email }}" class="flex items-center gap-4 p-4 rounded-2xl bg-white shadow-sm border border-rose-100/80 hover:border-rose-300 transition-colors group">
                        <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Email</p>
                            <p class="text-sm font-semibold text-stone-800 truncate"><bdi dir="ltr">{{ $vcard->email }}</bdi></p>
                        </div>
                    </a>
                @endif

                @if($vcard->website)
                    <a href="{{ str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-4 p-4 rounded-2xl bg-white shadow-sm border border-rose-100/80 hover:border-rose-300 transition-colors group">
                        <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center group-hover:scale-105 transition-transform">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Website</p>
                            <p class="text-sm font-semibold text-stone-800 truncate">{{ $vcard->website }}</p>
                        </div>
                    </a>
                @endif

                @if($vcard->address)
                    <div class="flex items-center gap-4 p-4 rounded-2xl bg-white shadow-sm border border-rose-100/80">
                        <div class="w-10 h-10 rounded-xl bg-stone-100 text-stone-600 flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-stone-400 font-semibold uppercase tracking-wider">Location</p>
                            <p class="text-sm font-semibold text-stone-800 whitespace-pre-wrap">{{ $vcard->address }}</p>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <!-- Social Media -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
            <div class="order-3 mt-8">
                <p class="text-xs font-semibold text-stone-400 uppercase tracking-widest mb-3 text-center">Social Networks</p>
                <div class="flex justify-center gap-3 flex-wrap">
                    @foreach($vcard->socialLinks as $social)
                        <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="w-11 h-11 rounded-full bg-white shadow-sm border border-rose-100 flex items-center justify-center text-stone-700 hover:bg-rose-600 hover:text-white hover:border-rose-600 transition-all">
                            <span class="sr-only">{{ $social->platform }}</span>
                            @if($social->platform === 'instagram')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                            @elseif($social->platform === 'facebook')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M9 8h-3v4h3v12h5v-12h3.642l.358-4h-4v-1.667c0-.955.192-1.333 1.115-1.333h2.885v-5h-3.808c-3.596 0-5.192 1.583-5.192 4.615v3.385z"/></svg>
                            @elseif($social->platform === 'pinterest')
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12.017 0C5.396 0 .029 5.367.029 11.987c0 5.079 3.158 9.417 7.618 11.162-.105-.949-.199-2.403.041-3.439.219-.937 1.406-5.957 1.406-5.957s-.359-.72-.359-1.781c0-1.663.967-2.911 2.168-2.911 1.024 0 1.518.769 1.518 1.688 0 1.029-.653 2.567-.992 3.992-.285 1.193.6 2.165 1.775 2.165 2.128 0 3.768-2.245 3.768-5.487 0-2.861-2.063-4.869-5.008-4.869-3.41 0-5.409 2.562-5.409 5.199 0 1.033.394 2.143.889 2.741.099.12.112.225.085.345-.09.375-.293 1.199-.334 1.363-.053.225-.172.271-.401.165-1.495-.69-2.433-2.878-2.433-4.646 0-3.776 2.748-7.252 7.92-7.252 4.158 0 7.392 2.967 7.392 6.923 0 4.135-2.607 7.462-6.233 7.462-1.214 0-2.354-.629-2.758-1.379l-.749 2.848c-.269 1.045-1.004 2.352-1.498 3.146 1.123.345 2.306.535 3.55.535 6.607 0 11.985-5.365 11.985-11.987C24.002 5.367 18.624 0 12.017 0z"/></svg>
                            @else
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Services Menu -->
        @if($vcard->services && $vcard->services->count() > 0)
            <div class="order-2 mt-8">
                <h2 class="text-xs font-serif font-bold text-stone-500 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                    <span>Services</span>
                </h2>

                <div class="space-y-4">
                    @foreach($vcard->services as $service)
                        <div class="bg-white rounded-2xl shadow-sm border border-rose-100/80 overflow-hidden flex flex-col sm:flex-row">
                            @if($service->image)
                                <div class="sm:w-2/5 h-52 sm:h-auto shrink-0 bg-rose-50">
                                    <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover">
                                </div>
                            @endif
                            <div class="p-5 flex-grow flex flex-col justify-between">
                                <div>
                                    <h3 class="text-base font-serif font-bold text-stone-900 mb-1">{{ $service->title }}</h3>
                                    @if($service->description)
                                        <p class="text-stone-600 text-xs leading-relaxed mb-3">{{ $service->description }}</p>
                                    @endif
                                </div>
                                @if($service->price || $service->url)
                                    <div class="pt-3 border-t border-rose-50 flex items-center justify-between mt-2">
                                        @if($service->price)
                                            <span class="text-sm font-bold text-rose-600">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                        @endif
                                        @if($service->url)
                                            <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="ml-auto text-xs font-semibold text-rose-600 hover:underline">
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
                    <div class="order-5 mt-12 text-center text-stone-400 text-xs">
                <p>Powered by <span class="text-stone-600 font-semibold">{{ app_identity() }}</span></p>
            </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
