@props([
    'icon' => 'inbox',
    'title' => 'No records available yet',
    'description' => 'Data will appear here once this operations module is connected.',
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center py-8 px-4']) }}>
    <div class="h-11 w-11 rounded-xl bg-surface-container-low text-secondary flex items-center justify-center mb-3">
        <span class="material-symbols-outlined text-[24px]">{{ $icon }}</span>
    </div>
    <h4 class="font-title-sm text-primary">{{ $title }}</h4>
    <p class="font-body-sm text-outline max-w-sm mt-1">{{ $description }}</p>
    @if ($slot->isNotEmpty())
        <div class="mt-4">
            {{ $slot }}
        </div>
    @endif
</div>
