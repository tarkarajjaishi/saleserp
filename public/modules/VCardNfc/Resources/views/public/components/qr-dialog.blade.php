@props(['vcard'])

<div id="vcard-qr-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="qr-modal-title">
    <div id="vcard-qr-backdrop" class="fixed inset-0 bg-gray-900/70 backdrop-blur-sm transition-opacity" aria-hidden="true"></div>

    <div id="vcard-qr-content" class="relative w-full max-w-sm rounded-2xl bg-white shadow-2xl transition-all scale-95 opacity-0 transform">
        <!-- Close button -->
        <div class="absolute right-4 top-4">
            <button type="button" class="vcard-qr-close rounded-full p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-[var(--vcard-accent)]">
                <span class="sr-only">Close</span>
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="p-8 text-center flex flex-col items-center">
            <h3 id="qr-modal-title" class="text-xl font-bold text-gray-900 mb-2">Scan to connect</h3>
            <p class="text-sm text-gray-500 mb-6">Scan this QR code with your phone's camera to save this contact.</p>

            <div class="bg-white p-4 rounded-xl shadow-inner mx-auto mb-6 w-64 h-64 flex items-center justify-center border-4 border-gray-50">
                <img src="{{ route('vcardnfc.public.qr', $vcard->slug) }}" alt="QR Code" class="w-full h-full">
            </div>

            <div class="text-center w-full mb-6">
                <a href="{{ route('vcardnfc.public.qr', ['slug' => $vcard->slug, 'download' => 1]) }}" class="inline-flex justify-center items-center gap-2 rounded-xl bg-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-900 hover:bg-gray-200 transition-colors w-full sm:w-auto">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    Download QR
                </a>
            </div>

            <div class="flex items-center gap-3 w-full bg-gray-50 p-4 rounded-xl">
                @if($vcard->profile_photo)
                    <img src="{{ $vcard->profile_photo_url }}" alt="" class="h-10 w-10 rounded-full object-cover border border-gray-200">
                @else
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[var(--vcard-primary)] text-white text-sm font-bold border border-gray-200">
                        {{ mb_strtoupper(mb_substr($vcard->name, 0, 1)) }}
                    </div>
                @endif
                <div class="text-left min-w-0">
                    <p class="text-sm font-bold text-gray-900 truncate">{{ $vcard->name }}</p>
                    <p class="text-xs text-gray-500 truncate">{{ url()->current() }}</p>
                </div>
            </div>
        </div>
    </div>
</div>
