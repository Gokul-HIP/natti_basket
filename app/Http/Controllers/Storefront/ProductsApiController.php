<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\StorefrontCatalogueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductsApiController extends Controller
{
    public function __invoke(Request $request, StorefrontCatalogueService $catalogue): JsonResponse
    {
        $filter = trim((string) $request->query('filter', 'all'));
        $allowedFilters = ['all', 'naati', 'under50', 'leafy', 'offers'];
        if (! in_array($filter, $allowedFilters, true)) {
            $filter = 'all';
        }
        if ($request->boolean('offers') && $filter === 'all') {
            $filter = 'offers';
        }

        $category = trim((string) $request->query('category', ''));
        $search = trim((string) $request->query('q', ''));
        $sort = trim((string) $request->query('sort', 'featured'));
        $inStock = $request->boolean('in_stock');
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(48, (int) $request->query('per_page', 12)));

        $result = $catalogue->paginateProducts(
            filter: $filter,
            categorySlug: $category !== '' ? $category : null,
            search: $search,
            sort: $sort,
            inStockOnly: $inStock,
            page: $page,
            perPage: $perPage,
        );

        return response()->json($result);
    }
}
