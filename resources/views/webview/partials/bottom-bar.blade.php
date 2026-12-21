@php
    $fmt = [\App\Livewire\Webview\Concerns\InteractsWithWebview::class, 'formatPaise'];
    $hasLines = (bool) ($totals['has_lines'] ?? false);
    $belowMin = (bool) ($totals['below_minimum'] ?? true);
    $locked = ! $hasLines || $belowMin;
    $minFormatted = $fmt((int) ($totals['minimum_order_value_paise'] ?? 0));
    $remFormatted = $fmt((int) ($totals['remaining_to_minimum_paise'] ?? 0));
    $qty = (int) ($totals['total_quantity'] ?? 0);

    if (! $hasLines) {
        $hint = 'Minimum order '.$minFormatted;
    } elseif ($belowMin) {
        $hint = 'Add '.$remFormatted.' more (min '.$minFormatted.')';
    } else {
        $hint = $qty.' '.($qty === 1 ? 'item' : 'items').' in basket';
    }
@endphp
<div id="cart-bar" class="cart-bar" role="region" aria-label="Basket total">
    <div class="wrap cart-bar__inner">
        <div class="cart-bar__total">
            <span class="cart-bar__label">Total</span>
            <b data-testid="bar-total">{{ $fmt((int) ($totals['grand_total_paise'] ?? 0)) }}</b>
            <small class="{{ $locked ? 'is-warn' : '' }}">{{ $hint }}</small>
        </div>

        @if ($locked)
            <button type="button" class="cart-bar__cta" disabled aria-disabled="true" data-testid="proceed-checkout">
                Proceed to Checkout
            </button>
        @else
            <a class="cart-bar__cta" href="{{ route('whatsapp.webview.checkout') }}" data-testid="proceed-checkout">
                Proceed to Checkout
                @include('webview.partials.icon', ['name' => 'arrow-right', 'class' => 'icon-4'])
            </a>
        @endif
    </div>
</div>
