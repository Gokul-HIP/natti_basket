@props([
    'balancePaise',
    'transactions',
    'hasMoreTransactions' => false,
    'stats',
    'filter' => 'all',
    'hasAnyTransactions' => false,
    'cashbackEnabled' => false,
    'referralEnabled' => false,
    'pendingCashback' => null,
    'shopUrl',
    'referUrl' => null,
    'orderRouteName' => null,
    'isWebview' => false,
    'statelessUrl' => null,
    'page' => 1,
])
@php
    $fmt = [\App\Services\WalletService::class, 'formatPaise'];
    $cashbackEarned = (int) ($stats['cashback_earned_paise'] ?? 0);
    $referralEarned = (int) ($stats['referral_earned_paise'] ?? 0);
    $usedOnOrders = (int) ($stats['used_on_orders_paise'] ?? 0);

    $miniStats = [];
    if ($cashbackEnabled && $cashbackEarned > 0) {
        $miniStats[] = ['label' => 'Cashback earned', 'value' => $fmt($cashbackEarned)];
    }
    if ($referralEnabled && $referralEarned > 0) {
        $miniStats[] = ['label' => 'Referral rewards', 'value' => $fmt($referralEarned)];
    }
    if ($usedOnOrders > 0) {
        $miniStats[] = ['label' => 'Used on orders', 'value' => $fmt($usedOnOrders)];
    }

    $emptyParts = [];
    if ($cashbackEnabled) {
        $emptyParts[] = 'cashback';
    }
    if ($referralEnabled) {
        $emptyParts[] = 'referral rewards';
    }
    $emptyParts[] = 'refunds';
    if (count($emptyParts) > 1) {
        $lastPart = array_pop($emptyParts);
        $emptyListText = implode(', ', $emptyParts).' and '.$lastPart;
    } else {
        $emptyListText = $emptyParts[0];
    }

    $filters = [
        'all' => 'All',
        'earned' => 'Earned',
        'spent' => 'Spent',
        'refunds' => 'Refunds',
    ];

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

<div class="wallet-shell {{ $isWebview ? 'wallet-shell--compact' : 'wallet-shell--desktop' }}">
    <div class="wallet-aside">
        <section class="wallet-hero" aria-labelledby="wallet-balance-title" data-testid="wallet-balance">
            <svg class="wallet-hero__motif" viewBox="0 0 160 160" fill="none" aria-hidden="true">
                <path d="M128 24C84 24 44 62 44 108c0 12 3 23 8 32 46-4 84-42 84-88 0-10-3-20-8-28Z" fill="currentColor" opacity="0.1"/>
                <path d="M52 140C72 104 98 76 128 48" stroke="currentColor" stroke-width="2" opacity="0.16" stroke-linecap="round"/>
            </svg>

            <div class="wallet-hero__top">
                <span class="wallet-hero__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20">
                        <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/>
                        <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>
                    </svg>
                </span>
                <h2 id="wallet-balance-title" class="wallet-hero__label">Available balance</h2>
            </div>

            <p class="wallet-hero__amount" data-testid="wallet-balance-amount">{{ $fmt((int) $balancePaise) }}</p>

            @if ($miniStats !== [])
                <div class="wallet-hero__stats" data-testid="wallet-stats">
                    @foreach ($miniStats as $stat)
                        <div class="wallet-hero__stat">
                            <span>{{ $stat['label'] }}</span>
                            <b>{{ $stat['value'] }}</b>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="wallet-hero__actions">
                <a class="wallet-btn wallet-btn--primary" href="{{ $shopUrl }}" data-testid="wallet-shop-btn">Shop now</a>
                @if ($referralEnabled && $referUrl)
                    <a class="wallet-btn wallet-btn--secondary" href="{{ $referUrl }}" data-testid="wallet-refer-link">Refer &amp; Earn</a>
                @endif
            </div>
        </section>

        @if ($pendingCashback !== null)
            <x-wallet-pending-cashback :pending="$pendingCashback" />
        @endif
    </div>

    <div class="wallet-main-col">
        <section
            class="wallet-history-card"
            aria-labelledby="wallet-history-title"
            data-testid="wallet-history"
            wire:loading.class="is-loading"
            wire:target="setFilter,filter,loadMore"
        >
            <div class="wallet-history-card__head">
                <h2 id="wallet-history-title" class="wallet-section-title">History</h2>

                <div class="wallet-filters" role="tablist" aria-label="Filter wallet history" data-testid="wallet-filters">
                    @foreach ($filters as $key => $label)
                        @php
                            $isActive = $filter === $key;
                        @endphp
                        @if ($statelessUrl)
                            <a
                                role="tab"
                                class="wallet-filter-chip {{ $isActive ? 'is-active' : '' }}"
                                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                                href="{{ $statelessUrl.'?filter='.$key }}"
                                data-testid="wallet-filter-{{ $key }}"
                            >{{ $label }}</a>
                        @else
                            <button
                                type="button"
                                role="tab"
                                class="wallet-filter-chip {{ $isActive ? 'is-active' : '' }}"
                                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                                aria-pressed="{{ $isActive ? 'true' : 'false' }}"
                                wire:click="setFilter('{{ $key }}')"
                                wire:loading.attr="disabled"
                                wire:target="setFilter,filter,loadMore"
                                data-testid="wallet-filter-{{ $key }}"
                            >{{ $label }}</button>
                        @endif
                    @endforeach
                </div>
            </div>

            <x-wallet-history-list
                :transactions="$transactions"
                :has-more-transactions="$hasMoreTransactions"
                :has-any-transactions="$hasAnyTransactions"
                :filter="$filter"
                :page="$page"
                :cashback-enabled="$cashbackEnabled"
                :empty-list-text="$emptyListText"
                :shop-url="$shopUrl"
                :order-route-name="$orderRouteName"
                :stateless-url="$statelessUrl"
            />
        </section>

        <details class="wallet-faq" data-testid="wallet-faq" wire:key="wallet-faq-details" wire:ignore.self>
            <summary class="wallet-faq__summary">
                <span>How your wallet works</span>
                <span aria-hidden="true">▾</span>
            </summary>
            <ul class="wallet-faq__list">
                @if ($cashbackEnabled)
                    <li>Cashback is credited automatically after your order is delivered.</li>
                @endif
                @if ($referralEnabled)
                    <li>Referral rewards are added to your wallet once earned.</li>
                @endif
                <li>Use your wallet balance at checkout up to the order cap — rewards never expire.</li>
            </ul>
        </details>
    </div>
</div>
