@props([
    'size' => 'md',
])

@php
    $sizes = [
        'sm' => 'h-8',
        'md' => 'h-10',
        'lg' => 'h-14',
    ];
    $heightClass = $sizes[$size] ?? $sizes['md'];
@endphp

<img
    src="{{ asset('assets/logo-wbg.png') }}"
    alt="NaatiBasket"
    {{ $attributes->merge(['class' => "{$heightClass} w-auto object-contain shrink-0 select-none"]) }}
/>
