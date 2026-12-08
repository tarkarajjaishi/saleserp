@extends('vcardnfc::public.layout')

@section('content')
<div class="min-h-screen bg-gray-50 vcard-template-consultant font-serif text-gray-900 pb-16">
    <style>
        .consultant-bg-primary { background-color: #111827; }
        .consultant-text-primary { color: #111827; }
        .consultant-border-primary { border-color: #111827; }
        .consultant-accent { color: #b91c1c; } /* A deep red accent */
        .font-sans-alt { font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
    </style>

    <div class="max-w-4xl mx-auto md:py-12 md:px-6">
        <div class="bg-white md:shadow-2xl md:rounded-sm overflow-hidden flex flex-col md:flex-row min-h-[600px]">

            <!-- Left Side / Identity (Dark) -->
            <div class="w-full md:w-2/5 consultant-bg-primary text-white p-8 md:p-12 flex flex-col relative">
                @if($vcard->cover_image_url)
                    <div class="absolute inset-0 opacity-20">
                        <img src="{{ $vcard->cover_image_url }}" alt="Background" class="w-full h-full object-cover grayscale mix-blend-overlay">
                    </div>
                @endif

                <div class="relative z-10 flex-grow flex flex-col">
                    <div class="mb-12">
                        @if($vcard->profile_photo_url)
                            <img src="{{ $vcard->profile_photo_url }}" alt="{{ $vcard->name }}" class="w-24 h-24 object-cover border border-gray-600 p-1 bg-gray-800">
                        @else
                            <div class="w-24 h-24 border border-gray-600 bg-gray-800 flex items-center justify-center text-3xl font-light">
                                {{ mb_substr($vcard->name, 0, 1) }}
                            </div>
                        @endif
                    </div>

                    <div class="mt-auto">
                        <h1 class="text-4xl md:text-5xl font-normal leading-tight mb-4">{{ $vcard->name }}</h1>
                        @if($vcard->title)
                            <p class="text-lg text-gray-400 font-sans-alt tracking-wide uppercase text-sm mb-2">{{ $vcard->title }}</p>
                        @endif
                        @if($vcard->company)
                            <p class="text-md text-gray-300 font-sans-alt">{{ $vcard->company }}</p>
                        @endif

                        <div class="w-12 h-1 bg-red-700 mt-8 mb-8"></div>

                        <div class="flex flex-col gap-4 font-sans-alt text-sm">
                            <a href="{{ route('vcardnfc.public.vcf', $vcard->slug) }}" class="inline-flex justify-between items-center px-5 py-3 border border-gray-600 hover:bg-white hover:text-gray-900 transition-colors uppercase tracking-wider font-semibold">
                                <span>Save Contact</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"></path></svg>
                            </a>
                            <button type="button" class="vcard-qr-trigger inline-flex justify-between items-center px-5 py-3 border border-transparent bg-gray-800 hover:bg-gray-700 transition-colors uppercase tracking-wider font-semibold text-left">
                                <span>Share QR</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Side / Content (Light) -->
            <div class="w-full md:w-3/5 p-8 md:p-12 flex flex-col">

                @if($vcard->bio)
                    <div class="mb-12">
                        <h2 class="text-xs uppercase tracking-widest text-gray-500 font-sans-alt mb-4 font-bold">Profile</h2>
                        <div class="text-lg leading-relaxed text-gray-800">{{ $vcard->bio }}</div>
                    </div>
                @endif

                <div class="mb-12">
                    <h2 class="text-xs uppercase tracking-widest text-gray-500 font-sans-alt mb-6 font-bold">Contact</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-y-6 gap-x-8 font-sans-alt text-sm">
                        @if($vcard->email)
                            <div>
                                <span class="block text-gray-400 text-xs uppercase tracking-wider mb-1">Email</span>
                                <a href="mailto:{{ $vcard->email }}" class="text-gray-900 hover:text-red-700 transition-colors font-medium break-all"><bdi dir="ltr">{{ $vcard->email }}</bdi></a>
                            </div>
                        @endif
                        @if($vcard->phone)
                            <div>
                                <span class="block text-gray-400 text-xs uppercase tracking-wider mb-1">Phone</span>
                                <a href="tel:{{ $vcard->phone }}" class="text-gray-900 hover:text-red-700 transition-colors font-medium"><bdi dir="ltr">{{ $vcard->phone }}</bdi></a>
                            </div>
                        @endif
                        @if($vcard->website)
                            <div class="sm:col-span-2">
                                <span class="block text-gray-400 text-xs uppercase tracking-wider mb-1">Website</span>
                                <a href="{{ $vcard->website }}" target="_blank" rel="noopener noreferrer" class="text-gray-900 hover:text-red-700 transition-colors font-medium break-all">{{ $vcard->website }}</a>
                            </div>
                        @endif
                        @if($vcard->address)
                            <div class="sm:col-span-2 mt-2 pt-6 border-t border-gray-100">
                                <span class="block text-gray-400 text-xs uppercase tracking-wider mb-2">Office</span>
                                <p class="text-gray-900 leading-snug whitespace-pre-wrap">{{ $vcard->address }}</p>
                            </div>
                        @endif
                    </div>
                </div>

                @if($vcard->socialLinks && $vcard->socialLinks->count() > 0)
                    <div class="mb-12">
                        <div class="flex gap-4 border-t border-b border-gray-100 py-6">
                            @foreach($vcard->socialLinks as $social)
                                <a href="{{ $social->url }}" target="_blank" rel="noopener noreferrer" class="text-gray-400 hover:text-gray-900 transition-colors">
                                    <span class="sr-only">{{ $social->platform }}</span>
                                    @if($social->platform === 'linkedin')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                                    @elseif($social->platform === 'twitter' || $social->platform === 'x')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.008 5.925H5.034z"/></svg>
                                    @elseif($social->platform === 'facebook')
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M9 8h-3v4h3v12h5v-12h3.642l.358-4h-4v-1.667c0-.955.192-1.333 1.115-1.333h2.885v-5h-3.808c-3.596 0-5.192 1.583-5.192 4.615v3.385z"/></svg>
                                    @else
                                        <span class="text-sm font-sans-alt uppercase tracking-widest font-semibold">{{ substr($social->platform, 0, 2) }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($vcard->services && $vcard->services->count() > 0)
                    <div class="mt-auto pt-4">
                        <h2 class="text-xs uppercase tracking-widest text-gray-500 font-sans-alt mb-6 font-bold">Practice Areas</h2>
                        <div class="space-y-8 counter-reset">
                            @foreach($vcard->services as $index => $service)
                                <div class="relative pl-12 group">
                                    <span class="absolute left-0 top-0 text-3xl font-light text-gray-200 group-hover:text-red-700 transition-colors leading-none">
                                        {{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}
                                    </span>
                                    <h3 class="text-xl font-normal text-gray-900 mb-2">{{ $service->title }}</h3>
                                    @if($service->description)
                                        <p class="text-gray-600 text-sm font-sans-alt leading-relaxed mb-3">{{ $service->description }}</p>
                                    @endif
                                    @if($service->price || $service->url)
                                        <div class="flex items-center gap-4 font-sans-alt text-xs uppercase tracking-wider font-semibold">
                                            @if($service->price)
                                                <span class="text-gray-900">{{ config('app.currency_symbol', '$') }}{{ number_format($service->price, 2) }}</span>
                                            @endif
                                            @if($service->price && $service->url)
                                                <span class="text-gray-300">|</span>
                                            @endif
                                            @if($service->url)
                                                <a href="{{ $service->url }}" target="_blank" rel="noopener noreferrer" class="text-red-700 hover:text-gray-900 transition-colors flex items-center">
                                                    Read More <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                                                </a>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

        </div>

        <div class="mt-8 text-center text-sm">
                            <div class="py-6 text-center text-gray-500">
                    <p class="text-xs font-medium tracking-wide">Powered by <span class="font-bold text-gray-700">{{ app_identity() }}</span></p>
                </div>
        </div>
    </div>

    @include('vcardnfc::public.components.qr-dialog', ['vcard' => $vcard])
</div>
@endsection
