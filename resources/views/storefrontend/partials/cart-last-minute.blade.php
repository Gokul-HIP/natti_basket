@if (($lastMinuteProducts ?? []) !== [])
    <section class="last-minute" aria-labelledby="last-minute-heading" data-testid="last-minute-additions">
        <h2 id="last-minute-heading">Last Minute Additions</h2>
        <p class="last-minute__lede">Fresh picks to complete today's basket before checkout.</p>
        <ul>
            @foreach ($lastMinuteProducts as $product)
                <li data-testid="last-minute-card-{{ $product['id'] }}">
                    <a class="lm-photo" href="{{ route('storefront.product', ['id' => $product['id']]) }}">
                        <img src="{{ $product['img'] }}" alt="{{ $product['name'] }}" loading="lazy">
                    </a>
                    <h3>
                        <a href="{{ route('storefront.product', ['id' => $product['id']]) }}">{{ $product['name'] }}</a>
                    </h3>
                    @if (! empty($product['blurb']))
                        <p class="lm-blurb">{{ $product['blurb'] }}</p>
                    @endif
                    <div class="lm-buy">
                        <div class="lm-price">
                            <b>₹{{ $product['price'] }}</b>
                            <span>/{{ $product['unit'] }}</span>
                            @if (! empty($product['mrp']))
                                <p class="lm-mrp">₹{{ $product['mrp'] }}</p>
                            @endif
                        </div>
                        <button
                            type="button"
                            aria-label="Add {{ $product['name'] }} to basket"
                            wire:click="addSuggestion({{ (int) $product['productId'] }})"
                        >
                            Add
                            <x-storefront.icon name="plus" class="icon-3" />
                        </button>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
