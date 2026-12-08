@extends('vcardnfc::public.layout')
@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@section('title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))
@section('og_description', e($vcard->bio ?? 'Connect with ' . $vcard->name))
@section('og_image', e($vcard->profile_photo_url ?: global_asset('vendor/vcardnfc/previews/default.png')))

@section('content')
<div class="min-h-screen bg-[var(--vcard-background)] py-0 sm:py-8 lg:py-12">
    <div class="mx-auto max-w-5xl px-0 sm:px-6 lg:px-8">
        <div class="bg-[var(--vcard-surface)] sm:rounded-3xl shadow-sm sm:shadow-xl overflow-hidden ring-1 ring-[var(--vcard-border)] lg:flex lg:flex-row">

            <!-- Left Sidebar (Identity) -->
            <div class="lg:w-5/12 lg:flex-shrink-0 border-b lg:border-b-0 lg:border-r border-[var(--vcard-border)] bg-[var(--vcard-surface)] relative flex flex-col">
                <!-- Cover Image -->
                <div class="h-48 lg:h-56 w-full relative">
                    @if($vcard->cover_image_url)
                        <img src="{{ $vcard->cover_image_url }}" alt="Cover" class="w-full h-full object-cover">
                    @else
                        <div class="w-full h-full bg-[var(--vcard-primary-strong)] opacity-90"></div>
                    @endif
                </div>

                <!-- Profile Photo -->
                <div class="relative px-6 sm:px-8 -mt-16 flex justify-start">
                    @include('vcardnfc::public.components.profile-image', ['vcard' => $vcard, 'size' => 'h-32 w-32'])
                </div>

                <!-- Header Info -->
                <div class="px-6 sm:px-8 mt-6 break-words flex-1">
                    <h1 class="text-3xl font-extrabold tracking-tight text-[var(--vcard-primary-strong)]">{{ $vcard->name }}</h1>
                    @if($vcard->title)
                        <p class="text-base font-semibold tracking-wide uppercase text-[var(--vcard-accent)] mt-2">{{ $vcard->title }}</p>
                    @endif
                    @if($vcard->company)
                        <p class="text-sm font-medium text-[var(--vcard-muted)] mt-1">{{ $vcard->company }}</p>
                    @endif

                    <!-- Social Links -->
                    <div class="mt-8">
                        @include('vcardnfc::public.components.social-links', ['links' => $vcard->socialLinks, 'variant' => 'default'])
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="p-6 sm:p-8 bg-[var(--vcard-background)]/50 mt-8 border-t border-[var(--vcard-border)]">
                    @include('vcardnfc::public.components.contact-actions', ['vcard' => $vcard, 'variant' => 'primary'])
                </div>
            </div>

            <!-- Right Content (Details & Services) -->
            <div class="lg:w-7/12 p-6 sm:p-8 lg:p-12 space-y-12 bg-[var(--vcard-surface)]">

                <!-- Bio -->
                @if($vcard->bio)
                <div class="break-words">
                    <h3 class="text-xs font-bold uppercase tracking-widest text-[var(--vcard-muted)] mb-4">About Me</h3>
                    <p class="text-base text-[var(--vcard-text)] leading-relaxed whitespace-pre-line">{{ $vcard->bio }}</p>
                </div>
                @endif

                <!-- Contact Info -->
                @if($vcard->phone || $vcard->email || $vcard->website || $vcard->whatsapp || $vcard->address)
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-widest text-[var(--vcard-muted)] mb-4">Contact Details</h3>
                    <div class="flex flex-col gap-5">
                        @if($vcard->phone)
                            @include('vcardnfc::public.components.contact-item', [
                                'icon' => '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>',
                                'label' => 'Phone',
                                'value' => $vcard->phone,
                                'url' => 'tel:' . preg_replace('/[^0-9\+]/', '', $vcard->phone)
                            ])
                        @endif

                        @if($vcard->whatsapp)
                            @include('vcardnfc::public.components.contact-item', [
                                'icon' => '<svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>',
                                'label' => 'WhatsApp',
                                'value' => 'WhatsApp',
                                'url' => 'https://wa.me/' . preg_replace('/[^0-9]/', '', $vcard->whatsapp)
                            ])
                        @endif

                        @if($vcard->email)
                            @include('vcardnfc::public.components.contact-item', [
                                'icon' => '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>',
                                'label' => 'Email',
                                'value' => $vcard->email,
                                'url' => 'mailto:' . $vcard->email
                            ])
                        @endif

                        @if($vcard->website)
                            @include('vcardnfc::public.components.contact-item', [
                                'icon' => '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" /></svg>',
                                'label' => 'Website',
                                'value' => str_replace(['https://', 'http://'], '', $vcard->website),
                                'url' => str_starts_with($vcard->website, 'http') ? $vcard->website : 'https://' . $vcard->website
                            ])
                        @endif

                        @if($vcard->address)
                            @include('vcardnfc::public.components.contact-item', [
                                'icon' => '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>',
                                'label' => 'Address',
                                'value' => $vcard->address,
                                'isAddress' => true
                            ])
                        @endif
                    </div>
                </div>
                @endif

                <!-- Services -->
                @if($vcard->services->isNotEmpty())
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-widest text-[var(--vcard-muted)] mb-4">Services</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                        @foreach($vcard->services as $service)
                            @include('vcardnfc::public.components.service-card', ['service' => $service])
                        @endforeach
                    </div>
                </div>
                @endif

            </div>
        </div>

                <div class="mt-8 pb-8 text-center">
            <p class="text-xs text-[var(--vcard-muted)] font-medium">Powered by {{ app_identity() }}</p>
        </div>
    </div>
</div>

@include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
@endsection
