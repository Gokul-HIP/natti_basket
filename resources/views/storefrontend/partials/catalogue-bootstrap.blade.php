{{-- Server-authoritative catalogue + wishlist payload for storefront JS. --}}
@php
    $wishlistSlugs = $wishlistSlugs ?? [];
    if ($wishlistSlugs === [] && auth()->check()) {
        $wishlistSlugs = app(\App\Services\WishlistService::class)->savedSlugsForUser(auth()->user());
    }
    $wishlistCount = is_countable($wishlistSlugs) ? count($wishlistSlugs) : 0;
@endphp
<script type="application/json" id="naati-catalogue-data">
{!! json_encode([
    'products' => $catalogueProducts ?? [],
    'categories' => $catalogueCategories ?? [],
    'meta' => $catalogueMeta ?? [],
    'product' => $catalogueProduct ?? null,
    'notFound' => $catalogueNotFound ?? false,
    'wishlist' => [
        'authenticated' => auth()->check(),
        'slugs' => array_values($wishlistSlugs),
        'count' => $wishlistCount,
        'loginUrl' => route('login', ['redirect' => url()->current()]),
        'toggleUrlTemplate' => url('/wishlist/__SLUG__'),
        'statusUrl' => route('storefront.wishlist.status'),
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
</script>
