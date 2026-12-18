<?php

namespace App\Services;

use App\Enums\OrderItemLineType;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * "You May Also Like" selection for the storefront product page.
 *
 * Rule-based and bounded: it reads only the signed-in customer's own paid-and-placed order lines,
 * ranks purchasable products by category affinity (purchased categories first, then the current
 * product's category and sibling categories), and prefers products the customer has not bought yet.
 * Guests and customers without history fall back to the current product's category family.
 */
class StorefrontRecommendationService
{
    public const LIMIT = 4;

    /** Maximum rows loaded per candidate query so the work stays bounded on large catalogues. */
    private const POOL_SIZE = 24;

    public function __construct(
        private readonly StorefrontCatalogueService $catalogue,
        private readonly CartService $carts,
    ) {}

    /**
     * @return list<array<string, mixed>> storefront card payloads (deal-aware)
     */
    public function relatedFor(Product $current, ?User $customer = null, int $limit = self::LIMIT): array
    {
        $limit = max(1, $limit);
        $purchases = $this->purchaseProfile($customer);
        $purchasedProductIds = array_keys($purchases['products']);

        $currentCategoryId = $current->category_id !== null ? (int) $current->category_id : null;
        $affinity = $this->categoryAffinity($purchases['categories'], $currentCategoryId);

        $selected = collect();
        $seen = [(int) $current->id => true];

        $this->fillFrom(
            $selected,
            $seen,
            $this->candidateQuery($current)
                ->when($purchasedProductIds !== [], fn (Builder $query) => $query->whereNotIn('products.id', $purchasedProductIds))
                ->when($affinity['category_ids'] !== [], fn (Builder $query) => $query->whereIn('products.category_id', $affinity['category_ids']))
                ->limit(self::POOL_SIZE)
                ->get(),
            $affinity,
            $limit,
        );

        if ($selected->count() < $limit) {
            $this->fillFrom(
                $selected,
                $seen,
                $this->candidateQuery($current)
                    ->when($purchasedProductIds !== [], fn (Builder $query) => $query->whereNotIn('products.id', $purchasedProductIds))
                    ->whereNotIn('products.id', array_keys($seen))
                    ->limit(self::POOL_SIZE)
                    ->get(),
                $affinity,
                $limit,
            );
        }

        return $this->catalogue->toCardPayloads($selected->take($limit));
    }

    /**
     * The customer's own purchased products and categories (never another customer's history).
     *
     * @return array{products: array<int, int>, categories: array<int, int>} order counts keyed by product / category id
     */
    private function purchaseProfile(?User $customer): array
    {
        $profileId = $customer?->customerProfile?->id;
        if ($profileId === null) {
            return ['products' => [], 'categories' => []];
        }

        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.customer_profile_id', $profileId)
            ->whereIn('orders.order_status', [
                OrderStatus::Placed->value,
                OrderStatus::Confirmed->value,
                OrderStatus::Packing->value,
                OrderStatus::ReadyForDispatch->value,
                OrderStatus::Completed->value,
            ])
            ->whereIn('order_items.line_type', [
                OrderItemLineType::ProductPackage->value,
                OrderItemLineType::LegacyProduct->value,
            ])
            ->groupBy('order_items.product_id', 'products.category_id')
            ->selectRaw('order_items.product_id as product_id, products.category_id as category_id, COUNT(DISTINCT orders.id) as order_count')
            ->limit(200)
            ->get();

        $products = [];
        $categories = [];
        foreach ($rows as $row) {
            $orderCount = (int) $row->order_count;
            $products[(int) $row->product_id] = $orderCount;
            if ($row->category_id !== null) {
                $categories[(int) $row->category_id] = ($categories[(int) $row->category_id] ?? 0) + $orderCount;
            }
        }

        return ['products' => $products, 'categories' => $categories];
    }

    /**
     * Category ids worth looking in, with a weight per id: purchased categories (by order count),
     * the current product's category, then sibling categories under the same parent.
     *
     * @param  array<int, int>  $purchasedCategories
     * @return array{category_ids: list<int>, weights: array<int, int>}
     */
    private function categoryAffinity(array $purchasedCategories, ?int $currentCategoryId): array
    {
        $weights = [];
        foreach ($purchasedCategories as $categoryId => $orderCount) {
            $weights[$categoryId] = 100 + min(50, $orderCount * 10);
        }

        if ($currentCategoryId !== null) {
            $weights[$currentCategoryId] = max($weights[$currentCategoryId] ?? 0, 60);
        }

        $anchorIds = array_keys($weights);
        if ($anchorIds !== []) {
            $parentIds = Category::query()
                ->whereIn('id', $anchorIds)
                ->whereNotNull('parent_id')
                ->pluck('parent_id')
                ->unique()
                ->all();

            if ($parentIds !== []) {
                $siblings = Category::query()
                    ->active()
                    ->whereIn('parent_id', $parentIds)
                    ->pluck('id');

                foreach ($siblings as $siblingId) {
                    $weights[(int) $siblingId] ??= 30;
                }
            }
        }

        return [
            'category_ids' => array_map('intval', array_keys($weights)),
            'weights' => $weights,
        ];
    }

    /**
     * @return Builder<Product>
     */
    private function candidateQuery(Product $current): Builder
    {
        return Product::query()
            ->publishable()
            ->where('products.id', '!=', $current->id)
            ->with(['category:id,name,slug,is_active', 'primaryImage', 'images', 'packages', 'storeInventories'])
            ->orderByDesc('products.is_featured')
            ->orderBy('products.id');
    }

    /**
     * @param  Collection<int, Product>  $selected
     * @param  array<int, bool>  $seen
     * @param  Collection<int, Product>  $candidates
     * @param  array{category_ids: list<int>, weights: array<int, int>}  $affinity
     */
    private function fillFrom(Collection $selected, array &$seen, Collection $candidates, array $affinity, int $limit): void
    {
        $eligible = $candidates
            ->reject(fn (Product $product): bool => isset($seen[(int) $product->id]))
            ->filter(fn (Product $product): bool => $this->isPurchasable($product))
            ->sortByDesc(fn (Product $product): int => ($affinity['weights'][(int) $product->category_id] ?? 0) + ($product->is_featured ? 10 : 0))
            ->values();

        foreach ($eligible as $product) {
            if ($selected->count() >= $limit) {
                return;
            }

            $selected->push($product);
            $seen[(int) $product->id] = true;
        }
    }

    private function isPurchasable(Product $product): bool
    {
        $package = $product->packages->firstWhere('is_default', true) ?? $product->packages->first();

        return $package !== null && $this->carts->maxPurchasableUnitsFor($product, $package) >= 1;
    }
}
