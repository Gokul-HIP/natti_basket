@props([
    'transactions',
    'hasMoreTransactions' => false,
    'hasAnyTransactions' => false,
    'filter' => 'all',
    'page' => 1,
    'cashbackEnabled' => false,
    'emptyListText' => 'cashback, referral rewards and refunds',
    'shopUrl' => null,
    'orderRouteName' => null,
    'statelessUrl' => null,
])
@php
    $groupedByMonth = [];
    foreach ($transactions as $transaction) {
        $presented = \App\Services\WalletService::presentTransaction($transaction, (bool) $cashbackEnabled);
        $groupedByMonth[$presented['month_label']][] = [
            'model' => $transaction,
            'view' => $presented,
        ];
    }

    $svgIcons = [
        'gift' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"/>',
        'people' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'bag' => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'undo' => '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/>',
        'sliders' => '<line x1="4" x2="4" y1="21" y2="14"/><line x1="4" x2="4" y1="10" y2="3"/><line x1="12" x2="12" y1="21" y2="12"/><line x1="12" x2="12" y1="8" y2="3"/><line x1="20" x2="20" y1="21" y2="16"/><line x1="20" x2="20" y1="12" y2="3"/><line x1="2" x2="6" y1="14" y2="14"/><line x1="10" x2="14" y1="8" y2="8"/><line x1="18" x2="22" y1="16" y2="16"/>',
        'minus-circle' => '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/>',
    ];
@endphp
@if (! $hasAnyTransactions)
    <div class="wallet-empty" data-testid="wallet-empty">
        <svg class="wallet-empty__art" viewBox="0 0 88 88" fill="none" aria-hidden="true">
            <circle cx="44" cy="44" r="40" fill="currentColor" opacity="0.08"/>
            <rect x="22" y="28" width="44" height="32" rx="6" stroke="currentColor" stroke-width="2.2"/>
            <path d="M22 36h44" stroke="currentColor" stroke-width="2.2"/>
            <rect x="48" y="42" width="18" height="10" rx="3" fill="currentColor" opacity="0.18" stroke="currentColor" stroke-width="2"/>
        </svg>
        <p>Your wallet is empty — {{ $emptyListText }} will show up here.</p>
        @if ($shopUrl)
            <a class="wallet-btn wallet-btn--primary" href="{{ $shopUrl }}">Start shopping</a>
        @endif
    </div>
@elseif ($transactions->isEmpty())
    <div class="wallet-empty wallet-empty--filtered" data-testid="wallet-filter-empty">
        <p>No transactions here for this filter.</p>
        @if ($statelessUrl)
            <a
                class="wallet-btn wallet-btn--outline"
                href="{{ $statelessUrl.'?filter=all' }}"
                data-m-wallet-filter="all"
            >Show all activity</a>
        @else
            <button
                type="button"
                class="wallet-btn wallet-btn--outline"
                wire:click="setFilter('all')"
                wire:loading.attr="disabled"
                wire:target="setFilter,filter,loadMore"
            >Show all activity</button>
        @endif
    </div>
@else
    <div class="wallet-months">
        @foreach ($groupedByMonth as $monthLabel => $entries)
            <div class="wallet-month-group" data-testid="wallet-month-group">
                <h3 class="wallet-month-heading">{{ $monthLabel }}</h3>
                <ul class="wallet-ledger">
                    @foreach ($entries as $entry)
                        @php
                            $tx = $entry['model'];
                            $row = $entry['view'];
                            $iconPath = $svgIcons[$row['icon']] ?? $svgIcons['bag'];
                        @endphp
                        <li class="wallet-ledger__row" @if (! $statelessUrl) wire:key="wallet-tx-{{ $tx->id }}" @endif data-testid="wallet-row">
                            <span class="wallet-ledger__icon is-{{ $row['tone'] }}" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                                    {!! $iconPath !!}
                                </svg>
                            </span>

                            <div class="wallet-ledger__body">
                                <b class="wallet-ledger__title">{{ $row['title'] }}</b>
                                <div class="wallet-ledger__meta">
                                    @if ($tx->order !== null)
                                        @if ($orderRouteName)
                                            <a href="{{ route($orderRouteName, ['orderCode' => $tx->order->order_code]) }}">{{ $tx->order->order_code }}</a>
                                        @else
                                            <span>{{ $tx->order->order_code }}</span>
                                        @endif
                                    @endif
                                    @if ($tx->showsCustomerReason($cashbackEnabled))
                                        <em data-testid="wallet-row-reason">{{ $tx->displayNote() }}</em>
                                    @endif
                                    <span>{{ $row['date_label'] }}</span>
                                </div>
                            </div>

                            <div class="wallet-ledger__amounts">
                                <strong class="wallet-amount wallet-amount--{{ $row['tone'] }}" data-testid="wallet-row-amount">
                                    {{ $row['signed_amount'] }}
                                </strong>
                                <span class="wallet-ledger__balance">Balance {{ $row['balance_after'] }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>

    @if ($hasMoreTransactions)
        <div class="wallet-pagination" data-testid="wallet-pagination">
            @if ($statelessUrl)
                <a
                    class="wallet-btn wallet-btn--outline wallet-load-more"
                    href="{{ $statelessUrl.'?filter='.$filter.'&page='.((int) $page + 1) }}"
                    data-testid="wallet-load-more"
                    data-m-wallet-more
                    data-filter="{{ $filter }}"
                    data-page="{{ (int) $page + 1 }}"
                >Load more</a>
            @else
                <button
                    type="button"
                    class="wallet-btn wallet-btn--outline wallet-load-more"
                    wire:click="loadMore"
                    wire:loading.attr="disabled"
                    wire:target="setFilter,filter,loadMore"
                    data-testid="wallet-load-more"
                >
                    <span wire:loading.remove wire:target="loadMore">Load more</span>
                    <span wire:loading wire:target="loadMore">Loading…</span>
                </button>
            @endif
        </div>
    @endif
@endif
