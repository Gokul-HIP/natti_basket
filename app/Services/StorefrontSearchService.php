<?php

namespace App\Services;

use App\Models\Product;
use App\Support\QuantityScale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class StorefrontSearchService
{
    public const CACHE_KEY = 'storefront:fuzzy-search-index';

    public const CACHE_TTL_SECONDS = 300;

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Find fuzzy matching product IDs using cached lightweight metadata.
     *
     * @param  list<int>  $excludeIds
     * @return array{ids: list<int>, suggestion: ?string}
     */
    public function fuzzyMatchIds(string $rawQuery, array $excludeIds = [], int $limit = 6): array
    {
        $normQuery = $this->normalize($rawQuery);
        if (mb_strlen($normQuery) < 3) {
            return ['ids' => [], 'suggestion' => null];
        }

        $queryWords = array_values(array_filter(explode(' ', $normQuery), static fn (string $w): bool => mb_strlen($w) >= 3));
        if ($queryWords === []) {
            return ['ids' => [], 'suggestion' => null];
        }

        $index = $this->cachedIndex();
        $excludeMap = array_fill_keys($excludeIds, true);
        $scored = [];

        foreach ($index as $row) {
            $id = (int) $row['id'];
            if (isset($excludeMap[$id])) {
                continue;
            }

            $bestScore = null;
            $matchedWord = null;

            foreach ($row['words'] as $word) {
                $wordLen = strlen($word);
                if ($wordLen < 3) {
                    continue;
                }

                foreach ($queryWords as $qw) {
                    $qLen = strlen($qw);
                    $maxDist = max($qLen, $wordLen) <= 4 ? 1 : 2;
                    $dist = levenshtein($qw, $word);
                    $phoneticMatch = ($qLen >= 4 && soundex($qw) === soundex($word))
                        || ($qLen >= 4 && metaphone($qw) === metaphone($word));

                    if ($dist <= $maxDist || ($phoneticMatch && $dist <= $maxDist + 1)) {
                        $score = $dist * 10 + ($phoneticMatch ? 0 : 2) + ($row['in_stock'] ? 0 : 5);
                        if ($bestScore === null || $score < $bestScore) {
                            $bestScore = $score;
                            $matchedWord = $word;
                        }
                    }
                }
            }

            if ($bestScore !== null) {
                $scored[] = [
                    'id' => $id,
                    'score' => $bestScore,
                    'name' => $row['raw_name'],
                    'word' => $matchedWord,
                ];
            }
        }

        usort($scored, static fn (array $a, array $b): int => $a['score'] <=> $b['score'] ?: strcmp($a['name'], $b['name']));
        $top = array_slice($scored, 0, $limit);

        return [
            'ids' => array_column($top, 'id'),
            'suggestion' => $top !== [] ? strtolower((string) $top[0]['word']) : null,
        ];
    }

    /**
     * @return list<array{id: int, raw_name: string, words: list<string>, in_stock: bool}>
     */
    private function cachedIndex(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            $products = Product::query()
                ->publishable()
                ->with(['category:id,name,slug,is_active', 'storeInventories'])
                ->select(['id', 'category_id', 'name', 'name_kn', 'sku'])
                ->get();

            $rows = [];
            foreach ($products as $product) {
                $haystack = implode(' ', array_filter([
                    (string) $product->name,
                    (string) ($product->name_kn ?? ''),
                    (string) ($product->category?->name ?? ''),
                    (string) ($product->sku ?? ''),
                ]));
                $normalized = $this->normalize($haystack);
                $words = array_values(array_unique(array_filter(explode(' ', $normalized))));

                $inStock = false;
                foreach ($product->storeInventories as $inv) {
                    if ($inv->is_active && $inv->availableMilli() > 0) {
                        $inStock = true;
                        break;
                    }
                }

                $rows[] = [
                    'id' => (int) $product->id,
                    'raw_name' => (string) $product->name,
                    'words' => $words,
                    'in_stock' => $inStock,
                ];
            }

            return $rows;
        });
    }

    public function normalize(string $value): string
    {
        $lower = mb_strtolower(trim($value));
        $stripped = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower) ?? $lower;

        return trim(preg_replace('/\s+/', ' ', $stripped) ?? $stripped);
    }

    /**
     * Shared ranked product search used by both storefront and /m WhatsApp webview.
     *
     * Ranking: exact name > name starts-with > word starts-with > category/name_kn/sku > contains,
     * then in-stock first, then name ASC, then id ASC. Falls back to fuzzyMatchIds when < 3 matches.
     *
     * @return array{products: Collection<int, Product>, suggestion: ?string, fuzzy: bool}
     */
    public function searchProducts(string $rawQuery, int $limit = 8): array
    {
        $raw = mb_substr(trim(preg_replace('/\s+/', ' ', $rawQuery) ?? $rawQuery), 0, 64);
        if (mb_strlen($raw) < 2) {
            return ['products' => collect(), 'suggestion' => null, 'fuzzy' => false];
        }

        $escaped = addcslashes($raw, '\\%_');
        $containsLike = '%'.$escaped.'%';
        $startsLike = $escaped.'%';
        $wordStartsLike = '% '.$escaped.'%';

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
            ->orderByRaw(
                'CASE WHEN LOWER(products.name) = LOWER(?) THEN 0 '
                .'WHEN products.name LIKE ? THEN 1 '
                .'WHEN products.name LIKE ? THEN 2 '
                .'WHEN (products.name_kn LIKE ? OR sc.name LIKE ? OR products.sku LIKE ?) THEN 3 '
                .'ELSE 4 END ASC',
                [$raw, $startsLike, $wordStartsLike, $containsLike, $containsLike, $containsLike],
            )
            ->orderByRaw('CASE WHEN '.$inStockSql.' THEN 0 ELSE 1 END ASC')
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->limit($limit)
            ->get();

        $suggestion = null;
        $onlyFuzzy = false;
        $products = $exactProducts;

        if ($exactProducts->count() < min(3, $limit)) {
            $excludeIds = $exactProducts->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $fuzzyResult = $this->fuzzyMatchIds($raw, $excludeIds, $limit - $exactProducts->count());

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

        return [
            'products' => $products,
            'suggestion' => $onlyFuzzy ? $suggestion : null,
            'fuzzy' => $onlyFuzzy,
        ];
    }

    /**
     * Build the unified suggestion JSON row shared by storefront and /m.
     *
     * @return array{id: string, slug: string, name: string, category: string, pack: string, price: int, img: string, in_stock: bool, url: string}
     */
    public function suggestPayload(Product $product, StorefrontCatalogueService $catalogue, ?string $url = null): array
    {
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
            'url' => $url ?? '/product?id='.rawurlencode($product->slug),
        ];
    }
}
