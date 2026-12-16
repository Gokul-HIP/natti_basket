@props([
    'size' => 'md',
])

@php
    $sizes = [
        'sm' => 'h-8',
        'md' => 'h-11',
        'lg' => 'h-14',
    ];
    $heightClass = $sizes[$size] ?? $sizes['md'];
    $brandLogoUrl = brand()->logoUrl() ?? asset('assets/logo-wbg.png');
@endphp

<img
    src="{{ $brandLogoUrl }}"
    alt="{{ brand()->name() }}"
    {{ $attributes->merge(['class' => "{$heightClass} w-auto object-contain shrink-0 select-none"]) }}
/>
