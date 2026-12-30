<div>
    @include('storefrontend.partials.header')

    <main id="main" class="sub-shell">
        <div class="wrap sub-wrap">
            <section class="sub-state-card" data-testid="subscription-confirmed-card">
                <div class="sub-state-icon sub-state-icon--ok" aria-hidden="true">
                    <x-storefront.icon name="check-circle-2" class="icon-6" />
                </div>
                <p class="eyebrow">Daily Subscription</p>
                <h1 class="display-title">Subscription confirmed</h1>

                @if ($subscription)
                    <p class="muted">Your daily farm-fresh vegetable basket is scheduled and ready.</p>
                    <dl class="sub-confirmed-dl">
                        <div>
                            <dt>Start date</dt>
                            <dd>{{ $subscription->start_date->format('D j M Y') }}</dd>
                        </div>
                        <div>
                            <dt>Delivery slot</dt>
                            <dd>{{ $subscription->slot?->name ?? 'Assigned' }}</dd>
                        </div>
                        <div>
                            <dt>Members</dt>
                            <dd>{{ $subscription->members }}</dd>
                        </div>
                        <div>
                            <dt>Total paid</dt>
                            <dd>₹{{ number_format($subscription->total_amount_paise / 100, 2) }}</dd>
                        </div>
                    </dl>
                @endif

                <div class="sub-state-actions">
                    <a href="{{ route('storefront.profile') }}#my-subscription" class="btn btn-primary">View my subscription</a>
                    <a href="{{ route('storefront.home') }}" class="btn btn-outline">Continue shopping</a>
                </div>
            </section>
        </div>
    </main>
</div>
