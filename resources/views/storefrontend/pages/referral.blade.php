@php
    $fmt = [\App\Services\ReferralService::class, 'formatRupees'];
@endphp
<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="referral-main">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <nav class="eyebrow" aria-label="Breadcrumb">
                        <a href="{{ route('storefront.profile') }}">Account</a> • <span aria-current="page">Refer &amp; Earn</span>
                    </nav>
                    <h1 class="display-title">Refer &amp; Earn</h1>
                    <p class="lede">Invite friends to {{ brand()->name() }} and earn wallet credit when their first order is delivered.</p>
                </div>
            </div>

            @if ($summary !== null)
                <x-referral-panel :summary="$summary" />

                <section class="referral-card" aria-labelledby="referral-how-title" data-testid="referral-how">
                    <h2 id="referral-how-title" class="eyebrow">How it works</h2>
                    <ol class="referral-steps">
                        <li>Share your code or link with a friend.</li>
                        <li>They sign up and place their first order with your code.</li>
                        <li>
                            Once it is delivered you get {{ $fmt($summary['referrer_reward_paise']) }} in your wallet{{ $summary['friend_reward_paise'] > 0 ? ' and they get '.$fmt($summary['friend_reward_paise']) : '' }}.
                        </li>
                    </ol>
                </section>

                <div class="referral-stats" data-testid="referral-stats">
                    <div class="referral-stat"><span>Friends joined</span><strong data-testid="referral-stat-joined">{{ $summary['stats']['joined'] }}</strong></div>
                    <div class="referral-stat"><span>Rewards earned</span><strong data-testid="referral-stat-earned">{{ $fmt($summary['stats']['earned_paise']) }}</strong></div>
                    <div class="referral-stat"><span>Pending</span><strong data-testid="referral-stat-pending">{{ $summary['stats']['pending'] }}</strong></div>
                </div>

                <section aria-labelledby="referral-list-title" data-testid="referral-list">
                    <h2 id="referral-list-title" class="eyebrow">Your referrals</h2>

                    @if ($summary['rows']->isEmpty())
                        <p class="lede" data-testid="referral-empty">No referrals yet. Share your code to get started.</p>
                    @else
                        <ul class="referral-list">
                            @foreach ($summary['rows'] as $row)
                                <li data-testid="referral-row">
                                    <div>
                                        <b>{{ $row['name'] }}</b>
                                        <small>{{ $row['date']?->timezone('Asia/Kolkata')->format('j M Y') }}</small>
                                    </div>
                                    <div>
                                        <span class="referral-badge referral-badge--{{ $row['status']->value }}">{{ $row['status']->label() }}</span>
                                        <strong>{{ $fmt($row['amount_paise']) }}</strong>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
