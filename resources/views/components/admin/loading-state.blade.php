@props([
    'label' => 'Refreshing operations view...',
])

<div {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 rounded-lg bg-surface-container-low border border-[#dde5df] px-3 py-1.5 text-body-sm font-medium text-primary-container']) }} role="status" aria-live="polite">
    <svg class="h-4 w-4 animate-spin text-secondary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
    </svg>
    <span>{{ $label }}</span>
</div>
