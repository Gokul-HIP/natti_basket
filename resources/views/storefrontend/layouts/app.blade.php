<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Naati Basket' }}</title>
    @if (! empty($description))
        <meta name="description" content="{{ $description }}">
    @endif
    @if (! empty($robots))
        <meta name="robots" content="{{ $robots }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&family=Inter:wght@400;600&display=swap">
    <link rel="icon" href="{{ asset('assets/logo-wbg.png') }}" type="image/png">
    @foreach (($styles ?? ['tokens', 'base', 'layout', 'components', 'pages']) as $sheet)
        {{-- Outstanding requirement: publish resources/storefront/css → public/storefront/css (or add a Vite entry) before browser load works. --}}
        <link rel="stylesheet" href="{{ asset('storefront/css/'.$sheet.'.css') }}">
    @endforeach
    @livewireStyles
</head>
<body class="{{ $bodyClass ?? '' }}">
    {{-- Outside page Livewire trees so chrome wipe / page morph cannot destroy indicators. --}}
    @auth
        <div id="wishlist-indicator-source" hidden>
            <livewire:storefront.wishlist-indicator />
        </div>
        <livewire:storefront.delivery-address-indicator />
    @endauth

    {{ $slot }}

    @if (! empty($pageScript))
        {{-- Outstanding requirement: publish resources/storefront/js → public/storefront/js so ES modules resolve. --}}
        <script type="module" src="{{ asset('storefront/js/pages/'.$pageScript.'.js') }}"></script>
    @endif
    @livewireScripts
</body>
</html>