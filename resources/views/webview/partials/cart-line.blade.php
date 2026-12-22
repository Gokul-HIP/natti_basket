@php
    $fmt = [\App\Livewire\Webview\Concerns\InteractsWithWebview::class, 'formatPaise'];
    $isBasket = (bool) ($isBasket ?? false);
    $lineId = (int) $line['id'];
    $qty = (int) ($line['quantity'] ?? 1);
    $isPurchasable = (bool) ($line['is_purchasable'] ?? true);
    $canIncrease = (bool) ($line['can_increase'] ?? true);
    $unitPaise = $line['unit_price_paise'] ?? null;
    $lineTotalPaise = $line['line_total_paise'] ?? null;
    $imageUrl = $line['image_url'] ?? asset('webview/images/hero-basket.jpg');
    if ($imageUrl === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE) {
        $imageUrl = asset('webview/images/hero-basket.jpg');
    }
    $tag = $isBasket
        ? 'Weekly Basket'
        : ((bool) ($line['is_deal'] ?? false) ? 'Deal of the Day' : ($line['category'] ?? 'Farm Fresh'));
    $packLabel = $isBasket
        ? ((string) ($line['item_count_label'] ?? 'Curated basket'))
        : ((string) ($line['package_label'] ?? ''));
@endphp
<article class="cart-line" wire:key="webview-cart-{{ $isBasket ? 'basket' : 'item' }}-{{ $lineId }}" data-testid="cart-line-{{ $lineId }}">
    <img src="{{ $imageUrl }}" alt="{{ $line['name'] }}" width="96" height="96" loading="lazy">

    <div class="cart-line__copy">
        <span class="mini-tag">{{ $tag }}</span>
        <h3 class="cart-line__name">{{ $line['name'] }}</h3>
        <p class="cart-line__pack">
            {{ $packLabel }}
            @if ($unitPaise !== null)
                • {{ $fmt((int) $unitPaise) }}
            @endif
        </p>
        @if (! empty($line['availability_message']))
            <p class="field-error" data-testid="cart-line-stock-{{ $lineId }}" data-stock-status="{{ $line['stock_status'] ?? '' }}">{{ $line['availability_message'] }}</p>
        @elseif (! $isPurchasable && ! empty($line['availability_explanation']))
            <p class="field-error" data-testid="cart-line-stock-{{ $lineId }}">{{ $line['availability_explanation'] }}</p>
        @elseif (! $isBasket && ($line['stock_status'] ?? null) === 'ok' && ! empty($line['stock_label']))
            <p class="cart-line__stock" data-testid="cart-line-stock-{{ $lineId }}" data-stock-status="ok">{{ $line['stock_label'] }}</p>
        @endif
    </div>

    <div class="cart-line__controls">
        <div class="inline-stepper">
            <button
                type="button"
                wire:click="{{ $isBasket ? 'decreaseBasket' : 'decrease' }}({{ $lineId }})"
                aria-label="Decrease {{ $line['name'] }}"
            >
                @include('webview.partials.icon', ['name' => 'minus', 'class' => 'icon-3'])
            </button>
            <span>{{ $qty }}</span>
            <button
                type="button"
                wire:click="{{ $isBasket ? 'increaseBasket' : 'increase' }}({{ $lineId }})"
                aria-label="Increase {{ $line['name'] }}"
                @disabled(! $canIncrease)
            >
                @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-3'])
            </button>
        </div>

        <b class="cart-line__total">
            {{ $lineTotalPaise !== null ? $fmt((int) $lineTotalPaise) : '—' }}
        </b>

        <button
            type="button"
            class="icon-btn"
            wire:click="{{ $isBasket ? 'removeBasket' : 'remove' }}({{ $lineId }})"
            aria-label="Remove {{ $line['name'] }}"
        >
            @include('webview.partials.icon', ['name' => 'trash-2', 'class' => 'icon-4'])
        </button>
    </div>
</article>
