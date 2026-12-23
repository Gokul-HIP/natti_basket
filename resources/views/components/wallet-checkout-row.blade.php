@props(['summary', 'disabled' => false])
@php
    $money = static function (int $paise): string {
        $rupees = $paise / 100;

        return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
    };
    $state = $summary['state'];
    $canUse = $summary['usable_paise'] > 0;
@endphp
<div class="wallet-checkout" data-testid="checkout-wallet" data-state="{{ $state }}">
    <p class="review-hint" data-testid="checkout-wallet-balance">Wallet balance <b>{{ $money($summary['balance_paise']) }}</b></p>
    <label class="review-hint" data-testid="checkout-wallet-toggle">
        <input type="checkbox" wire:model.live="useWallet" data-testid="checkout-use-wallet" @disabled($disabled || ! $canUse) />
        Use wallet balance
    </label>
    @if ($state === \App\Services\WalletCheckoutPolicy::STATE_EMPTY)
        <p class="review-hint" data-testid="checkout-wallet-hint">Cashback you earn can be used here</p>
    @elseif ($state === \App\Services\WalletCheckoutPolicy::STATE_TOO_SMALL)
        <p class="review-hint" data-testid="checkout-wallet-hint">Wallet can't be used on an order this small</p>
    @elseif ($state === \App\Services\WalletCheckoutPolicy::STATE_CAPPED)
        <p class="review-hint" data-testid="checkout-wallet-hint">
            You can use up to {{ $money($summary['usable_paise']) }} on this order (at least {{ $money($summary['minimum_order_paise']) }} must be paid online)
        </p>
    @endif
</div>
