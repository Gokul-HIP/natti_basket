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
        window.__ASSET_V = @json(['sheet-drag' => storefront_asset('storefront/js/sheet-drag.js')]);
        (function(){var r=document.documentElement;if(!r.dataset.input)r.dataset.input='pointer';var sp=function(){r.dataset.input='pointer';};['pointerdown','touchstart','mousedown'].forEach(function(t){document.addEventListener(t,sp,{capture:true,passive:true});});document.addEventListener('keydown',function(e){if(e.key==='Tab'||e.key==='Enter'||e.key===' '||e.key==='Escape'||e.key.indexOf('Arrow')===0)r.dataset.input='keyboard';},{capture:true,passive:true});})();
    </script>
    @foreach (($styles ?? ['tokens', 'base', 'layout', 'components', 'pages']) as $sheet)
        <link rel="stylesheet" href="{{ storefront_asset('storefront/css/'.$sheet.'.css') }}">
    @endforeach
    @if (! empty($mapPicker))
        <link rel="stylesheet" href="{{ storefront_asset('storefront/vendor/leaflet/leaflet.css') }}">
    @endif
    @if (request()->routeIs('storefront.home') && brand()->hasLogo() && brand()->introEnabled())
        <link rel="stylesheet" href="{{ storefront_asset('storefront/css/logo-intro.css') }}">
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

    <script type="module" src="{{ storefront_asset('storefront/js/ui-dialog.js') }}"></script>
    <script type="module" src="{{ storefront_asset('storefront/js/ui-select.js') }}"></script>
    <script type="module" src="{{ storefront_asset('storefront/js/support-uploader.js') }}"></script>
    <script type="module" src="{{ storefront_asset('storefront/js/support-chat.js') }}"></script>
    <script type="module" src="{{ storefront_asset('storefront/js/ui-lightbox.js') }}"></script>
    @if (! empty($realtime))
        <script type="module" src="{{ storefront_asset('storefront/js/support-realtime.js') }}"></script>
        @include('partials.echo-bootstrap')
    @endif
    @if (! empty($pageScript))
        <script type="module" src="{{ storefront_asset('storefront/js/pages/'.$pageScript.'.js') }}"></script>
    @endif
    @if (! empty($mapPicker))
        <script src="{{ storefront_asset('storefront/vendor/leaflet/leaflet.js') }}" defer></script>
        <script src="{{ storefront_asset('storefront/js/address-pin.js') }}" defer></script>
    @endif
    @if (request()->routeIs('storefront.home'))
        <script type="module" src="{{ storefront_asset('storefront/js/scroll-rise.js') }}"></script>
    @endif
    @livewireScripts
</body>
</html>