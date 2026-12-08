@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_description', e($vcard->bio ?? 'Connect with ' . $vcard->name))
@section('og_image', e($vcard->profile_photo_url ?: global_asset('vendor/vcardnfc/previews/default.png')))

@section('content')
<div class="vcard-template-minimal min-h-screen bg-white font-sans text-neutral-900 flex justify-center py-10 sm:py-24 selection:bg-neutral-900 selection:text-white px-4">
    <div class="w-full max-w-xl">
        @if($vcard->cover_image_url)
            <figure class="mb-12 border-y border-neutral-100 py-3">
                <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-28 sm:h-36 object-cover grayscale opacity-85">
            </figure>
        @endif

        <!-- HEADER -->
        <header class="mb-16">
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-6 sm:gap-8">
                @if($vcard->profile_photo_url)
                    <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 sm:w-32 sm:h-32 object-cover rounded-full grayscale hover:grayscale-0 transition-all duration-500 shrink-0 border border-neutral-100">
                @endif
                <div class="min-w-0">
                    <h1 class="text-3xl sm:text-4xl font-light tracking-tight text-neutral-900 mb-2 break-words">{{ $vcard->name }}</h1>
                    @if($vcard->title || $vcard->company)
                        <p class="text-lg text-neutral-500 font-medium break-words">
                            @if($vcard->title){{ $vcard->title }}@endif
                            @if($vcard->title && $vcard->company) <span class="mx-2 text-neutral-300">|</span> @endif
                            @if($vcard->company){{ $vcard->company }}@endif
                        </p>
                    @endif
                </div>
            </div>

            @if($vcard->bio)
                <div class="mt-8 text-neutral-600 text-lg leading-relaxed font-light max-w-lg break-words">
                    {!! nl2br(e($vcard->bio)) !!}
                </div>
            @endif
        </header>

        <!-- CONTACT -->
        @if($vcard->email || $vcard->phone || $vcard->website || $vcard->address || $vcard->whatsapp)
        <section class="mb-16">
            <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-400 mb-6 pb-2 border-b border-neutral-100">Contact</h2>
            <ul class="space-y-4">
                @if($vcard->email)
                <li>
                    <a href="mailto:{{ $vcard->email }}" class="group flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-8 text-neutral-600 hover:text-neutral-900 transition-colors">
                        <span class="text-sm font-medium w-24 shrink-0">Email</span>
                        <span class="font-light break-all"><bdi dir="ltr">{{ $vcard->email }}</bdi></span>
                    </a>
                </li>
                @endif
                @if($vcard->phone)
                <li>
                    <a href="tel:{{ preg_replace('/[^0-9\+]/', '', $vcard->phone) }}" class="group flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-8 text-neutral-600 hover:text-neutral-900 transition-colors">
                        <span class="text-sm font-medium w-24 shrink-0">Phone</span>
                        <span class="font-light break-all"><bdi dir="ltr">{{ $vcard->phone }}</bdi></span>
                    </a>
                </li>
                @endif
                @if($vcard->whatsapp)
                <li>
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $vcard->whatsapp) }}" target="_blank" rel="noopener noreferrer" class="group flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-8 text-neutral-600 hover:text-neutral-900 transition-colors">
                        <span class="text-sm font-medium w-24 shrink-0">WhatsApp</span>
                        <span class="font-light break-all"><bdi dir="ltr">{{ $vcard->whatsapp }}</bdi></span>
                    </a>
                </li>
                @endif
                @if($vcard->website)
                <li>
                    <a href="{{ $vcard->website }}" target="_blank" rel="noopener noreferrer" class="group flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-8 text-neutral-600 hover:text-neutral-900 transition-colors">
                        <span class="text-sm font-medium w-24 shrink-0">Website</span>
                        <span class="font-light break-all">{{ str_replace(['https://', 'http://'], '', $vcard->website) }}</span>
                    </a>
                </li>
                @endif
                @if($vcard->address)
                <li class="flex flex-col sm:flex-row gap-1 sm:gap-8 text-neutral-600">
                    <span class="text-sm font-medium w-24 shrink-0 pt-1">Address</span>
                    <span class="font-light leading-relaxed break-words">{!! nl2br(e($vcard->address)) !!}</span>
                </li>
                @endif
            </ul>
        </section>
        @endif

        <!-- SOCIAL LINKS -->
        @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
        <section class="mb-16">
            <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-400 mb-6 pb-2 border-b border-neutral-100">Social</h2>
            <div class="flex flex-wrap gap-6">
                @foreach($vcard->socialLinks as $social)
                    <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="text-neutral-400 hover:text-neutral-900 transition-colors" aria-label="{{ ucfirst($social->platform) }}">
                        @include('vcardnfc::public.components.social-icon', ['platform' => $social->platform, 'class' => 'w-6 h-6'])
                    </a>
                @endforeach
            </div>
        </section>
        @endif

        <!-- SERVICES -->
        @if($vcard->services && $vcard->services->count() > 0)
        <section class="mb-16">
            <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-400 mb-6 pb-2 border-b border-neutral-100">Services</h2>
            <div class="space-y-10">
                @foreach($vcard->services as $service)
                    <div class="flex flex-col sm:flex-row gap-6 items-start">
                        @if($service->image)
                            <div class="w-full sm:w-32 h-32 shrink-0 bg-neutral-100">
                                <img src="{{ asset($asset_prefix . 'storage/' . $service->image) }}" alt="{{ $service->title }}" class="w-full h-full object-cover grayscale contrast-110">
                            </div>
                        @endif
                        <div class="flex-1">
                            <h3 class="text-lg font-medium text-neutral-900 mb-2 break-words">{{ $service->title }}</h3>
                            @if($service->description)
                                <p class="text-neutral-500 font-light leading-relaxed mb-3 break-words">{{ $service->description }}</p>
                            @endif
                            @if($service->url)
                                <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center text-sm font-medium text-neutral-900 hover:text-neutral-500 transition-colors">
                                    View Details &rarr;
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        <!-- ACTIONS -->
        <div class="flex flex-col sm:flex-row gap-4 pt-8 border-t border-neutral-100">
            <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="inline-flex items-center justify-center px-6 py-3 border border-neutral-900 text-neutral-900 bg-transparent hover:bg-neutral-900 hover:text-white transition-colors text-sm font-medium rounded-none">
                Save Contact
            </a>
            <button type="button" class="vcard-qr-trigger inline-flex items-center justify-center px-6 py-3 border border-neutral-200 text-neutral-600 bg-transparent hover:border-neutral-900 hover:text-neutral-900 transition-colors text-sm font-medium rounded-none">
                QR Code
            </button>
        </div>

                <div class="pt-12 text-center text-neutral-400">
            <p class="text-xs font-medium tracking-wide">Powered by <span class="font-bold text-neutral-600">{{ app_identity() }}</span></p>
        </div>

    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
