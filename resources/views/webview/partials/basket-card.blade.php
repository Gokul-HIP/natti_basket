@php
    $basketId = (int) $basket['id'];
    $lineId = (int) ($basket['cart_line_id'] ?? 0);
    $qty = (int) ($basket['qty'] ?? 0);
    $inStock = (bool) ($basket['in_stock'] ?? false);
    $maxUnits = (int) ($basket['max_units'] ?? 0);
@endphp
<article class="product-card basket-card" wire:key="webview-basket-{{ $basketId }}" data-testid="basket-card-{{ $basketId }}">
    <div class="product-card__media">
        <img
            src="{{ $basket['img'] }}"
            alt="{{ $basket['name'] }}"
            loading="lazy"
            width="640"
            height="480"
            draggable="false"
        >
        @if ($basket['savings_formatted'] !== null)
            <span class="basket-card__badge" data-testid="basket-card-saving-{{ $basketId }}">Save {{ $basket['savings_formatted'] }}</span>
        @endif
    </div>

    <h3>{{ $basket['name'] }}</h3>
    <p class="product-card__meta">
        {{ $basket['component_count'] }} {{ $basket['component_count'] === 1 ? 'item' : 'items' }}
        @if ($basket['valid_until_label'] !== null)
            • Valid till {{ $basket['valid_until_label'] }}
        @endif
    </p>
    <p class="basket-card__includes" data-testid="basket-card-includes-{{ $basketId }}">{{ $basket['includes_label'] }}</p>

    <div class="product-card__row">
        <div class="product-card__price">
            <b>{{ $basket['price_formatted'] }}</b>
            @if ($basket['mrp_formatted'] !== null)
                <span class="product-card__mrp">{{ $basket['mrp_formatted'] }}</span>
            @endif
        </div>

        @if (! $inStock)
            <button type="button" disabled class="product-card__stock">Out of Stock</button>
        @elseif ($qty > 0 && $lineId > 0)
            <div class="product-card__stepper">
                <button
                    type="button"
                    wire:click="decreaseBasket({{ $lineId }})"
                    aria-label="Remove one {{ $basket['name'] }}"
                    data-testid="basket-card-decrease-{{ $basketId }}"
                >
                    @include('webview.partials.icon', ['name' => 'minus', 'class' => 'icon-4'])
                </button>
                <span aria-live="polite">{{ $qty }}</span>
                <button
                    type="button"
                    wire:click="increaseBasket({{ $lineId }})"
                    aria-label="Add one {{ $basket['name'] }}"
                    data-testid="basket-card-increase-{{ $basketId }}"
                    @disabled($qty >= $maxUnits)
                >
                    @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-4'])
                </button>
            </div>
        @else
            <button
                type="button"
                wire:click="addBasket({{ $basketId }})"
                class="product-card__add"
                aria-label="Add {{ $basket['name'] }} to basket"
                data-testid="basket-card-add-{{ $basketId }}"
            >
                Add
            </button>
        @endif
    </div>
</article>
