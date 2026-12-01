@props([
    'type' => 'info',
    'title' => null,
])

@php
    $styles = [
        'info' => [
            'wrap' => 'border-[#c6dfd4] bg-[#eaf4ef] text-[#173b2d]',
            'icon' => 'info',
        ],
        'success' => [
            'wrap' => 'border-[#b5e3c7] bg-[#e6f7ec] text-[#0f6b38]',
            'icon' => 'check_circle',
        ],
        'warning' => [
            'wrap' => 'border-[#ffe6b0] bg-[#fff7e6] text-[#946300]',
            'icon' => 'warning',
        ],
        'error' => [
            'wrap' => 'border-[#f6c5bf] bg-[#fdf0ed] text-[#99281c]',
            'icon' => 'error',
        ],
    ];
    $config = $styles[$type] ?? $styles['info'];
@endphp

<div {{ $attributes->merge(['class' => "rounded-xl border px-4 py-3 text-body-sm flex items-start gap-2.5 {$config['wrap']}"]) }} role="alert">
    <span class="material-symbols-outlined text-[18px] shrink-0 mt-0.5">{{ $config['icon'] }}</span>
    <div class="space-y-0.5 flex-1">
        @if ($title)
            <p class="font-semibold text-body-md leading-snug">{{ $title }}</p>
        @endif
        <div>{{ $slot }}</div>
    </div>
</div>
