<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign In — Naati Basket</title>
    <meta name="description" content="Sign in to your Naati Basket account and continue shopping fresh.">
    <meta name="robots" content="noindex">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&family=Inter:wght@400;600&display=swap">
    <link rel="icon" href="{{ asset('assets/logo-wbg.png') }}" type="image/png">
    @foreach (['tokens', 'base', 'layout', 'components', 'pages', 'auth-pages'] as $sheet)
        <link rel="stylesheet" href="{{ asset('storefront/css/'.$sheet.'.css') }}">
    @endforeach
    @livewireStyles
</head>
<body class="page-body page-body--auth page-login">
    <livewire:storefront.login />
    <script type="module" src="{{ asset('storefront/js/pages/auth-chrome.js') }}"></script>
    @livewireScripts
</body>
</html>
