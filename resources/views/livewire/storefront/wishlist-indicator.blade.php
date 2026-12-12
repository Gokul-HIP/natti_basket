<a
    class="icon-link"
    href="{{ route('storefront.wishlist') }}"
    aria-label="My wishlist"
    data-testid="wishlist-count"
    data-count-link="wishlist"
    data-wishlist-livewire="1"
    wire:key="wishlist-indicator"
>
    <x-storefront.icon name="heart" class="icon-5" data-testid="header-wishlist-heart" />
    @if ($count > 0)
        <span class="icon-count" data-testid="header-wishlist-count">{{ $count }}</span>
    @endif
</a>
