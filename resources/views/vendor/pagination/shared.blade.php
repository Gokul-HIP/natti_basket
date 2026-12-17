@php
    $skin = ($skin ?? null) === 'admin' ? 'admin' : 'storefront';
    $mode = ($mode ?? null) === 'livewire' ? 'livewire' : 'blade';
    $simple = (bool) ($simple ?? false);
    $pageName = method_exists($paginator, 'getPageName') ? $paginator->getPageName() : 'page';
    $current = (int) $paginator->currentPage();
    $isLengthAware = ! $simple && method_exists($paginator, 'lastPage') && method_exists($paginator, 'total');
    $last = $isLengthAware ? (int) $paginator->lastPage() : null;

    $items = [];
    if ($isLengthAware && $last >= 1) {
        if ($last <= 7) {
            for ($i = 1; $i <= $last; $i++) {
                $items[] = $i;
            }
        } else {
            $items[] = 1;
            $winStart = max(2, $current - 1);
            $winEnd = min($last - 1, $current + 1);

            if ($winStart > 2) {
                $items[] = '…';
            }
            for ($i = $winStart; $i <= $winEnd; $i++) {
                $items[] = $i;
            }
            if ($winEnd < $last - 1) {
                $items[] = '…';
            }
            $items[] = $last;
        }
    }

    $prevChevron = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
    $nextChevron = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="nb-pager nb-pager--{{ $skin }}">
        @if ($isLengthAware)
            <div class="nb-pager__summary">
                Showing <strong>{{ $paginator->firstItem() ?? 0 }}</strong> to <strong>{{ $paginator->lastItem() ?? 0 }}</strong> of <strong>{{ $paginator->total() }}</strong> results
            </div>
        @else
            <div class="nb-pager__summary">
                Page <strong>{{ $current }}</strong>
            </div>
        @endif

        <div class="nb-pager__desktop">
            {{-- Previous --}}
            @if ($paginator->onFirstPage())
                <span class="nb-pager__btn {{ $skin === 'admin' ? 'nb-pager__btn--icon' : '' }} is-disabled" aria-disabled="true" aria-label="Previous page">
                    {!! $prevChevron !!}
                    @if ($skin === 'storefront')
                        <span>Previous</span>
                    @endif
                </span>
            @elseif ($mode === 'livewire')
                <button type="button" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled" class="nb-pager__btn {{ $skin === 'admin' ? 'nb-pager__btn--icon' : '' }}" aria-label="Previous page">
                    {!! $prevChevron !!}
                    @if ($skin === 'storefront')
                        <span>Previous</span>
                    @endif
                </button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="nb-pager__btn {{ $skin === 'admin' ? 'nb-pager__btn--icon' : '' }}" aria-label="Previous page">
                    {!! $prevChevron !!}
                    @if ($skin === 'storefront')
                        <span>Previous</span>
                    @endif
                </a>
            @endif

            {{-- Page Numbers --}}
            @foreach ($items as $item)
                @if ($item === '…')
                    <span class="nb-pager__dots" aria-hidden="true">…</span>
                @elseif ((int) $item === $current)
                    <span class="nb-pager__btn nb-pager__btn--page is-current" aria-current="page">{{ $item }}</span>
                @elseif ($mode === 'livewire')
                    <button type="button" wire:key="nb-page-{{ $pageName }}-{{ $item }}" wire:click="gotoPage({{ $item }}, '{{ $pageName }}')" wire:loading.attr="disabled" class="nb-pager__btn nb-pager__btn--page" aria-label="Go to page {{ $item }}">{{ $item }}</button>
                @else
                    <a href="{{ $paginator->url($item) }}" class="nb-pager__btn nb-pager__btn--page" aria-label="Go to page {{ $item }}">{{ $item }}</a>
                @endif
            @endforeach

            {{-- Next --}}
            @if ($paginator->hasMorePages())
                @if ($mode === 'livewire')
                    <button type="button" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled" class="nb-pager__btn {{ $skin === 'admin' ? 'nb-pager__btn--icon' : '' }}" aria-label="Next page">
                        @if ($skin === 'storefront')
                            <span>Next</span>
                        @endif
                        {!! $nextChevron !!}
                    </button>
                @else
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="nb-pager__btn {{ $skin === 'admin' ? 'nb-pager__btn--icon' : '' }}" aria-label="Next page">
                        @if ($skin === 'storefront')
                            <span>Next</span>
                        @endif
                        {!! $nextChevron !!}
                    </a>
                @endif
            @else
                <span class="nb-pager__btn {{ $skin === 'admin' ? 'nb-pager__btn--icon' : '' }} is-disabled" aria-disabled="true" aria-label="Next page">
                    @if ($skin === 'storefront')
                        <span>Next</span>
                    @endif
                    {!! $nextChevron !!}
                </span>
            @endif
        </div>

        <div class="nb-pager__mobile">
            @if ($paginator->onFirstPage())
                <span class="nb-pager__btn is-disabled" aria-disabled="true" aria-label="Previous page">
                    {!! $prevChevron !!}
                    <span>Previous</span>
                </span>
            @elseif ($mode === 'livewire')
                <button type="button" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled" class="nb-pager__btn" aria-label="Previous page">
                    {!! $prevChevron !!}
                    <span>Previous</span>
                </button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="nb-pager__btn" aria-label="Previous page">
                    {!! $prevChevron !!}
                    <span>Previous</span>
                </a>
            @endif

            <span class="nb-pager__mobile-status">
                @if ($isLengthAware)
                    Page {{ $current }} of {{ $last }}
                @else
                    Page {{ $current }}
                @endif
            </span>

            @if ($paginator->hasMorePages())
                @if ($mode === 'livewire')
                    <button type="button" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled" class="nb-pager__btn" aria-label="Next page">
                        <span>Next</span>
                        {!! $nextChevron !!}
                    </button>
                @else
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="nb-pager__btn" aria-label="Next page">
                        <span>Next</span>
                        {!! $nextChevron !!}
                    </a>
                @endif
            @else
                <span class="nb-pager__btn is-disabled" aria-disabled="true" aria-label="Next page">
                    <span>Next</span>
                    {!! $nextChevron !!}
                </span>
            @endif
        </div>
    </nav>
@endif
