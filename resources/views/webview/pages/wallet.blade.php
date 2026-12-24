<div>
    <main id="main" data-testid="webview-wallet">
        <div class="wrap page-pad">
            <a class="back-link" href="{{ route('whatsapp.webview.home') }}">
                @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-4'])
                Back to shop
            </a>

            <div class="page-head">
                <div>
                    <h1 class="display-title">My Wallet</h1>
                    <p class="lede">
                        {{ $cashbackEnabled ? 'Cashback and refunds credited to your wallet can be used at checkout.' : 'Refunds credited to your wallet can be used at checkout.' }}
                    </p>
                </div>
            </div>

            <x-wallet-hub
                :balance-paise="$balancePaise"
                :transactions="$transactions"
                :has-more-transactions="$hasMoreTransactions"
                :stats="$stats"
                :filter="$filter"
                :has-any-transactions="$hasAnyTransactions"
                :cashback-enabled="$cashbackEnabled"
                :referral-enabled="$referralEnabled"
                :pending-cashback="$pendingCashback"
                :shop-url="route('whatsapp.webview.home')"
                :refer-url="route('whatsapp.webview.refer')"
                :order-route-name="null"
                :is-webview="true"
            />
        </div>
    </main>
</div>
