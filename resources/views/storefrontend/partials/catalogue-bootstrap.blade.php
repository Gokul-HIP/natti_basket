{{-- Server-authoritative catalogue + wishlist/cart payload for storefront JS. --}}
@php
    $wishlistSlugs = $wishlistSlugs ?? [];
    if ($wishlistSlugs === [] && auth()->check()) {
        $wishlistSlugs = app(\App\Services\WishlistService::class)->savedSlugsForUser(auth()->user());
    }
    $wishlistCount = is_countable($wishlistSlugs) ? count($wishlistSlugs) : 0;

    $cartService = app(\App\Services\CartService::class);
    $settings = app(\App\Services\SystemSettingService::class);
    $cartAuthenticated = auth()->check();
    // The cart page already priced the basket for this render; every other page prices it here, once.
    $cartSummary = $cartAuthenticated
        ? (isset($cartSummary) && is_array($cartSummary) ? $cartSummary : $cartService->summarizeForUser(auth()->user()))
        : null;
    $cartQtyMap = $cartAuthenticated
        ? $cartService->quantityMapFromLines($cartSummary['lines'] ?? [])
        : [];
    $cartLineIdMap = $cartAuthenticated
        ? $cartService->lineIdMapFromLines($cartSummary['lines'] ?? [])
        : [];
    $basketQtyMap = [];
    $basketLineIdMap = [];
    if ($cartAuthenticated) {
        foreach ($cartSummary['basket_lines'] ?? [] as $bLine) {
            $bId = (int) ($bLine['weekly_basket_id'] ?? 0);
            if ($bId > 0) {
                $basketQtyMap[$bId] = (int) ($bLine['quantity'] ?? 0);
                $basketLineIdMap[$bId] = (int) ($bLine['id'] ?? 0);
            }
        }
    }
    $cartCount = $cartAuthenticated
        ? (int) ($cartSummary['total_quantity'] ?? 0)
        : 0;

    $lastMinutePayload = [];
    if (isset($lastMinuteProducts) && is_array($lastMinuteProducts)) {
        $lastMinutePayload = $lastMinuteProducts;
    } else {
        try {
            $catalogueService = app(\App\Services\StorefrontCatalogueService::class);
            $cartProductIds = collect($cartSummary['lines'] ?? [])->pluck('product_id')->all();
            $lastMinutePayload = app(\App\Services\LastMinuteAdditionService::class)->presentForCart(
                $catalogueService,
                $cartService,
                $cartProductIds,
            );
        } catch (\Throwable) {
            $lastMinutePayload = [];
        }
    }
@endphp
<script type="application/json" id="naati-catalogue-data">
{!! json_encode([
    'products' => $catalogueProducts ?? [],
    'categories' => $catalogueCategories ?? [],
    'meta' => $catalogueMeta ?? [],
    'product' => $catalogueProduct ?? null,
    'related' => $catalogueRelated ?? [],
    'notFound' => $catalogueNotFound ?? false,
    'lastMinuteAdditions' => $lastMinutePayload,
    'wishlist' => [
        'authenticated' => auth()->check(),
        'slugs' => array_values($wishlistSlugs),
        'count' => $wishlistCount,
        'loginUrl' => route('login', ['redirect' => url()->current()]),
        'toggleUrlTemplate' => url('/wishlist/__SLUG__'),
        'statusUrl' => route('storefront.wishlist.status'),
    ],
    'cart' => [
        'authenticated' => $cartAuthenticated,
        'count' => $cartCount,
        'qtyMap' => $cartQtyMap,
        'lineIdMap' => $cartLineIdMap,
        'basketQtyMap' => $basketQtyMap,
        'basketLineIdMap' => $basketLineIdMap,
        'minOrderPaise' => $settings->minimumOrderValuePaise(),
        'minOrderRupees' => (int) round($settings->minimumOrderValuePaise() / 100),
        'deliveryChargePaise' => $cartAuthenticated ? ($cartSummary['delivery_charge_paise'] ?? null) : null,
        'deliveryIsFree' => $cartAuthenticated ? (bool) ($cartSummary['delivery_is_free'] ?? false) : false,
        'deliveryIsConfigured' => $cartAuthenticated ? (bool) ($cartSummary['delivery_is_configured'] ?? false) : false,
        'deliveryLabel' => $cartAuthenticated ? (string) ($cartSummary['delivery_label'] ?? 'Pending') : 'At checkout',
        'loginUrl' => route('login', ['redirect' => url()->current()]),
        'statusUrl' => route('storefront.cart.status'),
        'addUrl' => route('storefront.cart.items.store'),
        'mergeUrl' => route('storefront.cart.merge'),
        'updateUrlTemplate' => url('/cart/items/__ID__'),
        'removeUrlTemplate' => url('/cart/items/__ID__'),
        'addBasketUrl' => route('storefront.cart.baskets.store'),
        'updateBasketUrlTemplate' => url('/cart/baskets/__ID__'),
        'removeBasketUrlTemplate' => url('/cart/baskets/__ID__'),
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
</script>
