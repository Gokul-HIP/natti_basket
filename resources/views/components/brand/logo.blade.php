@props([
    'variant' => 'header',
])

@php
    $brandName = brand()->name();
    $logoUrl = brand()->logoUrl();

    $sizeClasses = match ($variant) {
        'admin' => 'h-11 w-auto object-contain shrink-0',
        'auth' => 'h-[68px] sm:h-20 w-auto object-contain mx-auto shrink-0',
        'footer' => 'h-14 w-auto object-contain shrink-0',
        'email' => 'h-14 w-auto object-contain shrink-0',
        default => 'h-[46px] sm:h-[54px] lg:h-[60px] w-auto object-contain shrink-0',
    };
@endphp

@if ($logoUrl)
    <img
        src="{{ $logoUrl }}"
        alt="{{ $brandName }}"
        {{ $attributes->merge(['class' => $sizeClasses]) }}
    />
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 font-semibold text-primary']) }}>
        <svg class="h-5 w-5 text-secondary shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z" />
            <path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12" />
        </svg>
        <span>{{ $brandName }}</span>
    </span>
@endif
