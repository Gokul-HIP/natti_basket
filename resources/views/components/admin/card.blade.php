@props([
    'muted' => false,
    'padding' => 'p-5',
    'title' => null,
    'subtitle' => null,
])

<div {{ $attributes->merge([
    'class' => ($muted ? 'nb-card-muted' : 'nb-card') . ($padding ? " {$padding}" : ''),
]) }}>
    @if ($title)
        <div class="mb-4 border-b border-[var(--nb-border)] pb-3">
            <h2 class="text-sm font-semibold text-[var(--nb-text-primary)]">{{ $title }}</h2>
            @if ($subtitle)
                <p class="mt-0.5 text-xs text-[var(--nb-text-secondary)]">{{ $subtitle }}</p>
            @endif
        </div>
    @endif
    {{ $slot }}
</div>
