<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CartService;
use App\Services\DealCampaignService;
use App\Services\StorefrontCatalogueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class StorefrontProductDetailApiController extends Controller
{
    public const MAX_BATCH_IDS = 24;

    public function __invoke(
        int $productId,
        StorefrontCatalogueService $catalogue,
        CartService $carts,
    ): JsonResponse {
        $started = hrtime(true);
        $product = Product::query()
            ->publishable()
            ->with([
                'category',
                'primaryImage',
                'images',
                'packages',
                'storeInventories',
                'activeHighlights',
            ])
            ->whereKey($productId)
            ->first();

        if ($product === null || $product->packages->isEmpty()) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        $data = $this->cachedPayloadForProduct($product, $catalogue, $carts);
        if ($data === null) {
            return response()->json(['message' => 'Product unavailable.'], 404);
        }

        $durMs = round((hrtime(true) - $started) / 1e6, 2);

        return $this->jsonWithHeaders($data, $durMs);
    }

    public function batch(
        Request $request,
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        DealCampaignService $deals,
    ): JsonResponse {
        $started = hrtime(true);
        $rawIds = (string) $request->query('ids', '');
        $ids = collect(explode(',', $rawIds))
            ->map(static fn (string $v): int => (int) trim($v))
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->take(self::MAX_BATCH_IDS)
            ->values();

        if ($ids->isEmpty()) {
            return response()->json(['data' => (object) []]);
        }

        $products = Product::query()
            ->publishable()
            ->with([
                'category',
                'primaryImage',
                'images',
                'packages',
                'storeInventories',
                'activeHighlights',
            ])
            ->whereIn('id', $ids->all())
            ->get();

        $liveDeals = $deals->liveDealsForProducts($products);
        $map = [];
        foreach ($products as $product) {
            if ($product->packages->isEmpty()) {
                continue;
            }
            $data = $this->cachedPayloadForProduct($product, $catalogue, $carts, $liveDeals);
            if ($data !== null) {
                $map[(string) $product->id] = $data;
            }
        }

        $durMs = round((hrtime(true) - $started) / 1e6, 2);

        return $this->jsonWithHeaders(['data' => (object) $map], $durMs);
    }

    /**
     * @param  array<int, \App\Models\DealCampaignProduct>|null  $liveDeals
     * @return array<string, mixed>|null
     */
    private function cachedPayloadForProduct(
        Product $product,
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        ?array $liveDeals = null,
    ): ?array {
        $stamp = $product->updated_at?->getTimestamp() ?? 0;
        $cacheKey = "sf:line_detail:{$product->id}:{$stamp}";

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($product, $catalogue, $carts, $liveDeals): ?array {
            $payload = $catalogue->toCardPayload($product, $liveDeals);
            $highlights = $product->activeHighlights
                ->sortBy([['display_order', 'asc'], ['id', 'asc']])
                ->take(6)
                ->map(static fn ($h): array => [
                    'title' => (string) $h->title,
                    'body' => (string) ($h->description ?? ''),
                ])
                ->values()
                ->all();
            $packs = [];
            foreach ($payload['packs'] as $pack) {
                if (! is_numeric($pack['id'] ?? null)) {
                    continue;
                }

                $package = $product->packages->firstWhere('id', (int) $pack['id']);
                if ($package === null || (int) $package->product_id !== $product->id) {
                    continue;
                }

                $maxUnits = $carts->maxPurchasableUnitsFor($product, $package);
                $packs[] = [
                    'id' => (int) $pack['id'],
                    'label' => $pack['label'] ?? '',
                    'price' => $pack['price'] ?? 0,
                    'mrp' => $pack['mrp'] ?? null,
                    'maxUnits' => $maxUnits,
                    'inStock' => $maxUnits >= 1,
                ];
            }

            if ($packs === []) {
                return null;
            }

            return [
                'productId' => $product->id,
                'categoryName' => $payload['categoryName'] ?? 'Farm Fresh',
                'name' => $payload['name'] ?? $product->name,
                'img' => $payload['img'] ?? null,
                'description' => $payload['description'] ?? '',
                'highlights' => $highlights,
                'price' => $payload['price'] ?? 0,
                'mrp' => $payload['mrp'] ?? null,
                'packs' => $packs,
            ];
        });

        return $cached;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function jsonWithHeaders(array $body, float $durMs): JsonResponse
    {
        $etag = '"'.sha1(json_encode($body) ?: '').'"';

        return response()
            ->json($body)
            ->header('Cache-Control', 'private, max-age=60')
            ->header('ETag', $etag)
            ->header('Server-Timing', "detail;dur={$durMs}");
    }
}
