<?php

namespace App\Services;

use App\Models\Product;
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
}
