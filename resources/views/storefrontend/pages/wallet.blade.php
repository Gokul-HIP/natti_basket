@php
    $formatPaise = static function (int $paise): string {
        $rupees = $paise / 100;

        return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
    };
@endphp
<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="wallet-main">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <nav class="eyebrow" aria-label="Breadcrumb">
                        <a href="{{ route('storefront.profile') }}">Account</a> • <span aria-current="page">My Wallet</span>
                    </nav>
                    <h1 class="display-title">My Wallet</h1>
                    <p class="lede">
                        {{ $cashbackEnabled ? 'Cashback and refunds credited to your wallet can be used at checkout.' : 'Refunds credited to your wallet can be used at checkout.' }}
                    </p>
                </div>
            </div>

            <section class="wallet-balance" aria-labelledby="wallet-balance-title" data-testid="wallet-balance">
                <h2 id="wallet-balance-title" class="eyebrow">Available balance</h2>
                <p class="display-title" data-testid="wallet-balance-amount">{{ $formatPaise($balancePaise) }}</p>
            </section>

            @if ($pendingCashback !== null)
                <x-wallet-pending-cashback :pending="$pendingCashback" />
            @endif

            <section aria-labelledby="wallet-history-title" data-testid="wallet-history">
                <h2 id="wallet-history-title" class="eyebrow">History</h2>

                @if ($transactions->isEmpty())
                    <p class="lede" data-testid="wallet-empty">No wallet activity yet.</p>
                @else
                    <ul class="wallet-history">
                        @foreach ($transactions as $transaction)
                            <li wire:key="wallet-tx-{{ $transaction->id }}" data-testid="wallet-row">
                                <div>
                                    <b>{{ $transaction->source->customerLabel($cashbackEnabled) }}</b>
                                    <span>{{ $transaction->created_at?->timezone('Asia/Kolkata')->format('j M Y, g:i A') }}</span>
                                    @if ($transaction->order !== null)
                                        <a href="{{ route('storefront.orders.show', ['orderCode' => $transaction->order->order_code]) }}">
                                            {{ $transaction->order->order_code }}
                                        </a>
                                    @endif
                                    @if ($cashbackEnabled && $transaction->source === \App\Enums\WalletTransactionSource::Reversal)
                                        <em data-testid="wallet-row-reason">{{ $transaction->displayNote() }}</em>
                                    @endif
                                </div>
                                <div>
                                    <strong class="{{ $transaction->isCredit() ? 'is-good' : '' }}" data-testid="wallet-row-amount">
                                        {{ $transaction->isCredit() ? '+' : '−' }}{{ $formatPaise((int) $transaction->amount_paise) }}
                                    </strong>
                                    <span>Balance {{ $formatPaise((int) $transaction->balance_after_paise) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="orders-pagination" data-testid="wallet-pagination">
                        {{ $transactions->links() }}
                    </div>
                @endif
            </section>
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
