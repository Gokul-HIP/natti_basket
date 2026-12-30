@php
    $extraStyles = is_array($styles ?? null) ? $styles : [];
    $allStyles = array_values(array_unique(array_merge(
        ['tokens', 'base', 'layout', 'components'],
        $extraStyles,
        ['webview'],
    )));
    $showSearch = $showSearch ?? false;
    $showFooter = $showFooter ?? false;
    $cartCount = (int) ($cartCount ?? 0);
    $baseUrl = $mBaseUrl ?? mUrl('', $mToken ?? null);
    $logoUrl = brand()->logoUrl() ?: storefront_asset('webview/images/naati-fresh-logo.png');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1a4a2e">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? brand()->name() }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&amp;family=Inter:wght@400;600&amp;display=swap">
    <link rel="icon" href="{{ storefront_asset('webview/favicon.ico') }}" type="image/x-icon">
    @foreach ($allStyles as $sheet)
        <link rel="stylesheet" href="{{ storefront_asset('webview/css/'.$sheet.'.css') }}">
    @endforeach
</head>
<body class="page-body {{ $bodyClass ?? '' }}" data-m-base="{{ $baseUrl }}">
    <header id="site-header" class="site-header{{ $showSearch ? ' site-header--home' : '' }}">
        <div class="wrap site-header__bar">
            <a class="logo" href="{{ mUrl('', $mToken) }}">
                <img
                    src="{{ $logoUrl }}"
                    alt="{{ brand()->name() }}"
                    class="logo__img"
                    width="47"
                    height="30"
                    decoding="async"
                >
            </a>

            @if ($showSearch)
                <label class="search" role="search">
                    @include('webview.partials.icon', ['name' => 'search', 'class' => 'icon-4'])
                    <input
                        type="text"
                        inputmode="search"
                        id="product-search"
                        value="{{ $searchQuery ?? '' }}"
                        placeholder="Search"
                        aria-label="Search products"
                        autocomplete="off"
                        enterkeyhint="search"
                        data-m-search-input
                    >
                    <button type="button" class="search__clear" data-m-search-clear aria-label="Clear search" hidden>×</button>
                </label>
            @endif

            <div class="header-actions">
                <div class="header-address">
                    <a class="address-pill" href="{{ mUrl('address', $mToken) }}" data-testid="header-address-pill">
                        @include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-3'])
                        <span>{{ $mAddressLabel ?? 'Add address' }}</span>
                    </a>
                </div>
                @if (\App\Services\SubscriptionSettings::isAvailableForCustomers() || ($hasAnySubscription ?? false))
                    <a
                        class="icon-link{{ request()->routeIs('whatsapp.m.subscription') ? ' is-active' : '' }}"
                        href="{{ mUrl('subscription', $mToken) }}"
                        aria-label="Subscription"
                        @if (request()->routeIs('whatsapp.m.subscription')) aria-current="page" @endif
                        data-testid="subscription-link"
                    >
                        @include('webview.partials.icon', ['name' => 'calendar', 'class' => 'icon-5'])
                    </a>
                @endif
                <a class="icon-link" href="{{ mUrl('wallet', $mToken) }}" aria-label="My wallet" data-testid="wallet-link">
                    @include('webview.partials.icon', ['name' => 'wallet', 'class' => 'icon-5'])
                </a>
                <a class="icon-link" href="{{ mUrl('cart', $mToken) }}" aria-label="Open basket" data-testid="cart-count" data-count-link="cart">
                    @include('webview.partials.icon', ['name' => 'shopping-basket', 'class' => 'icon-5'])
                    <span class="icon-count" data-m-cart-badge @if ($cartCount < 1) hidden @endif>{{ $cartCount }}</span>
                </a>
            </div>
        </div>
    </header>

    <main id="main">
        @yield('content')
    </main>

    @if ($showFooter)
        @include('webview.partials.footer')
    @endif

    <div class="toast-root" id="m-toast-root" aria-live="polite"></div>

    <script src="{{ storefront_asset('webview/js/m-select.js') }}" defer></script>
    <script src="{{ storefront_asset('webview/js/m-scroll-fx.js') }}" defer></script>
    <script src="{{ storefront_asset('webview/js/m-app.js') }}" defer></script>
    @foreach (is_array($scripts ?? null) ? $scripts : [] as $script)
        <script src="{{ storefront_asset('webview/js/'.$script.'.js') }}" defer></script>
    @endforeach
</body>
</html>
