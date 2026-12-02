@props([
    'name' => 'modal',
    'title' => null,
    'maxWidth' => 'lg',
])

@php
    $widths = [
        'sm' => 'max-w-sm',
        'md' => 'max-w-md',
        'lg' => 'max-w-lg',
        'xl' => 'max-w-xl',
        '2xl' => 'max-w-2xl',
    ];
    $maxWidthClass = $widths[$maxWidth] ?? $widths['lg'];
@endphp

<div
    x-data="{ show: false }"
    x-on:open-modal.window="if ($event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}' || (Array.isArray($event.detail) && $event.detail[0] === '{{ $name }}')) show = true"
    x-on:close-modal.window="if (! $event.detail || $event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}' || (Array.isArray($event.detail) && ($event.detail.length === 0 || $event.detail[0] === '{{ $name }}'))) show = false"
    x-on:keydown.escape.window="show = false"
    x-show="show"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
>
    <div
        x-show="show"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-primary-container/35 backdrop-blur-[1px]"
        @click="show = false"
    ></div>

    <div
        x-show="show"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 translate-y-2 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-2 scale-95"
        class="relative w-full {{ $maxWidthClass }} max-h-[90vh] flex flex-col rounded-2xl bg-surface-container-lowest border border-[#dde5df] shadow-botanical-lg overflow-hidden"
    >
        @if ($title || isset($header))
            <div class="flex items-center justify-between gap-4 px-6 py-4 border-b border-[#dde5df] shrink-0">
                @isset($header)
                    {{ $header }}
                @else
                    <h3 class="font-headline-md text-primary">{{ $title }}</h3>
                @endisset

                <button
                    type="button"
                    @click="show = false"
                    class="rounded-lg p-1 text-outline hover:text-on-surface hover:bg-surface-container-low transition-colors cursor-pointer"
                    aria-label="Close modal"
                >
                    <span class="material-symbols-outlined text-[20px]">close</span>
                </button>
            </div>
        @endif

        <div class="px-6 py-5 overflow-y-auto">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="px-6 py-3.5 bg-[#f5f7f5] border-t border-[#dde5df] flex items-center justify-end gap-2.5 shrink-0">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
