{{-- Header chrome is injected by storefront js/layout.js (mountChrome). Auth account action comes from this Blade template. --}}
{{-- wire:ignore: JS owns innerHTML and hosts the Livewire wishlist badge; page morphs must not wipe it. --}}
<header
    id="site-header"
    wire:ignore
    data-authenticated="{{ auth()->check() ? '1' : '0' }}"
    data-cart-count="{{ auth()->check() ? app(\App\Services\CartService::class)->totalQuantityForUser(auth()->user()) : 0 }}"
></header>
<template id="site-header-account-action">
    @auth
        <a
            class="avatar-link"
            href="{{ route('storefront.profile') }}"
            aria-label="My profile"
            data-testid="header-profile"
        >{{ mb_strtoupper(mb_substr((string) auth()->user()->name, 0, 1)) }}</a>
    @else
        <a
            class="btn btn-primary btn-sm header-signin"
            href="{{ route('login') }}"
            data-testid="header-signin"
        >Sign In</a>
    @endauth
</template>
