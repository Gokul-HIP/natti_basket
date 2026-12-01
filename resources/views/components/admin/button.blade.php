@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'icon' => null,
])

@php
    $variants = [
        'primary' => 'bg-primary-container text-on-primary hover:bg-secondary border border-transparent shadow-botanical',
        'secondary' => 'bg-surface-container-low text-primary-container hover:bg-surface-container-high border border-transparent',
        'outline' => 'bg-surface-container-lowest text-inverse-surface border border-[#dde5df] hover:bg-[#f5f7f5]',
        'accent' => 'bg-accent text-primary-container hover:bg-[#e5bc50] border border-transparent shadow-botanical',
        'danger' => 'bg-error text-on-error hover:bg-[#93000a] border border-transparent shadow-botanical',
        'ghost' => 'bg-transparent text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface border border-transparent',
    ];

    $sizes = [
        'xs' => 'px-2.5 py-1 text-body-sm gap-1 rounded-md',
        'sm' => 'px-3 py-1.5 text-label-md gap-1.5 rounded-lg',
        'md' => 'px-4 py-2 text-body-md gap-1.5 rounded-lg',
        'lg' => 'px-5 py-2.5 text-title-sm gap-2 rounded-lg',
    ];

    $classes = implode(' ', [
        'inline-flex items-center justify-center font-semibold transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <span class="material-symbols-outlined text-[18px] leading-none">{{ $icon }}</span>
        @endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <span class="material-symbols-outlined text-[18px] leading-none">{{ $icon }}</span>
        @endif
        {{ $slot }}
    </button>
@endif
