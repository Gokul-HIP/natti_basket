<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="referral-main">
        <div class="wrap page-pad">
            <nav class="crumbs" aria-label="Breadcrumb" data-testid="referral-breadcrumb">
                <a href="{{ route('storefront.home') }}">Home</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <a href="{{ route('storefront.profile') }}">My Account</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <span aria-current="page">Refer &amp; Earn</span>
            </nav>

            <div class="page-head">
                <div>
                    <h1 class="display-title">Refer &amp; Earn</h1>
                    <p class="lede">Invite friends to {{ brand()->name() }} and earn wallet credit when their first order is delivered.</p>
                </div>
            </div>

            @if ($summary !== null)
                <x-referral-hub
                    :summary="$summary"
                    :wallet-url="route('storefront.wallet')"
                    :min-first-order-paise="$minFirstOrderPaise"
                    :max-rewards-per-referrer="$maxRewardsPerReferrer"
                    :is-webview="false"
                />
            @endif
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
