@extends('whatsapp-m.layout')

@section('content')
<div class="wrap page-pad" data-testid="m-refer-page">
    <div class="page-head">
        <a class="back-link" href="{{ mUrl('', $mToken) }}" data-testid="m-refer-shop-link">← Back to shop</a>
        <a class="referral-wallet-nav" href="{{ mUrl('wallet', $mToken) }}" data-testid="m-refer-wallet-link">My Wallet</a>
    </div>

    <x-referral-hub
        :summary="$summary"
        :min-first-order-paise="$minFirstOrderPaise"
        :max-rewards-per-referrer="$maxRewardsPerReferrer"
        :wallet-url="mUrl('wallet', $mToken)"
    />
</div>
@endsection
