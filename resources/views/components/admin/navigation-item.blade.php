@props([
    'label',
    'icon',
    'route' => null,
    'active' => false,
    'badge' => null,
])

@php
    $isImplemented = is_string($route) && Route::has($route);
@endphp

@if ($isImplemented)
    <a
        href="{{ route($route) }}"
        wire:navigate
        @if ($active) aria-current="page" @endif
        :title="sidebarCollapsed ? '{{ $label }}' : ''"
        class="group flex items-center justify-between gap-2.5 px-2.5 py-2 rounded-lg text-body-md transition-colors {{ $active ? 'bg-secondary text-on-secondary font-semibold shadow-botanical' : 'text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface' }}"
    >
        <span class="flex items-center gap-2.5 min-w-0">
            <span class="material-symbols-outlined text-[20px] shrink-0">{{ $icon }}</span>
            <span class="truncate" x-show="!sidebarCollapsed" x-transition.opacity.duration.150ms>{{ $label }}</span>
        </span>

        @if ($badge)
            <span
                x-show="!sidebarCollapsed"
                class="rounded-full px-2 py-0.5 text-[10px] font-label-sm uppercase tracking-wider {{ $active ? 'bg-white/20 text-white' : 'bg-surface-container text-secondary' }}"
            >
                {{ $badge }}
            </span>
        @endif
    </a>
@else
    <button
        type="button"
        @click="$dispatch('naati-toast', { type: 'info', title: '{{ $label }}', message: 'This module is scheduled for an upcoming phase. Phase 1 foundation is active.' })"
        :title="sidebarCollapsed ? '{{ $label }} (Coming soon)' : ''"
        aria-disabled="true"
        class="w-full group flex items-center justify-between gap-2.5 px-2.5 py-2 rounded-lg text-body-md text-on-surface-variant/75 hover:bg-surface-container-low/70 hover:text-on-surface transition-colors cursor-pointer text-left"
    >
        <span class="flex items-center gap-2.5 min-w-0">
            <span class="material-symbols-outlined text-[20px] shrink-0 text-outline">{{ $icon }}</span>
            <span class="truncate" x-show="!sidebarCollapsed" x-transition.opacity.duration.150ms>{{ $label }}</span>
        </span>

        @if ($badge)
            <span
                x-show="!sidebarCollapsed"
                class="rounded-full bg-surface-container px-2 py-0.5 text-[10px] font-label-sm uppercase tracking-wider text-outline shrink-0"
            >
                {{ $badge }}
            </span>
        @endif
    </button>
@endif
