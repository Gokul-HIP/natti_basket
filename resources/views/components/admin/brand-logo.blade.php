@props([
    'size' => 'md',
])

@php
    $sizes = [
        'sm' => 'h-7 w-7',
        'md' => 'h-9 w-9',
        'lg' => 'h-11 w-11',
    ];
    $dimension = $sizes[$size] ?? $sizes['md'];
@endphp

<div {{ $attributes->merge(['class' => "inline-flex items-center justify-center rounded-card bg-primary-container text-on-primary shadow-card shrink-0 {$dimension}"]) }}>
    <svg viewBox="0 0 36 36" fill="none" class="w-6 h-6" aria-hidden="true">
        <path
            d="M18 6C13.5 6 10 9.2 10 13.5V15H26V13.5C26 9.2 22.5 6 18 6Z"
            stroke="var(--nb-brand-tertiary-fixed)"
            stroke-width="2"
            stroke-linecap="round"
        />
        <path
            d="M7 15.5C7 14.6716 7.67157 14 8.5 14H27.5C28.3284 14 29 14.6716 29 15.5L26.9 26.8C26.64 28.18 25.43 29.2 24.02 29.2H11.98C10.57 29.2 9.36 28.18 9.1 26.8L7 15.5Z"
            fill="var(--nb-brand-secondary)"
            stroke="var(--nb-brand-secondary-container)"
            stroke-width="1.5"
        />
        <path
            d="M18 17.5C15.5 17.5 13.8 19.3 13.8 21.5C13.8 23.7 15.6 25.2 18 25.2C20.4 25.2 22.2 23.7 22.2 21.5C22.2 19.3 20.5 17.5 18 17.5Z"
            fill="var(--nb-brand-tertiary-fixed)"
        />
        <path
            d="M18 17.5C18.5 19.6 19.7 20.8 21.8 21.4"
            stroke="var(--nb-brand-primary)"
            stroke-width="1.4"
            stroke-linecap="round"
        />
    </svg>
</div>
