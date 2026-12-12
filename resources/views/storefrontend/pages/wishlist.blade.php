{{-- Single root required by Livewire. wire:ignore: demo ES modules own header/main/footer. --}}
<div wire:ignore>
    @include('storefrontend.partials.header')
    <main id="main"></main>
    @include('storefrontend.partials.footer')
</div>
