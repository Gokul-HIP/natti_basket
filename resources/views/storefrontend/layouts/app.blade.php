<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? brand()->name() }}</title>
    <meta property="og:site_name" content="{{ brand()->name() }}">
    @if (! empty($description))
        <meta name="description" content="{{ $description }}">
    @endif
    @if (! empty($robots))
        <meta name="robots" content="{{ $robots }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&family=Inter:wght@400;600&display=swap">
    <link rel="icon" href="{{ brand()->logoUrl() ?? asset('assets/logo-wbg.png') }}" type="image/png">
    <script>
        window.NAATI_BRAND = @json(['name' => brand()->name(), 'logoUrl' => brand()->logoUrl()]);
        window.NAATI_FEATURES = @json(['blog' => \App\Models\Blog::featureEnabled()]);
    </script>
    @foreach (($styles ?? ['tokens', 'base', 'layout', 'components', 'pages']) as $sheet)
        {{-- Outstanding requirement: publish resources/storefront/css → public/storefront/css (or add a Vite entry) before browser load works. --}}
        <link rel="stylesheet" href="{{ asset('storefront/css/'.$sheet.'.css') }}">
    @endforeach
    @if (request()->routeIs('storefront.home') && brand()->hasLogo() && brand()->introEnabled())
        <link rel="stylesheet" href="{{ asset('storefront/css/logo-intro.css') }}">
    @endif
    @livewireStyles
</head>
<body class="{{ $bodyClass ?? '' }}">
    <x-storefront.logo-intro />
    {{-- Outside page Livewire trees so chrome wipe / page morph cannot destroy indicators. --}}
    @auth
        <div id="wishlist-indicator-source" hidden>
            <livewire:storefront.wishlist-indicator />
        </div>
        <livewire:storefront.delivery-address-indicator />
    @endauth

    {{ $slot }}

    <script type="module" src="{{ asset('storefront/js/ui-dialog.js') }}"></script>
    <script type="module" src="{{ asset('storefront/js/ui-select.js') }}?v={{ @filemtime(public_path('storefront/js/ui-select.js')) ?: 1 }}"></script>
    <script type="module" src="{{ asset('storefront/js/support-uploader.js') }}?v={{ @filemtime(public_path('storefront/js/support-uploader.js')) ?: 1 }}"></script>
    <script type="module" src="{{ asset('storefront/js/support-chat.js') }}?v={{ @filemtime(public_path('storefront/js/support-chat.js')) ?: 1 }}"></script>
    <script type="module" src="{{ asset('storefront/js/ui-lightbox.js') }}?v={{ @filemtime(public_path('storefront/js/ui-lightbox.js')) ?: 1 }}"></script>
    @if (! empty($realtime))
        <script type="module" src="{{ asset('storefront/js/support-realtime.js') }}?v={{ @filemtime(public_path('storefront/js/support-realtime.js')) ?: 1 }}"></script>
        @include('partials.echo-bootstrap')
    @endif
    @if (! empty($pageScript))
        {{-- Outstanding requirement: publish resources/storefront/js → public/storefront/js so ES modules resolve. --}}
        <script type="module" src="{{ asset('storefront/js/pages/'.$pageScript.'.js') }}"></script>
    @endif
    @if (request()->routeIs('storefront.home'))
        <script type="module" src="{{ asset('storefront/js/scroll-rise.js') }}"></script>
    @endif
    @livewireScripts
</body>
</html>