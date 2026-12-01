@props([
    'label',
    'value',
    'caption' => null,
    'badge' => null,
    'badgeVariant' => 'neutral',
    'icon' => null,
    'unit' => null,
])

<div {{ $attributes->merge(['class' => 'bg-surface-container-lowest rounded-xl border border-[#dde5df] p-5 shadow-botanical hover:shadow-botanical-md transition-shadow flex flex-col justify-between overflow-hidden']) }}>
    <div>
        <div class="flex items-center justify-between gap-2">
            <span class="font-label-sm uppercase text-outline tracking-wider">{{ $label }}</span>

            @if ($badge)
                <x-admin.badge :variant="$badgeVariant" class="font-data-mono text-[11px]">
                    {{ $badge }}
                </x-admin.badge>
            @elseif ($icon)
                <span class="material-symbols-outlined text-[18px] text-secondary">{{ $icon }}</span>
            @endif
        </div>

        <div class="mt-3 flex items-baseline gap-1.5 flex-wrap">
            <span class="font-display-lg text-primary font-data-mono tracking-tight">{{ $value }}</span>
            @if ($unit)
                <span class="font-title-sm text-outline font-medium">{{ $unit }}</span>
            @endif
        </div>

        @if ($caption)
            <p class="font-body-sm text-on-surface-variant mt-1">{{ $caption }}</p>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        <div class="mt-4 pt-3 bg-surface-container-low/60 -mx-5 -mb-5 px-5 py-3 border-t border-[#dde5df]/70 space-y-1.5">
            {{ $slot }}
        </div>
    @endif
</div>
