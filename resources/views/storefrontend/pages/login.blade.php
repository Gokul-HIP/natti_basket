{{-- Single root required by Livewire. wire:ignore: demo auth JS mounts into #main and footer. --}}
<div wire:ignore>
    <main id="main"></main>
    @include('storefrontend.partials.footer')
</div>
