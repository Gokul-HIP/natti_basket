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

        $result = $search->searchProducts($raw, 6);
        $data = $result['products']
            ->map(fn (Product $product): array => $search->suggestPayload($product, $catalogue))
            ->values()
            ->all();

        return response()->json([
            'data' => $data,
            'query' => Str::limit($raw, 64, ''),
            'suggestion' => $result['suggestion'],
            'fuzzy' => $result['fuzzy'],
        ]);
    }
}
