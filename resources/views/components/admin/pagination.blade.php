@props([
    'paginator' => null,
    'summary' => null,
])

@if ($paginator && method_exists($paginator, 'hasPages'))
    @if ($paginator->hasPages())
        <div {{ $attributes->merge(['class' => 'px-4.5 py-3.5 bg-card border-t border-border-subtle']) }}>
            {{ $paginator->links() }}
        </div>
    @endif
@else
    <div {{ $attributes->merge(['class' => 'px-4.5 py-3.5 bg-card border-t border-border-subtle flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-body-sm text-text-muted']) }}>
        <div>
            @if ($summary)
                {{ $summary }}
            @else
                Showing 0 records
            @endif
        </div>

        @if ($slot->isNotEmpty())
            <div class="flex items-center gap-1.5">
                {{ $slot }}
            </div>
        @endif
    </div>
@endif
