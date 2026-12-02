@props([
    'variant' => 'neutral',
    'dot' => false,
])

@php
    $variants = [
        'new' => 'bg-info-bg text-info-text border-info-border',
        'preparing' => 'bg-warning-bg text-warning-text border-warning-border',
        'ready' => 'bg-success-bg text-success-text border-success-border',
        'assigned' => 'bg-assigned-bg text-assigned-text border-assigned-border',
        'out_for_delivery' => 'bg-transit-bg text-transit-text border-transit-border',
        'delivered' => 'bg-delivered-bg text-delivered-text border-delivered-border',
        'cancelled' => 'bg-danger-bg text-danger-text border-danger-border',
        'warning' => 'bg-warning-bg text-warning-text border-warning-border',
        'danger' => 'bg-danger-bg text-danger-text border-danger-border',
        'success' => 'bg-success-bg text-success-text border-success-border',
        'neutral' => 'bg-card-muted text-text-secondary border-border-subtle',
    ];

    $dotColors = [
        'new' => 'bg-info-text',
        'preparing' => 'bg-warning-text',
        'ready' => 'bg-success-text',
        'assigned' => 'bg-assigned-text',
        'out_for_delivery' => 'bg-transit-text',
        'delivered' => 'bg-delivered-text',
        'cancelled' => 'bg-danger-text',
        'warning' => 'bg-warning-text',
        'danger' => 'bg-danger-text',
        'success' => 'bg-success-text',
        'neutral' => 'bg-text-muted',
    ];

    $badgeClasses = $variants[$variant] ?? $variants['neutral'];
    $dotClasses = $dotColors[$variant] ?? $dotColors['neutral'];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 font-label-sm font-semibold {$badgeClasses}"]) }}>
    @if ($dot)
        <span class="h-1.5 w-1.5 rounded-full {{ $dotClasses }}"></span>
    @endif
    {{ $slot }}
</span>
