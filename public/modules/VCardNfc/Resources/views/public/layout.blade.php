@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp
<!DOCTYPE html>
<html dir="{{ in_array(explode('-', str_replace('_', '-', app()->getLocale()))[0], ['ar', 'fa', 'he', 'ur']) ? 'rtl' : 'ltr' }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-[var(--vcard-background)] text-[var(--vcard-text)] antialiased selection:bg-[var(--vcard-accent)] selection:text-white">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
    <title>@yield('title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))</title>

    <!-- SEO & OpenGraph Meta Tags -->
    <meta property="og:type" content="profile">
    <meta property="og:title" content="@yield('og_title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))">
    <meta property="og:description" content="@yield('og_description', e($vcard->bio ?? 'Connect with ' . $vcard->name))">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="@yield('og_image', e($vcard->profile_photo ? url($vcard->profile_photo_url) : global_asset('vendor/vcardnfc/previews/default.png')))">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('og_title', e($vcard->name . ' - ' . ($vcard->title ?? 'Profile')))">
    <meta name="twitter:description" content="@yield('og_description', e($vcard->bio ?? 'Connect with ' . $vcard->name))">
    <meta name="twitter:image" content="@yield('og_image', e($vcard->profile_photo ? url($vcard->profile_photo_url) : global_asset('vendor/vcardnfc/previews/default.png')))">
    <meta name="theme-color" content="#1e293b">
    <link rel="canonical" href="{{ url()->current() }}">

    <link rel="stylesheet" href="{{ global_asset('vendor/vcardnfc/templates.css') }}">
    @stack('styles')
</head>
<body class="h-full">

    @yield('content')

    <!-- Shared QR Dialog Script -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('vcard-qr-modal');
            if (!modal) return;

            const content = document.getElementById('vcard-qr-content');
            const closeBtns = document.querySelectorAll('.vcard-qr-close');
            const openBtns = document.querySelectorAll('.vcard-qr-trigger');
            const backdrop = document.getElementById('vcard-qr-backdrop');
            let previouslyFocusedElement = null;

            let previousOverflow = '';

            function openModal() {
                previouslyFocusedElement = document.activeElement;
                previousOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';

                modal.classList.remove('hidden');
                modal.classList.add('flex');
                setTimeout(() => {
                    content.classList.remove('scale-95', 'opacity-0');
                    content.classList.add('scale-100', 'opacity-100');
                }, 10);
                const firstCloseBtn = modal.querySelector('.vcard-qr-close');
                if(firstCloseBtn) firstCloseBtn.focus();
            }

            function closeModal() {
                content.classList.remove('scale-100', 'opacity-100');
                content.classList.add('scale-95', 'opacity-0');
                setTimeout(() => {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    document.body.style.overflow = previousOverflow;
                    if (previouslyFocusedElement) {
                        previouslyFocusedElement.focus();
                    }
                }, 200);
            }

            openBtns.forEach(btn => btn.addEventListener('click', openModal));
            closeBtns.forEach(btn => btn.addEventListener('click', closeModal));
            if(backdrop) backdrop.addEventListener('click', closeModal);

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });

            // Focus trap
            modal.addEventListener('keydown', function(e) {
                if (e.key === 'Tab') {
                    const focusableElements = modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
                    if (focusableElements.length === 0) return;

                    const firstElement = focusableElements[0];
                    const lastElement = focusableElements[focusableElements.length - 1];

                    if (e.shiftKey) {
                        if (document.activeElement === firstElement) {
                            lastElement.focus();
                            e.preventDefault();
                        }
                    } else {
                        if (document.activeElement === lastElement) {
                            firstElement.focus();
                            e.preventDefault();
                        }
                    }
                }
            });
        });
    </script>
    @stack('scripts')
</body>
</html>
