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
    <meta name="referrer" content="{{ ! empty($mapPicker) ? 'strict-origin-when-cross-origin' : 'no-referrer' }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? brand()->name() }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&amp;family=Inter:wght@400;600&amp;display=swap">
    <link rel="icon" href="{{ storefront_asset('webview/favicon.ico') }}" type="image/x-icon">
    @foreach ($allStyles as $sheet)
        <link rel="stylesheet" href="{{ storefront_asset('webview/css/'.$sheet.'.css') }}">
    @endforeach
    @if (! empty($mapPicker))
        <link rel="stylesheet" href="{{ storefront_asset('storefront/vendor/leaflet/leaflet.css') }}">
        <link rel="stylesheet" href="{{ storefront_asset('storefront/css/address-pin.css') }}">
    @endif
</head>
<body class="page-body {{ $bodyClass ?? '' }}" data-m-base="{{ $baseUrl }}">
    <header id="site-header" class="site-header{{ $showSearch ? ' site-header--home' : '' }}">
        <div class="wrap site-header__bar">
            <div class="site-header__top">
                <a class="logo" href="{{ mUrl('', $mToken) }}">
                    <img
                        src="{{ $logoUrl }}"
                        alt="{{ brand()->name() }}"
                        class="logo__img"
                        width="63"
                        height="40"
                        decoding="async"
                    >
                </a>

                <div class="header-address">
                    <a class="address-pill{{ empty($mAddressLabel) ? ' address-pill--empty' : '' }}" href="{{ mUrl('address', $mToken) }}" data-testid="header-address-pill">
                        @include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-3'])
                        @if (! empty($mAddressLabel))
                            <span class="address-pill__prefix">Deliver to:</span>
                        @endif
                        <span class="address-pill__text">{{ $mAddressLabel ?? 'Add address' }}</span>
                    </a>
                </div>

                <div class="header-actions">
                    <a class="icon-link" href="{{ mUrl('wallet', $mToken) }}" aria-label="My wallet" data-testid="wallet-link">
                        @include('webview.partials.icon', ['name' => 'wallet', 'class' => 'icon-5'])
                    </a>
                    <a class="icon-link" href="{{ mUrl('cart', $mToken) }}" aria-label="Open basket" data-testid="cart-count" data-count-link="cart">
                        @include('webview.partials.icon', ['name' => 'shopping-basket', 'class' => 'icon-5'])
                        <span class="icon-count" data-m-cart-badge @if ($cartCount < 1) hidden @endif>{{ $cartCount }}</span>
                    </a>
                </div>
            </div>

            @if ($showSearch)
                <div class="m-search-wrap" data-m-search-wrap>
                    <label class="search" role="search">
                        @include('webview.partials.icon', ['name' => 'search', 'class' => 'icon-4'])
                        <input
                            type="text"
                            inputmode="search"
                            id="product-search"
                            value="{{ $searchQuery ?? '' }}"
                            placeholder="Search vegetables..."
                            aria-label="Search products"
                            autocomplete="off"
                            enterkeyhint="search"
                            role="combobox"
                            aria-autocomplete="list"
                            aria-expanded="false"
                            aria-controls="m-search-listbox"
                            data-m-search-input
                        >
                        <button type="button" class="search__clear" data-m-search-clear aria-label="Clear search" @if (empty($searchQuery)) hidden @endif>×</button>
                    </label>
                    <div
                        id="m-search-listbox"
                        class="m-search-dropdown"
                        role="listbox"
                        aria-label="Search suggestions"
                        data-m-search-dropdown
                        hidden
                    ></div>
                </div>
            @endif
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
    <script src="{{ storefront_asset('webview/js/m-search.js') }}" defer></script>
    @foreach (is_array($scripts ?? null) ? $scripts : [] as $script)
        <script src="{{ storefront_asset('webview/js/'.$script.'.js') }}" defer></script>
    @endforeach
    @if (! empty($mapPicker))
        <script src="{{ storefront_asset('storefront/vendor/leaflet/leaflet.js') }}" defer></script>
        <script src="{{ storefront_asset('storefront/js/address-pin.js') }}" defer></script>
    @endif
</body>
</html>
