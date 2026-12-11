@props([
    'disabled' => false,
])

<label class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center {{ $disabled ? 'cursor-not-allowed opacity-50' : '' }}">
    <input
        type="checkbox"
        {{ $attributes->merge(['class' => 'peer sr-only']) }}
        @disabled($disabled)
    />
    <span class="absolute inset-0 rounded-full bg-[var(--nb-text-muted)]/40 transition-colors duration-200 peer-checked:bg-[var(--nb-brand-secondary)] peer-focus-visible:ring-2 peer-focus-visible:ring-[var(--nb-brand-secondary)]/30 peer-disabled:cursor-not-allowed"></span>
    <span class="pointer-events-none absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-[var(--nb-surface)] shadow-sm transition duration-200 peer-checked:translate-x-5"></span>
</label>
