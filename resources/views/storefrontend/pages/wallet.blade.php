<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="wallet-main">
        <div class="wrap page-pad">
            <nav class="crumbs" aria-label="Breadcrumb" data-testid="wallet-breadcrumb">
                <a href="{{ route('storefront.home') }}">Home</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <a href="{{ route('storefront.profile') }}">My Account</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <span aria-current="page">My Wallet</span>
            </nav>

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
                :shop-url="route('storefront.home')"
                :refer-url="route('storefront.referral')"
                order-route-name="storefront.orders.show"
                :is-webview="false"
            />
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
