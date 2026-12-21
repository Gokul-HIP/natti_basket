@php
    $productId = (int) $product['productId'];
    $packs = $product['packs'] ?? [];
    $selectedPack = $product['selectedPack'] ?? null;
    $packId = $selectedPack !== null ? (int) $selectedPack['id'] : 0;
    $inStock = $selectedPack !== null && (bool) ($selectedPack['inStock'] ?? false);
    $qty = $selectedPack !== null ? (int) ($selectedPack['qty'] ?? 0) : 0;
    $maxUnits = $selectedPack !== null ? (int) ($selectedPack['maxUnits'] ?? 0) : 0;
    $priceLabel = $selectedPack['priceFormatted'] ?? \App\Livewire\Webview\Concerns\InteractsWithWebview::formatPaise((int) ($product['selling_price_paise'] ?? 0));
    $mrpLabel = $selectedPack['mrpFormatted'] ?? null;
    $unitLabel = $selectedPack['label'] ?? ($product['unitLabel'] ?? ($product['unit'] ?? 'kg'));
    $metaText = trim(($product['categoryName'] ?? '').' • '.$unitLabel, ' •');
@endphp
<article class="product-card" wire:key="webview-product-{{ $productId }}" data-testid="product-card-{{ $product['slug'] }}">
    <div class="product-card__media">
        <img
            src="{{ $product['img'] }}"
            alt="{{ $product['name'] }}"
            loading="lazy"
            width="640"
            height="480"
            draggable="false"
        >
    </div>

    <h3>{{ $product['name'] }}</h3>
    <p class="product-card__meta">{{ $metaText }}</p>

    @if (count($packs) > 1)
        <div class="product-card__packs" role="group" aria-label="Package sizes for {{ $product['name'] }}">
            @foreach ($packs as $pack)
                <button
                    type="button"
                    wire:click="selectPack({{ $productId }}, {{ (int) $pack['id'] }})"
                    class="product-card__pack-btn{{ (int) $pack['id'] === $packId ? ' is-active' : '' }}"
                    aria-pressed="{{ (int) $pack['id'] === $packId ? 'true' : 'false' }}"
                >
                    {{ $pack['label'] }}
                </button>
            @endforeach
        </div>
    @endif

    <div class="product-card__row">
        <div class="product-card__price">
            <b>{{ $priceLabel }}</b>
            <span class="product-card__unit">/ {{ $unitLabel }}</span>
            @if ($mrpLabel !== null)
                <span class="product-card__mrp">{{ $mrpLabel }}</span>
            @endif
        </div>

        @if (! $inStock || $packId <= 0)
            <button type="button" disabled class="product-card__stock">Out of Stock</button>
        @elseif ($qty > 0)
            <div class="product-card__stepper">
                <button
                    type="button"
                    wire:click="decreasePackage({{ $productId }}, {{ $packId }})"
                    aria-label="Remove one {{ $product['name'] }}"
                >
                    @include('webview.partials.icon', ['name' => 'minus', 'class' => 'icon-4'])
                </button>
                <span aria-live="polite">{{ $qty }}</span>
                <button
                    type="button"
                    wire:click="increasePackage({{ $productId }}, {{ $packId }})"
                    aria-label="Add one {{ $product['name'] }}"
                    @disabled($qty >= $maxUnits)
                >
                    @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-4'])
                </button>
            </div>
        @else
            <button
                type="button"
                wire:click="increasePackage({{ $productId }}, {{ $packId }})"
                class="product-card__add"
                aria-label="Add {{ $product['name'] }} to basket"
            >
                Add
            </button>
        @endif
    </div>
</article>
