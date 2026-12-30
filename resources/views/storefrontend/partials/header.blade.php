@php
    $headerUser = auth()->user();
    $headerAuth = $headerUser !== null;
    $headerCartCount = $headerAuth ? (int) app(\App\Services\CartService::class)->totalQuantityForUser($headerUser) : 0;
    $headerWishCount = $headerAuth ? (int) \App\Models\Wishlist::query()->where('user_id', $headerUser->id)->count() : 0;
    $headerBrand = function_exists('brand') ? brand() : null;
    $headerBrandName = $headerBrand ? (string) $headerBrand->name() : 'Naati Fresh';
    $headerLogoUrl = $headerBrand ? $headerBrand->logoUrl() : null;
    $headerAddress = null;
    if ($headerAuth) {
        $profileId = $headerUser->customerProfile?->id;
        if ($profileId !== null) {
            $defaultAddr = \App\Models\CustomerAddress::query()
                ->where('customer_profile_id', $profileId)
                ->where('is_default', true)
                ->with('areaRecord:id,name')
                ->first();
            if ($defaultAddr !== null) {
                $areaName = (string) ($defaultAddr->areaRecord?->name ?? $defaultAddr->area ?? '');
                $pin = (string) ($defaultAddr->pincode ?? '');
                $headerAddress = trim($areaName.($areaName !== '' && $pin !== '' ? ', ' : '').$pin);
            }
        }
    }
    $headerQuery = (string) request()->query('q', '');
    $headerIsHome = request()->routeIs('storefront.home');
    $headerIsBlog = request()->routeIs('storefront.blog.*');
    $headerFilter = (string) request()->query('filter', '');
    $headerNavItems = array_values(array_filter([
        ['name' => 'Home', 'href' => '/', 'sectionId' => 'home', 'hash' => ''],
        \App\Models\Blog::featureEnabled() ? ['name' => 'Latest Blog', 'href' => '/blog', 'sectionId' => '', 'hash' => ''] : null,
        \App\Services\SubscriptionSettings::isAvailableForCustomers() ? ['name' => 'Subscription', 'href' => route('storefront.subscribe'), 'sectionId' => '', 'hash' => ''] : null,
        ['name' => 'Vegetables', 'href' => '/#products', 'sectionId' => 'products', 'hash' => 'products'],
        ['name' => 'Leafy Greens', 'href' => '/?filter=leafy#products', 'sectionId' => '', 'hash' => '', 'navFilter' => 'leafy'],
        ['name' => 'Seasonal', 'href' => '/?filter=naati#products', 'sectionId' => '', 'hash' => '', 'navFilter' => 'naati'],
        ['name' => 'Offers', 'href' => '/?filter=offers#products', 'sectionId' => '', 'hash' => '', 'navFilter' => 'offers'],
    ]));
    $headerActiveNav = match (true) {
        $headerIsBlog => 'Latest Blog',
        $headerFilter === 'leafy' => 'Leafy Greens',
        $headerFilter === 'naati' => 'Seasonal',
        $headerFilter === 'offers' => 'Offers',
        $headerIsHome => 'Home',
        default => null,
    };
    $headerShowNav = $headerIsHome || $headerIsBlog;
@endphp
<header
    id="site-header"
    class="site-header{{ $headerIsHome ? ' site-header--home' : '' }}"
    wire:ignore
    data-authenticated="{{ $headerAuth ? '1' : '0' }}"
    data-cart-count="{{ $headerCartCount }}"
    data-wishlist-count="{{ $headerWishCount }}"
    data-ssr-header="1"
    data-ssr="1"
>
    <div class="site-header__inner site-header__bar">
        <a class="logo" href="/" data-brand-logo-target>
            @if ($headerLogoUrl)
                <img
                    src="{{ $headerLogoUrl }}"
                    alt="{{ $headerBrandName }}"
                    class="logo__img"
                    width="92"
                    height="46"
                    fetchpriority="high"
                    decoding="sync"
                >
            @else
                <x-storefront.icon name="leaf" class="icon-5" /> {{ mb_strtoupper($headerBrandName) }}
            @endif
        </a>
        <a
            class="deliver-to deliver-to--desktop"
            href="/address"
            data-deliver-link
            aria-label="{{ $headerAddress ? 'Deliver to '.$headerAddress.'. Manage addresses' : 'Add delivery address' }}"
        >
            <x-storefront.icon name="map-pin" class="icon-3" />
            <span data-deliver-label>
                @if ($headerAddress)
                    <span class="truncate">Deliver to: <b>{{ $headerAddress }}</b></span>
                @else
                    <b class="truncate">Add delivery address</b>
                @endif
            </span>
        </a>
        <div class="header-search" data-header-search>
            <div class="search header-search__box">
                <x-storefront.icon name="search" class="icon-4" />
                <input
                    type="text"
                    inputmode="search"
                    enterkeyhint="search"
                    autocomplete="off"
                    id="header-search-input"
                    data-header-search-input
                    placeholder="Search for fresh vegetables..."
                    aria-label="Search for fresh vegetables"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="header-search-listbox"
                    value="{{ $headerQuery }}"
                >
                <button type="button" class="header-search__clear" data-header-search-clear aria-label="Clear search" @if ($headerQuery === '') hidden @endif>×</button>
                <button type="button" class="header-search__close" data-header-search-close aria-label="Close search">Close</button>
            </div>
            <div
                id="header-search-listbox"
                class="header-search__dropdown"
                role="listbox"
                aria-label="Search suggestions"
                data-header-search-dropdown
                hidden
            ></div>
        </div>
        <div class="header-actions">
            <button type="button" class="icon-link header-search__mobile-btn" data-header-search-open aria-label="Search products">
                <x-storefront.icon name="search" class="icon-5" />
            </button>
            <span data-wishlist-indicator-host hidden></span>
            <a
                class="icon-link"
                href="/wishlist"
                aria-label="My wishlist"
                data-testid="wishlist-count"
                data-count-link="wishlist"
                data-wishlist-fallback="1"
            >
                <x-storefront.icon name="heart" class="icon-5" />
                <span class="icon-count" @if ($headerWishCount < 1) hidden @endif>{{ $headerWishCount }}</span>
            </a>
            <a
                class="icon-link"
                href="/cart"
                aria-label="Open basket"
                data-testid="cart-count"
                data-count-link="cart"
            >
                <x-storefront.icon name="shopping-basket" class="icon-5" />
                <span class="icon-count" @if ($headerCartCount < 1) hidden @endif>{{ $headerCartCount }}</span>
            </a>
            @auth
                <a
                    class="avatar-link"
                    href="{{ route('storefront.profile') }}"
                    aria-label="My profile"
                    data-testid="header-profile"
                >{{ mb_strtoupper(mb_substr((string) $headerUser->name, 0, 1)) }}</a>
            @else
                <a
                    class="btn btn-primary btn-sm header-signin"
                    href="{{ route('login') }}"
                    data-testid="header-signin"
                >Sign In</a>
            @endauth
        </div>
    </div>
    <div class="site-header__inner site-header__mobile-deliver">
        <a
            class="deliver-to"
            href="/address"
            data-deliver-link
            aria-label="{{ $headerAddress ? 'Deliver to '.$headerAddress.'. Manage addresses' : 'Add delivery address' }}"
        >
            <x-storefront.icon name="map-pin" class="icon-3" />
            <span data-deliver-label>
                @if ($headerAddress)
                    <span class="truncate">Deliver to: <b>{{ $headerAddress }}</b></span>
                @else
                    <b class="truncate">Add delivery address</b>
                @endif
            </span>
        </a>
    </div>
    @if ($headerShowNav)
        <nav class="site-header__inner category-nav" aria-label="Product categories" data-testid="header-category-nav">
            @foreach ($headerNavItems as $item)
                <a
                    href="{{ $item['href'] }}"
                    data-nav="{{ $item['name'] }}"
                    @if ($item['sectionId'] !== '') data-section="{{ $item['sectionId'] }}" @endif
                    @if ($item['hash'] !== '') data-hash="{{ $item['hash'] }}" @endif
                    @if ($headerActiveNav === $item['name']) aria-current="page" @endif
                    data-testid="nav-category-{{ $item['name'] }}"
                >{{ $item['name'] }}</a>
            @endforeach
        </nav>
    @endif
</header>
<template id="site-header-account-action">
    @auth
        <a
            class="avatar-link"
            href="{{ route('storefront.profile') }}"
            aria-label="My profile"
            data-testid="header-profile"
        >{{ mb_strtoupper(mb_substr((string) $headerUser->name, 0, 1)) }}</a>
    @else
        <a
            class="btn btn-primary btn-sm header-signin"
            href="{{ route('login') }}"
            data-testid="header-signin"
        >Sign In</a>
    @endauth
</template>
