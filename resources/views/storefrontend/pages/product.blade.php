{{-- Product detail: server resolves publishable product; JS paints the shop layout. --}}
<div>
    @include('storefrontend.partials.header')
    @include('storefrontend.partials.catalogue-bootstrap')
    <main id="main" wire:ignore></main>
    @include('storefrontend.partials.footer')
</div>
