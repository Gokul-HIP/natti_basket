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
        :aria-label="sidebarCollapsed ? '{{ $label }}' : null"
        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'justify-between px-2.5'"
        class="group flex items-center gap-2.5 py-2 rounded-control text-body-md transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary {{ $active ? 'bg-sidebar-active-bg text-sidebar-active-text font-semibold shadow-card' : 'text-sidebar-text hover:bg-surface-subtle hover:text-text-primary' }}"
    >
        <span class="flex items-center gap-2.5 min-w-0" :class="sidebarCollapsed ? 'lg:justify-center' : ''">
            <span class="material-symbols-outlined text-[20px] shrink-0" aria-hidden="true">{{ $icon }}</span>
            <span class="truncate" x-show="!sidebarCollapsed" x-transition.opacity.duration.150ms>{{ $label }}</span>
        </span>

        @if ($badge)
            <span
                x-show="!sidebarCollapsed"
                class="rounded-full px-2 py-0.5 text-[10px] font-label-sm uppercase tracking-wider {{ $active ? 'bg-sidebar-active-text/20 text-sidebar-active-text' : 'bg-surface-container text-brand-secondary' }}"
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
        :aria-label="sidebarCollapsed ? '{{ $label }} (Coming soon)' : null"
        :class="sidebarCollapsed ? 'lg:w-10 lg:h-10 lg:mx-auto lg:px-0 lg:justify-center' : 'justify-between px-2.5'"
        aria-disabled="true"
        class="w-full group flex items-center gap-2.5 py-2 rounded-lg text-body-md text-on-surface-variant/75 hover:bg-surface-container-low/70 hover:text-on-surface transition-colors cursor-pointer text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary"
    >
        <span class="flex items-center gap-2.5 min-w-0" :class="sidebarCollapsed ? 'lg:justify-center' : ''">
            <span class="material-symbols-outlined text-[20px] shrink-0 text-outline" aria-hidden="true">{{ $icon }}</span>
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
