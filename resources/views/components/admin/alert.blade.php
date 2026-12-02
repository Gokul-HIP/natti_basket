@props([
    'type' => 'info',
    'title' => null,
])

@php
    $styles = [
        'info' => [
            'wrap' => 'border-info-border bg-info-bg text-info-text',
            'icon' => 'info',
        ],
        'success' => [
            'wrap' => 'border-success-border bg-success-bg text-success-text',
            'icon' => 'check_circle',
        ],
        'warning' => [
            'wrap' => 'border-warning-border bg-warning-bg text-warning-text',
            'icon' => 'warning',
        ],
        'error' => [
            'wrap' => 'border-danger-border bg-danger-bg text-danger-text',
            'icon' => 'error',
        ],
    ];
    $config = $styles[$type] ?? $styles['info'];
@endphp

<div {{ $attributes->merge(['class' => "rounded-card border px-4 py-3 text-body-sm flex items-start gap-2.5 {$config['wrap']}"]) }} role="alert">
    <span class="material-symbols-outlined text-[18px] shrink-0 mt-0.5">{{ $config['icon'] }}</span>
    <div class="space-y-0.5 flex-1">
        @if ($title)
            <p class="font-semibold text-body-md leading-snug">{{ $title }}</p>
        @endif
        <div>{{ $slot }}</div>
    </div>
</div>
