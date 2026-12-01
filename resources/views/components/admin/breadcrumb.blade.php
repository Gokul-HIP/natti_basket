@props([
    'items' => [],
])

<nav aria-label="Breadcrumb" {{ $attributes->merge(['class' => 'flex items-center gap-1.5 text-label-md text-outline flex-wrap']) }}>
    <a href="{{ route('admin.dashboard') }}" class="hover:text-on-surface transition-colors">
        Console
    </a>

    @foreach ($items as $item)
        <span class="material-symbols-outlined text-[16px] text-outline/80">chevron_right</span>
        @if (! empty($item['url']) && ! $loop->last)
            <a href="{{ $item['url'] }}" class="hover:text-on-surface transition-colors">
                {{ $item['label'] }}
            </a>
        @else
            <span class="{{ $loop->last ? 'text-on-surface font-semibold' : '' }}">
                {{ $item['label'] }}
            </span>
        @endif
    @endforeach
</nav>
