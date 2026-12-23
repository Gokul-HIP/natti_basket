@php
    $fmt = [\App\Services\ReferralService::class, 'formatRupees'];
@endphp
<div>
    <main id="main" data-testid="webview-refer">
        <div class="wrap page-pad">
            <a class="back-link" href="{{ route('whatsapp.webview.wallet') }}">
                @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-4'])
                Back to wallet
            </a>

            <div class="page-head">
                <div>
                    <p class="eyebrow">Account • <span>Refer &amp; Earn</span></p>
                    <h1 class="display-title">Refer &amp; Earn</h1>
                    <p class="lede">
                        Share your code. When a friend's first order is delivered you get {{ $fmt($summary['referrer_reward_paise']) }} in your wallet{{ $summary['friend_reward_paise'] > 0 ? ' and they get '.$fmt($summary['friend_reward_paise']) : '' }}.
                    </p>
                </div>
            </div>

            <x-referral-panel :summary="$summary" />
        </div>
    </main>
</div>
