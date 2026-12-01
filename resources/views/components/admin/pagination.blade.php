@props([
    'paginator' => null,
    'summary' => null,
])

<div {{ $attributes->merge(['class' => 'px-4 py-3 bg-surface-container-lowest border-t border-[#dde5df] flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-body-sm text-outline']) }}>
    <div>
        @if ($paginator && method_exists($paginator, 'total'))
            Showing
            <span class="font-data-mono font-semibold text-primary">{{ $paginator->firstItem() ?? 0 }}</span>
            to
            <span class="font-data-mono font-semibold text-primary">{{ $paginator->lastItem() ?? 0 }}</span>
            of
            <span class="font-data-mono font-semibold text-primary">{{ $paginator->total() }}</span>
            records
        @elseif ($summary)
            {{ $summary }}
        @else
            Showing 0 records
        @endif
    </div>

    @if ($paginator && method_exists($paginator, 'links'))
        <div>
            {{ $paginator->links() }}
        </div>
    @elseif ($slot->isNotEmpty())
        <div class="flex items-center gap-1.5">
            {{ $slot }}
        </div>
    @endif
</div>
