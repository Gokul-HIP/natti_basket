<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\StorefrontCatalogueService;
use App\Services\StorefrontSearchService;
use App\Support\QuantityScale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchSuggestController extends Controller
{
    public function __invoke(
        Request $request,
        StorefrontCatalogueService $catalogue,
        StorefrontSearchService $search,
    ): JsonResponse {
        $raw = mb_substr(trim((string) $request->query('q', '')), 0, 80);

        if (mb_strlen($raw) < 2) {
            return response()->json([
                'data' => [],
                'query' => $raw,
                'suggestion' => null,
                'fuzzy' => false,
            ]);
        }

        // Escape LIKE wildcards so literal % and _ do not match arbitrary characters.
        $escaped = addcslashes($raw, '\\%_');
        $containsLike = '%'.$escaped.'%';
        $startsLike = $escaped.'%';

        $inStockSql = 'EXISTS (SELECT 1 FROM store_inventories si WHERE si.product_id = products.id AND si.is_active = 1 AND (si.quantity_on_hand - si.reserved_quantity) > 0)';

        $exactProducts = Product::query()
            ->publishable()
            ->leftJoin('categories as sc', 'sc.id', '=', 'products.category_id')
            ->select('products.*')
            ->with(['category:id,name,slug,is_active', 'primaryImage', 'images', 'packages', 'storeInventories'])
            ->where(function (Builder $query) use ($containsLike): void {
                $query->where('products.name', 'like', $containsLike)
                    ->orWhere('products.name_kn', 'like', $containsLike)
                    ->orWhere('products.sku', 'like', $containsLike)
                    ->orWhere('sc.name', 'like', $containsLike);
            })
            ->orderByRaw('CASE WHEN LOWER(products.name) = LOWER(?) THEN 0 WHEN products.name LIKE ? THEN 1 WHEN products.name_kn LIKE ? THEN 1 ELSE 2 END ASC', [$raw, $startsLike, $startsLike])
            ->orderByRaw('CASE WHEN '.$inStockSql.' THEN 0 ELSE 1 END ASC')
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->limit(6)
            ->get();

        $suggestion = null;
        $onlyFuzzy = false;
        $products = $exactProducts;

        if ($exactProducts->count() < 3) {
            $excludeIds = $exactProducts->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $fuzzyResult = $search->fuzzyMatchIds($raw, $excludeIds, 6 - $exactProducts->count());

            if ($fuzzyResult['ids'] !== []) {
                $fuzzyProducts = Product::query()
                    ->publishable()
                    ->with(['category:id,name,slug,is_active', 'primaryImage', 'images', 'packages', 'storeInventories'])
                    ->whereIn('id', $fuzzyResult['ids'])
                    ->get()
                    ->keyBy('id');

                $orderedFuzzy = collect($fuzzyResult['ids'])
                    ->map(static fn (int $id) => $fuzzyProducts->get($id))
                    ->filter()
                    ->values();

                if ($orderedFuzzy->isNotEmpty()) {
                    $suggestion = $fuzzyResult['suggestion'];
                    $onlyFuzzy = $exactProducts->isEmpty();
                    $products = $exactProducts->concat($orderedFuzzy)->values();
                }
            }
        }

        $data = $products->map(function (Product $product) use ($catalogue): array {
            $availableMilli = 0;
            foreach ($product->storeInventories as $inventory) {
                if ($inventory->is_active) {
                    $availableMilli += $inventory->availableMilli();
                }
            }

            $packages = $product->packages;
            if ($packages->isNotEmpty()) {
                $defaultPack = $packages->first(function ($pkg) use ($availableMilli): bool {
                    $unitMilli = max(1, QuantityScale::fromDb((string) $pkg->quantity));

                    return $pkg->is_default && intdiv(max(0, $availableMilli), $unitMilli) >= 1;
                }) ?? $packages->first(function ($pkg) use ($availableMilli): bool {
                    $unitMilli = max(1, QuantityScale::fromDb((string) $pkg->quantity));

                    return intdiv(max(0, $availableMilli), $unitMilli) >= 1;
                }) ?? $packages->firstWhere('is_default', true) ?? $packages->first();

                $unitMilli = max(1, QuantityScale::fromDb((string) $defaultPack->quantity));
                $inStock = intdiv(max(0, $availableMilli), $unitMilli) >= 1;
                $packLabel = $defaultPack->label();
                $priceRupees = (int) round($defaultPack->selling_price_paise / 100);
            } else {
                $unitMilli = max(1, QuantityScale::fromDb((string) $product->unit_quantity));
                $inStock = intdiv(max(0, $availableMilli), $unitMilli) >= 1;
                $qty = rtrim(rtrim(number_format((float) $product->unit_quantity, 3, '.', ''), '0'), '.');
                $unit = $product->unit_of_measure?->shortLabel() ?? '';
                $packLabel = trim($qty.' '.$unit);
                $priceRupees = (int) round($product->selling_price_paise / 100);
            }

            $imgPath = $product->primaryImage?->path ?? $product->images->first()?->path;

            return [
                'id' => $product->slug,
                'slug' => $product->slug,
                'name' => (string) $product->name,
                'category' => (string) ($product->category?->name ?? ''),
                'pack' => $packLabel,
                'price' => $priceRupees,
                'img' => $catalogue->publicImageUrl($imgPath) ?? StorefrontCatalogueService::FALLBACK_IMAGE,
                'in_stock' => $inStock,
                'url' => '/product?id='.rawurlencode($product->slug),
            ];
        })->values()->all();

        return response()->json([
            'data' => $data,
            'query' => Str::limit($raw, 80, ''),
            'suggestion' => $onlyFuzzy ? $suggestion : null,
            'fuzzy' => $onlyFuzzy,
        ]);
    }
}
