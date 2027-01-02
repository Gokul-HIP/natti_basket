@props([
    'latitude' => null,
    'longitude' => null,
    'locationSource' => null,
    'livewire' => false,
    'idPrefix' => 'pin',
])
@php
    $hasPin = $latitude !== null && $latitude !== '' && $longitude !== null && $longitude !== '';
    $tileUrl = (string) config('services.map.tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png');
    $attribution = (string) config('services.map.attribution', '© OpenStreetMap contributors');
@endphp
<div
    class="addr-pin"
    data-address-pin
    data-tile-url="{{ $tileUrl }}"
    data-attribution="{{ $attribution }}"
>
    <div class="addr-pin__head">
        <p class="addr-pin__title">Pin your exact door (optional)</p>
        <span
            class="addr-pin__chip{{ $hasPin ? ' is-saved' : '' }}"
            data-pin-chip
            role="status"
            aria-live="polite"
        >{{ $hasPin ? 'Pin saved ✓' : 'Pin not set' }}</span>
    </div>

    <p class="addr-pin__lead">Add a pin so our delivery partner finds you faster.</p>

    <div class="addr-pin__actions">
        <button
            type="button"
            class="addr-pin__gps-btn"
            data-pin-gps
            aria-label="Use my current location"
        >
            Use my current location
        </button>
        <button
            type="button"
            class="addr-pin__clear"
            data-pin-clear
            aria-label="Clear pin"
            @if (! $hasPin) hidden @endif
        >
            Clear pin
        </button>
    </div>

    <p class="addr-pin__msg" data-pin-msg role="alert" hidden></p>

    <div wire:ignore>
        <div
            id="{{ $idPrefix }}-map"
            class="addr-pin__map"
            data-pin-map
            role="application"
            aria-label="Delivery location map"
        ></div>
    </div>

    <p class="addr-pin__msg" data-pin-tile-error role="status" aria-live="polite" hidden></p>
    <p class="addr-pin__helper">Drag the pin to your exact door or tap on the map.</p>
    <p class="addr-pin__changed-note" data-pin-changed-note hidden>Check that the pin still matches your address.</p>

    <input
        type="hidden"
        name="latitude"
        value="{{ $hasPin ? $latitude : '' }}"
        data-pin-lat
        @if ($livewire) wire:model="latitude" @endif
    >
    <input
        type="hidden"
        name="longitude"
        value="{{ $hasPin ? $longitude : '' }}"
        data-pin-lng
        @if ($livewire) wire:model="longitude" @endif
    >
    <input
        type="hidden"
        name="location_source"
        value="{{ $hasPin ? ($locationSource ?? '') : '' }}"
        data-pin-source
        @if ($livewire) wire:model="location_source" @endif
    >

    @if (isset($errors) && $errors->has('latitude'))
        <p class="field-error" role="alert">{{ $errors->first('latitude') }}</p>
    @endif
</div>
