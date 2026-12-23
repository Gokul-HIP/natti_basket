@php
    $fmt = [\App\Livewire\Webview\Concerns\InteractsWithWebview::class, 'formatPaise'];
@endphp
<div>
    <main id="main" data-testid="webview-wallet">
        <div class="wrap page-pad">
            <a class="back-link" href="{{ route('whatsapp.webview.home') }}">
                @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-4'])
                Back to shop
            </a>

            <div class="page-head">
                <div>
                    <p class="eyebrow">Account • <span>My Wallet</span></p>
                    <h1 class="display-title">My Wallet</h1>
                    <p class="lede">
                        {{ $cashbackEnabled ? 'Cashback and refunds credited to your wallet can be used at checkout.' : 'Refunds credited to your wallet can be used at checkout.' }}
                    </p>
                </div>
            </div>

            <section class="wallet-balance" aria-labelledby="wallet-balance-title" data-testid="wallet-balance">
                <h2 id="wallet-balance-title" class="eyebrow">Available balance</h2>
                <p class="wallet-balance__amount" data-testid="wallet-balance-amount">{{ $fmt($balancePaise) }}</p>
            </section>

            @if ($referralEnabled)
                <p class="lede" data-testid="wallet-refer-link">
                    <a href="{{ route('whatsapp.webview.refer') }}">Refer &amp; Earn — invite a friend and get wallet credit</a>
                </p>
            @endif

            @if ($pendingCashback !== null)
                <x-wallet-pending-cashback :pending="$pendingCashback" />
            @endif

            <section class="wallet-history-section" aria-labelledby="wallet-history-title" data-testid="wallet-history">
                <h2 id="wallet-history-title" class="eyebrow">History</h2>

                @if ($transactions->isEmpty())
                    <p class="lede" data-testid="wallet-empty">No wallet activity yet.</p>
                @else
                    <ul class="wallet-history">
                        @foreach ($transactions as $transaction)
                            <li wire:key="wallet-tx-{{ $transaction->id }}" data-testid="wallet-row">
                                <div>
                                    <b>{{ $transaction->customerSourceLabel($cashbackEnabled) }}</b>
                                    <span>{{ $transaction->created_at?->timezone('Asia/Kolkata')->format('j M Y, g:i A') }}</span>
                                    @if ($transaction->order !== null)
                                        <span>{{ $transaction->order->order_code }}</span>
                                    @endif
                                    @if ($transaction->showsCustomerReason($cashbackEnabled))
                                        <em data-testid="wallet-row-reason">{{ $transaction->displayNote() }}</em>
                                    @endif
                                </div>
                                <div>
                                    <strong class="{{ $transaction->isCredit() ? 'is-good' : '' }}" data-testid="wallet-row-amount">
                                        {{ $transaction->isCredit() ? '+' : '−' }}{{ $fmt((int) $transaction->amount_paise) }}
                                    </strong>
                                    <span>Balance {{ $fmt((int) $transaction->balance_after_paise) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="wallet-pagination" data-testid="wallet-pagination">
                        {{ $transactions->links() }}
                    </div>
                @endif
            </section>
        </div>
    </main>
</div>
