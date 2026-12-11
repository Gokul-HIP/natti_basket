@props([
    'label' => null,
    'searchModel',
    'selectedItems',
    'suggestions',
    'addMethod',
    'removeMethod',
    'searchPlaceholder' => 'Search…',
    'emptySelected' => 'None selected.',
    'emptySuggestions' => 'No matches.',
    'error' => null,
])

@php
    $resolvedError = $error ?? null;
@endphp

<div {{ $attributes->class(['space-y-2']) }}>
    @if ($label)
        <label class="block font-label-md text-on-surface font-semibold">{{ $label }}</label>
    @endif

    <div class="flex min-h-10 flex-wrap gap-1.5 rounded-control border border-input-border bg-input-bg px-2 py-1.5">
        @forelse ($selectedItems as $item)
            <span
                wire:key="selected-{{ $addMethod }}-{{ $item['id'] }}"
                class="inline-flex max-w-full items-center gap-1 rounded-full border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] px-2 py-0.5 text-xs font-medium text-[var(--nb-text-primary)]"
            >
                <span class="truncate">{{ $item['label'] }}</span>
                <button
                    type="button"
                    wire:click="{{ $removeMethod }}({{ $item['id'] }})"
                    class="shrink-0 text-[var(--nb-text-secondary)] hover:text-[var(--nb-text-primary)]"
                    aria-label="Remove {{ $item['label'] }}"
                >
                    ×
                </button>
            </span>
        @empty
            <span class="px-1 py-0.5 text-xs text-[var(--nb-text-secondary)]">{{ $emptySelected }}</span>
        @endforelse
    </div>

    <div class="space-y-1.5">
        <input
            type="search"
            placeholder="{{ $searchPlaceholder }}"
            wire:model.live.debounce.250ms="{{ $searchModel }}"
            class="nb-input w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text transition-colors focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
        />
    </div>

    <div class="max-h-40 overflow-y-auto rounded-control border border-[var(--nb-border)] bg-[var(--nb-surface)]">
        @forelse ($suggestions as $suggestion)
            <button
                type="button"
                wire:key="suggest-{{ $addMethod }}-{{ $suggestion['id'] }}"
                wire:click="{{ $addMethod }}({{ $suggestion['id'] }})"
                class="flex w-full items-center justify-between gap-2 border-b border-[var(--nb-border)] px-3 py-2 text-left text-sm last:border-b-0 hover:bg-[var(--nb-surface-muted)]"
            >
                <span class="truncate text-[var(--nb-text-primary)]">{{ $suggestion['label'] }}</span>
                <span class="shrink-0 text-xs text-[var(--nb-text-secondary)]">Add</span>
            </button>
        @empty
            <p class="px-3 py-2 text-xs text-[var(--nb-text-secondary)]">{{ $emptySuggestions }}</p>
        @endforelse
    </div>

    @if ($resolvedError)
        <p class="text-xs text-danger">{{ $resolvedError }}</p>
    @endif
</div>
