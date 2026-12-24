<div>
    <main id="main" data-testid="webview-refer">
        <div class="wrap page-pad">
            <div class="referral-webview-nav">
                <a class="back-link" href="{{ route('whatsapp.webview.home') }}" data-testid="webview-refer-shop-link">
                    @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-4'])
                    Back to shop
                </a>
                <a class="referral-wallet-nav" href="{{ route('whatsapp.webview.wallet') }}" data-testid="webview-refer-wallet-link">
                    My Wallet
                </a>
            </div>

            <div class="page-head">
                <div>
                    <h1 class="display-title">Refer &amp; Earn</h1>
                    <p class="lede">Invite friends to {{ brand()->name() }} and earn wallet credit when their first order is delivered.</p>
                </div>
            </div>

            <x-referral-hub
                :summary="$summary"
                :wallet-url="route('whatsapp.webview.wallet')"
                :min-first-order-paise="$minFirstOrderPaise"
                :max-rewards-per-referrer="$maxRewardsPerReferrer"
                :is-webview="true"
            />
        </div>
    </main>
</div>
