@props([
    'align' => 'right',
    'width' => 'w-56',
])

@php
    $alignmentClasses = match ($align) {
        'left' => 'left-0 origin-top-left',
        'top' => 'bottom-full mb-2 right-0 origin-bottom-right',
        default => 'right-0 origin-top-right',
    };
@endphp

<div {{ $attributes->merge(['class' => 'relative inline-block text-left']) }} x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <div @click="open = !open">
        {{ $trigger }}
    </div>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="absolute z-40 mt-2 {{ $width }} {{ $alignmentClasses }} rounded-xl border border-[#dde5df] bg-surface-container-lowest shadow-botanical-md py-1.5"
        @click="open = false"
    >
        {{ $slot }}
    </div>
</div>
