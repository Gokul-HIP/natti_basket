@props([
    'variant' => 'neutral',
    'dot' => false,
])

@php
    $variants = [
        'new' => 'bg-[#eaf4ef] text-[#173b2d] border-[#c6dfd4]',
        'preparing' => 'bg-[#fff7e6] text-[#946300] border-[#ffe6b0]',
        'ready' => 'bg-[#e6f7ec] text-[#0f6b38] border-[#b5e3c7]',
        'assigned' => 'bg-[#ebf3fc] text-[#1a5694] border-[#c4dcf6]',
        'out_for_delivery' => 'bg-[#f2edfb] text-[#592e9e] border-[#d9cbf4]',
        'delivered' => 'bg-[#eaf4ef] text-[#176b4a] border-[#a7d4c0]',
        'cancelled' => 'bg-[#fdf0ed] text-[#99281c] border-[#f6c5bf]',
        'warning' => 'bg-[#fff7e6] text-[#946300] border-[#ffe6b0]',
        'danger' => 'bg-[#fdf0ed] text-[#99281c] border-[#f6c5bf]',
        'success' => 'bg-[#e6f7ec] text-[#0f6b38] border-[#b5e3c7]',
        'neutral' => 'bg-surface-container text-on-surface-variant border-[#dde5df]',
    ];

    $dotColors = [
        'new' => 'bg-[#173b2d]',
        'preparing' => 'bg-[#946300]',
        'ready' => 'bg-[#0f6b38]',
        'assigned' => 'bg-[#1a5694]',
        'out_for_delivery' => 'bg-[#592e9e]',
        'delivered' => 'bg-[#176b4a]',
        'cancelled' => 'bg-[#99281c]',
        'warning' => 'bg-[#946300]',
        'danger' => 'bg-[#99281c]',
        'success' => 'bg-[#0f6b38]',
        'neutral' => 'bg-outline',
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
