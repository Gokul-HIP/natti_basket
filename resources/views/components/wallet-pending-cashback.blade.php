@props(['pending'])
@php
    $orders = is_array($pending['orders'] ?? null) ? $pending['orders'] : [];
    $cancelled = is_array($pending['cancelled'] ?? null) ? $pending['cancelled'] : [];
    $totalPaise = (int) ($pending['total_paise'] ?? 0);
    $fmt = [\App\Services\WalletService::class, 'formatPaise'];
@endphp

@if ($totalPaise > 0 && $orders !== [])
    <section class="wallet-pending-card" aria-labelledby="wallet-pending-title" data-testid="wallet-pending-cashback">
        <div class="wallet-pending-card__head">
            <div class="wallet-pending-card__title-wrap">
                <span class="wallet-pending-card__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
                        <path d="M5 22h14"/><path d="M5 2h14"/>
                        <path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/>
                        <path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/>
                    </svg>
                </span>
                <div>
                    <h2 id="wallet-pending-title" class="wallet-pending-card__title">Pending cashback</h2>
                    <p class="wallet-pending-card__total" data-testid="wallet-pending-total">{{ $fmt($totalPaise) }} waiting</p>
                </div>
            </div>
            <span class="wallet-chip wallet-chip--amber">After delivery</span>
        </div>

        <ul class="wallet-pending-list">
            @foreach ($orders as $line)
                <li data-testid="wallet-pending-row">
                    <div>
                        <b>{{ $line['order_code'] }}</b>
                        <span>Credited after delivery</span>
                    </div>
                    <strong class="wallet-amount wallet-amount--credit">+{{ $fmt((int) $line['amount_paise']) }}</strong>
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if ($cancelled !== [])
    <section class="wallet-cancelled-card" aria-labelledby="wallet-cancelled-title" data-testid="wallet-cancelled-cashback">
        @if (count($cancelled) > 3)
            <details class="wallet-cancelled-card__details" wire:key="wallet-cancelled-details" wire:ignore.self>
                <summary id="wallet-cancelled-title" class="wallet-cancelled-card__summary">
                    <span>Cancelled cashback ({{ count($cancelled) }})</span>
                    <span class="wallet-cancelled-card__chevron" aria-hidden="true">▾</span>
                </summary>
                <ul class="wallet-cancelled-list">
                    @foreach ($cancelled as $line)
                        <li data-testid="wallet-pending-cancelled-row">
                            <div>
                                <b>{{ $line['order_code'] }}</b>
                                <span>Cashback cancelled — order was cancelled</span>
                            </div>
                            <s class="wallet-amount wallet-amount--muted">{{ $fmt((int) $line['amount_paise']) }}</s>
                        </li>
                    @endforeach
                </ul>
            </details>
        @else
            <h2 id="wallet-cancelled-title" class="wallet-cancelled-card__heading">Cancelled cashback</h2>
            <ul class="wallet-cancelled-list">
                @foreach ($cancelled as $line)
                    <li data-testid="wallet-pending-cancelled-row">
                        <div>
                            <b>{{ $line['order_code'] }}</b>
                            <span>Cashback cancelled — order was cancelled</span>
                        </div>
                        <s class="wallet-amount wallet-amount--muted">{{ $fmt((int) $line['amount_paise']) }}</s>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
