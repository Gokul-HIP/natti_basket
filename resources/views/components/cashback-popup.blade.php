@props(['reference', 'amountPaise', 'walletUrl'])
@php
    $rupees = $amountPaise / 100;
    $amountLabel = '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
@endphp
{{-- Shown once per order by cashback-popup.js (localStorage keyed by the order reference). --}}
<div
    class="cashback-popup"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cashback-popup-title"
    data-cashback-popup
    data-reference="{{ $reference }}"
    data-testid="cashback-popup"
    wire:ignore
    hidden
>
    <canvas class="cashback-popup__confetti" aria-hidden="true"></canvas>
    <div class="cashback-popup__card">
        <button type="button" class="cashback-popup__close" aria-label="Close" data-cashback-close data-testid="cashback-popup-close">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
        <span class="cashback-popup__badge" aria-hidden="true">₹</span>
        <h2 id="cashback-popup-title" class="cashback-popup__title" data-testid="cashback-popup-title">You'll earn {{ $amountLabel }} cashback!</h2>
        <p class="cashback-popup__sub">Credited to your wallet once your order is delivered</p>
        <a class="cashback-popup__link" href="{{ $walletUrl }}" data-testid="cashback-popup-wallet">Check your balance in your wallet</a>
    </div>
</div>
