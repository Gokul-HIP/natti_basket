@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'icon' => null,
])

@php
    $variants = [
        'primary' => 'bg-btn-primary text-btn-primary-text hover:bg-btn-primary-hover border border-transparent shadow-card',
        'secondary' => 'bg-btn-secondary text-btn-secondary-text hover:bg-btn-secondary-hover border border-transparent',
        'outline' => 'bg-btn-outline text-btn-outline-text border border-btn-outline-border hover:bg-btn-outline-hover',
        'accent' => 'bg-brand-accent text-brand-primary hover:bg-accent-hover border border-transparent shadow-card',
        'danger' => 'bg-danger text-on-error hover:bg-danger-hover border border-transparent shadow-card',
        'ghost' => 'bg-transparent text-text-secondary hover:bg-surface-subtle hover:text-text-primary border border-transparent',
    ];

    $isIconOnly = $icon && $slot->isEmpty();

    $sizes = [
        'xs' => ($isIconOnly ? 'p-1.5' : 'px-2.5 py-1').' text-body-sm gap-1 rounded-md',
        'sm' => ($isIconOnly ? 'p-2' : 'px-3 py-1.5').' text-label-md gap-1.5 rounded-control',
        'md' => 'px-4 py-2 text-body-md gap-1.5 rounded-control',
        'lg' => 'px-5 py-2.5 text-title-sm gap-2 rounded-control',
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
