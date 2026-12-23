@props([
    'name' => 'modal',
    'title' => null,
    'maxWidth' => null,
    'size' => null,
    'confirmClose' => false,
])

@php
    // `size` is an alias for `maxWidth`. Default remains `lg` so existing modals are unchanged.
    $resolvedWidth = $size ?? $maxWidth ?? 'lg';
    $widths = [
        'sm' => 'max-w-sm',
        'md' => 'max-w-md',
        'lg' => 'max-w-lg',
        'xl' => 'max-w-xl',
        '2xl' => 'max-w-2xl',
        '3xl' => 'max-w-3xl',
        '4xl' => 'max-w-4xl',
        '5xl' => 'max-w-5xl',
        '6xl' => 'max-w-6xl',
        '7xl' => 'max-w-7xl',
    ];
    $maxWidthClass = $widths[$resolvedWidth] ?? $widths['lg'];
@endphp

<div
    x-data="{
        show: false,
        dirty: false,
        confirmClose: @js((bool) $confirmClose),
        requestClose() {
            if (this.confirmClose && this.dirty && ! window.confirm('Discard your unsaved changes?')) {
                return;
            }
            this.show = false;
        },
        focusables() {
            return [...this.$refs.panel.querySelectorAll('a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex=\'-1\'])')]
                .filter((el) => ! el.hasAttribute('disabled') && el.offsetParent !== null);
        },
        trapFocus(event) {
            const items = this.focusables();
            if (items.length === 0) {
                return;
            }
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (! event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        },
    }"
    x-on:open-modal.window="if ($event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}' || (Array.isArray($event.detail) && $event.detail[0] === '{{ $name }}')) { show = true; $nextTick(() => focusables()[0]?.focus()) }"
    x-on:close-modal.window="if (! $event.detail || $event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}' || (Array.isArray($event.detail) && ($event.detail.length === 0 || $event.detail[0] === '{{ $name }}'))) show = false"
    x-on:keydown.escape.window="if (show) requestClose()"
    x-init="$watch('show', (value) => { document.body.style.overflow = value ? 'hidden' : ''; if (value) { dirty = false; } })"
    x-show="show"
    x-cloak
    @click.self="requestClose()"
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
        class="fixed inset-0 nb-modal-backdrop"
        @click="requestClose()"
    ></div>

    <div
        x-ref="panel"
        x-show="show"
        x-on:keydown.tab="trapFocus($event)"
        x-on:input="dirty = true"
        x-on:change="dirty = true"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 translate-y-2 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-2 scale-95"
        class="relative flex max-h-[90vh] w-full {{ $maxWidthClass }} flex-col overflow-hidden rounded-modal border border-card-border bg-card shadow-modal"
    >
        @if ($title || isset($header))
            <div class="flex items-center justify-between gap-4 px-6 py-4 border-b border-card-border shrink-0">
                @isset($header)
                    {{ $header }}
                @else
                    <h3 class="font-headline-md text-primary">{{ $title }}</h3>
                @endisset

                <button
                    type="button"
                    @click="requestClose()"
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
            <div class="px-6 py-3.5 bg-surface-subtle border-t border-card-border flex items-center justify-end gap-2.5 shrink-0">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
