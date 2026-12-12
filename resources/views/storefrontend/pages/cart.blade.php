{{-- Cart lines resolve against the catalogue bootstrap payload; page JS owns the basket UI. --}}
<div>
    @include('storefrontend.partials.header')
    @include('storefrontend.partials.catalogue-bootstrap')
    <main id="main" wire:ignore data-testid="cart-main"></main>
    @include('storefrontend.partials.footer')
</div>
