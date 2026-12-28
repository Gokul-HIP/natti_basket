<?php

namespace App\Services;

use App\Models\Category;
use App\Models\DealCampaignProduct;
use App\Models\Product;
use App\Models\ProductNutritionFact;
use App\Models\Recipe;
use App\Support\QuantityScale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StorefrontCatalogueService
{
    public const FALLBACK_IMAGE = '/storefront/assets/images/hero-basket.jpg';

    public const ALLOWED_SORTS = [
        'featured',
        'name_asc',
        'name_desc',
        'price_asc',
        'price_desc',
        'discount_desc',
    ];

    public function __construct(
        private readonly CatalogueMediaService $media,
        private readonly DealCampaignService $deals,
    ) {}

    /**
     * Root categories for the Shop by Category accordion.
     * Main cards count active children; child cards count publishable products.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function categoryCards(?int $limit = null): Collection
    {
        return Category::query()
            ->active()
            ->whereNull('parent_id')
            ->withCount([
                'children as active_children_count' => static function (Builder $query): void {
                    $query->active();
                },
                'products as publishable_products_count' => static function (Builder $query): void {
                    $query->publishable();
                },
            ])
            ->with([
                'children' => static function ($query): void {
                    $query->active()
                        ->withCount([
                            'products as publishable_products_count' => static function (Builder $inner): void {
                                $inner->publishable();
                            },
                        ])
                        ->orderBy('display_order')
                        ->orderBy('id');
                },
            ])
            ->orderByDesc('is_featured')
            ->orderBy('display_order')
            ->orderBy('id')
            ->when($limit !== null, static function (Builder $query) use ($limit): void {
                $query->limit($limit);
            })
            ->get()
            ->map(function (Category $category): array {
                $childCount = (int) $category->active_children_count;
                $children = $category->children
                    ->map(fn (Category $child): array => $this->categoryCardPayload(
                        $child,
                        (int) $child->publishable_products_count,
                        'product',
                        'products',
                    ))
                    ->values()
                    ->all();

                $payload = $this->categoryCardPayload(
                    $category,
                    $childCount,
                    'sub-category',
                    'sub-categories',
                );
                $payload['children'] = $children;
                $payload['productCount'] = (int) $category->publishable_products_count;
                $payload['expandable'] = $children !== [];

                return $payload;
            })
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryCardPayload(
        Category $category,
        int $count,
        string $singular,
        string $plural,
    ): array {
        return [
            'id' => $category->id,
            'slug' => $category->slug,
            'name' => $category->name,
            'description' => $category->description,
            'count' => $count,
            'countLabel' => $count.' '.($count === 1 ? $singular : $plural),
            'img' => $this->publicImageUrl($category->image_path) ?? self::FALLBACK_IMAGE,
            'href' => '/#products?category='.urlencode($category->slug),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function listProducts(
        ?string $filter = 'all',
        ?string $categorySlug = null,
        ?string $search = null,
        string $sort = 'featured',
    ): Collection {
        $sort = in_array($sort, self::ALLOWED_SORTS, true) ? $sort : 'featured';
        $filter = $filter !== null && $filter !== '' ? $filter : 'all';
        $search = $this->normalizeSearch($search);

        $query = Product::query()
            ->publishable()
            ->with(['category:id,name,slug,is_active', 'primaryImage', 'images', 'packages', 'storeInventories']);

        $this->applyCategoryFilter($query, $categorySlug, $filter);
        $this->applyNamedFilter($query, $filter);
        $this->applySearch($query, $search);
        $this->applySort($query, $sort);

        $products = $query->get();
        $liveDeals = $this->deals->liveDealsForProducts($products);

        return $products
            ->map(fn (Product $product): array => $this->toCardPayload($product, $liveDeals))
            ->values();
    }

    /**
     * Server-side filtered, sorted, paginated card payloads with constant query count.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int, last_page: int, from: int, to: int}}
     */
    public function paginateProducts(
        ?string $filter = 'all',
        ?string $categorySlug = null,
        ?string $search = null,
        string $sort = 'featured',
        bool $inStockOnly = false,
        int $page = 1,
        int $perPage = 12,
    ): array {
        $sort = in_array($sort, self::ALLOWED_SORTS, true) ? $sort : 'featured';
        $filter = $filter !== null && $filter !== '' ? $filter : 'all';
        $search = $this->normalizeSearch($search);
        $page = max(1, $page);
        $perPage = max(1, min(48, $perPage));

        $query = Product::query()
            ->publishable()
            ->with(['category:id,name,slug,is_active', 'primaryImage', 'images', 'packages', 'storeInventories']);

        $this->applyCategoryFilter($query, $categorySlug, $filter);
        $this->applyNamedFilter($query, $filter);
        $this->applySearch($query, $search);
        if ($inStockOnly) {
            $query->whereRaw($this->inStockSqlExpression());
        }
        $this->applySort($query, $sort);

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $items = collect($paginator->items())->values();
        $suggestion = null;
        $fuzzyOnly = false;

        if ($search !== null && $search !== '' && $paginator->total() < 3) {
            $excludeIds = $items->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $fuzzy = app(StorefrontSearchService::class)->fuzzyMatchIds($search, $excludeIds, max(1, $perPage - $items->count()));
            if ($fuzzy['ids'] !== []) {
                $fuzzyQuery = Product::query()
                    ->publishable()
                    ->with(['category:id,name,slug,is_active', 'primaryImage', 'images', 'packages', 'storeInventories'])
                    ->whereIn('id', $fuzzy['ids']);
                $this->applyCategoryFilter($fuzzyQuery, $categorySlug, $filter);
                $this->applyNamedFilter($fuzzyQuery, $filter);
                if ($inStockOnly) {
                    $fuzzyQuery->whereRaw($this->inStockSqlExpression());
                }
                $fuzzyMap = $fuzzyQuery->get()->keyBy('id');
                $orderedFuzzy = collect($fuzzy['ids'])
                    ->map(static fn (int $id) => $fuzzyMap->get($id))
                    ->filter()
                    ->values();
                if ($orderedFuzzy->isNotEmpty()) {
                    $fuzzyOnly = $items->isEmpty();
                    $suggestion = $fuzzy['suggestion'];
                    $items = $items->concat($orderedFuzzy)->values();
                }
            }
        }

        $liveDeals = $this->deals->liveDealsForProducts($items);

        $total = $fuzzyOnly ? $items->count() : max($paginator->total(), $items->count());
        $currentPage = $paginator->currentPage();
        $from = $total > 0 ? (($currentPage - 1) * $paginator->perPage()) + 1 : 0;
        $to = $total > 0 ? $from + $items->count() - 1 : 0;

        return [
            'data' => $items
                ->map(fn (Product $product): array => $this->toCardPayload($product, $liveDeals))
                ->all(),
            'meta' => [
                'page' => $currentPage,
                'per_page' => $paginator->perPage(),
                'total' => $total,
                'last_page' => max(1, $paginator->lastPage()),
                'from' => $from,
                'to' => $to,
                'suggestion' => $fuzzyOnly ? $suggestion : null,
                'fuzzy' => $fuzzyOnly,
            ],
        ];
    }

    /**
     * Card payloads for already-loaded products with one shared live-deal lookup.
     *
     * @param  iterable<Product>  $products
     * @return list<array<string, mixed>>
     */
    public function toCardPayloads(iterable $products): array
    {
        $loaded = collect($products)->values();
        $liveDeals = $this->deals->liveDealsForProducts($loaded);

        return $loaded
            ->map(fn (Product $product): array => $this->toCardPayload($product, $liveDeals))
            ->all();
    }

    public function findPublishable(string $identifier): ?Product
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        $query = Product::query()
            ->publishable()
            ->with([
                'category:id,name,slug,is_active',
                'primaryImage',
                'images',
                'activeHighlights',
                'packages',
                'storeInventories',
                'publishedRecipes.products' => static function ($query): void {
                    $query->publishable()->with('primaryImage');
                },
                'nutritionFacts',
            ]);

        if (ctype_digit($identifier)) {
            return $query->whereKey((int) $identifier)->first();
        }

        return $query->where('slug', $identifier)->first();
    }

    /**
     * @param  array<int, DealCampaignProduct>|null  $liveDeals  Pre-resolved live deals keyed by product id; null resolves for this product only.
     * @return array<string, mixed>
     */
    public function toCardPayload(Product $product, ?array $liveDeals = null): array
    {
        $liveDeals ??= $this->deals->liveDealsForProducts([$product]);
        $dealRow = $liveDeals[(int) $product->id] ?? null;
        $availableMilli = $this->availableStockMilliForProduct($product);
        $packs = $this->packagePayloads($product, $dealRow, $availableMilli);
        $hasConfiguredPackages = $product->relationLoaded('packages')
            ? $product->packages->isNotEmpty()
            : $product->packages()->exists();

        $defaultPack = collect($packs)->first(static fn (array $p): bool => ($p['isDefault'] ?? false) && ($p['inStock'] ?? false))
            ?? collect($packs)->firstWhere('inStock', true)
            ?? collect($packs)->firstWhere('isDefault', true)
            ?? ($packs[0] ?? null);
        $anyInStock = collect($packs)->contains(static fn (array $p): bool => (bool) ($p['inStock'] ?? false));
        $sellingRupees = $hasConfiguredPackages && $defaultPack !== null
            ? (int) $defaultPack['price']
            : $this->paiseToRupees($product->selling_price_paise);
        $actualRupees = $hasConfiguredPackages && $defaultPack !== null
            ? (int) ($defaultPack['mrp'] ?? $defaultPack['price'])
            : $this->paiseToRupees($product->actual_price_paise);
        $sellingPaise = $hasConfiguredPackages && $defaultPack !== null
            ? (int) $defaultPack['selling_price_paise']
            : $product->selling_price_paise;
        $actualPaise = $hasConfiguredPackages && $defaultPack !== null
            ? (int) $defaultPack['actual_price_paise']
            : $product->actual_price_paise;
        $unitLabel = $hasConfiguredPackages && $defaultPack !== null
            ? (string) $defaultPack['label']
            : $this->unitLabel($product);
        $unit = $hasConfiguredPackages && isset($defaultPack['unit'])
            ? (string) $defaultPack['unit']
            : ($product->unit_of_measure?->value ?? 'kg');

        $primaryPath = $product->primaryImage?->path
            ?? $product->images->first()?->path;

        $groups = $this->filterGroupsFor($product);
        $isDeal = $hasConfiguredPackages && $defaultPack !== null && (bool) ($defaultPack['isDeal'] ?? false);
        $availableSizes = $hasConfiguredPackages
            ? collect($packs)->pluck('label')->filter()->values()->all()
            : [];

        return [
            'id' => $product->slug,
            'productId' => $product->id,
            'slug' => $product->slug,
            'name' => $product->name,
            'meta' => trim($product->category?->name.' • '.$unitLabel, ' •'),
            'price' => $sellingRupees,
            'mrp' => $actualRupees > $sellingRupees ? $actualRupees : null,
            'unit' => $unit,
            'unitLabel' => $unitLabel,
            'availableSizes' => $availableSizes,
            'availableSizesLabel' => $availableSizes === []
                ? null
                : 'Available: '.implode(', ', $availableSizes),
            'isDeal' => $isDeal,
            'isOffer' => $isDeal || $actualRupees > $sellingRupees,
            'discountPercent' => $actualRupees > $sellingRupees && $actualRupees > 0
                ? (int) round((1 - ($sellingRupees / $actualRupees)) * 100)
                : 0,
            'inStock' => $anyInStock,
            'tag' => $isDeal
                ? 'Deal of the Day'
                : ($product->is_featured ? 'Featured' : ($product->discountPercentage() > 0 ? $product->discountPercentage().'% Off' : 'Farm Fresh')),
            'img' => $this->publicImageUrl($primaryPath) ?? self::FALLBACK_IMAGE,
            'group' => $groups,
            'categorySlug' => $product->category?->slug,
            'categoryName' => $product->category?->name,
            'farm' => $product->category?->name ?? 'Local farms',
            'blurb' => $product->short_description ?: Str::limit(strip_tags((string) $product->description), 160),
            'description' => (string) ($product->description ?: $product->short_description),
            'shelfLife' => filled($product->shelf_life) ? (string) $product->shelf_life : null,
            'images' => $product->images
                ->map(fn ($image): string => $this->publicImageUrl($image->path) ?? self::FALLBACK_IMAGE)
                ->unique()
                ->values()
                ->all(),
            'packs' => $packs,
            'defaultPackId' => $defaultPack['id'] ?? null,
            'variantsSupported' => $hasConfiguredPackages,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
        ];
    }

    /**
     * When a live Deal of the Day applies, a pack's `price` is the deal price and `mrp` the regular
     * package selling price (strike-through); `selling_price_paise` is always the price charged.
     *
     * @return list<array{id: int|string, label: string, price: int, mrp: ?int, selling_price_paise: int, actual_price_paise: int, isDefault: bool, isDeal: bool, regular_selling_price_paise: int}>
     */
    private function packagePayloads(Product $product, ?DealCampaignProduct $dealRow = null, ?int $availableMilli = null): array
    {
        $availableMilli ??= $this->availableStockMilliForProduct($product);
        $packages = $product->relationLoaded('packages')
            ? $product->packages
            : $product->packages()->orderBy('display_order')->orderBy('id')->get();

        if ($packages->isNotEmpty()) {
            return $packages
                ->map(function ($package) use ($product, $dealRow, $availableMilli): array {
                    $deal = $this->deals->packageDealPrice($product, $package, $dealRow);
                    $regularRupees = (int) round($package->selling_price_paise / 100);
                    $unitMilli = max(1, QuantityScale::fromDb((string) $package->quantity));
                    $maxUnits = intdiv(max(0, $availableMilli), $unitMilli);

                    if ($deal !== null) {
                        $selling = (int) round($deal['deal_unit_paise'] / 100);
                        $actual = $regularRupees;
                        $chargedPaise = $deal['deal_unit_paise'];
                    } else {
                        $selling = $regularRupees;
                        $actual = (int) round($package->actual_price_paise / 100);
                        $chargedPaise = (int) $package->selling_price_paise;
                    }

                    return [
                        'id' => $package->id,
                        'label' => $package->label(),
                        'unit' => $package->unit_of_measure?->value ?? 'kg',
                        'price' => $selling,
                        'mrp' => $actual > $selling ? $actual : null,
                        'selling_price_paise' => $chargedPaise,
                        'regular_selling_price_paise' => (int) $package->selling_price_paise,
                        'actual_price_paise' => $package->actual_price_paise,
                        'isDefault' => (bool) $package->is_default,
                        'isDeal' => $deal !== null,
                        'maxUnits' => $maxUnits,
                        'inStock' => $maxUnits >= 1,
                    ];
                })
                ->values()
                ->all();
        }

        $sellingRupees = $this->paiseToRupees($product->selling_price_paise);
        $actualRupees = $this->paiseToRupees($product->actual_price_paise);
        $unitLabel = $this->unitLabel($product);
        $legacyUnitMilli = max(1, QuantityScale::fromDb((string) $product->unit_quantity));
        $legacyMaxUnits = intdiv(max(0, $availableMilli), $legacyUnitMilli);

        return [[
            'id' => 'legacy',
            'label' => $unitLabel,
            'unit' => $product->unit_of_measure?->value ?? 'kg',
            'price' => $sellingRupees,
            'mrp' => $actualRupees > $sellingRupees ? $actualRupees : null,
            'selling_price_paise' => $product->selling_price_paise,
            'regular_selling_price_paise' => $product->selling_price_paise,
            'actual_price_paise' => $product->actual_price_paise,
            'isDefault' => true,
            'isDeal' => false,
            'maxUnits' => $legacyMaxUnits,
            'inStock' => $legacyMaxUnits >= 1,
        ]];
    }

    private function availableStockMilliForProduct(Product $product): int
    {
        $inventories = $product->relationLoaded('storeInventories')
            ? $product->storeInventories
            : $product->storeInventories()->get();

        $total = 0;
        foreach ($inventories as $inventory) {
            if (! $inventory->is_active) {
                continue;
            }
            $total += $inventory->availableMilli();
        }

        return $total;
    }

    private function inStockSqlExpression(): string
    {
        return 'EXISTS (SELECT 1 FROM store_inventories si WHERE si.product_id = products.id AND si.is_active = 1 AND (si.quantity_on_hand - si.reserved_quantity) > 0)';
    }

    /**
     * @return array<string, mixed>
     */
    public function toDetailPayload(Product $product): array
    {
        $card = $this->toCardPayload($product);
        $card['highlights'] = $product->activeHighlights
            ->sortBy([['display_order', 'asc'], ['id', 'asc']])
            ->take(6)
            ->map(fn ($highlight): array => [
                'title' => (string) $highlight->title,
                'description' => (string) ($highlight->description ?? ''),
                'body' => (string) ($highlight->description ?? ''),
                'icon_url' => $highlight->icon_path
                    ? $this->publicImageUrl((string) $highlight->icon_path)
                    : null,
            ])
            ->values()
            ->all();
        $card['recipes'] = $this->recipesPayload($product);
        $card['nutrition'] = $this->nutritionPayload($product);

        return $card;
    }

    /**
     * Published recipes linked to this product via product_recipe.
     *
     * @return list<array{id: string, name: string, description: string, image: ?string, image_source: ?string, prepMinutes: ?int, cookMinutes: ?int, servings: ?int, difficulty: string, ingredients: list<array{quantity: string, item: string}>, steps: list<string>}>
     */
    private function recipesPayload(Product $product): array
    {
        $recipes = $product->relationLoaded('publishedRecipes')
            ? $product->publishedRecipes
            : $product->publishedRecipes()
                ->with(['products' => static fn ($q) => $q->publishable()->with('primaryImage')])
                ->get();

        $currentProductImage = $product->primaryImage?->path
            ? $this->publicImageUrl((string) $product->primaryImage->path)
            : null;

        return $recipes
            ->map(function (Recipe $recipe) use ($product, $currentProductImage): array {
                $ingredients = $this->normalizeRecipeList($recipe->ingredients);
                $steps = $this->normalizeRecipeSteps($recipe->preparation_steps);

                $image = null;
                $imageSource = null;

                // a) Recipe's own thumbnail
                if ($recipe->thumbnail_path) {
                    $image = $this->publicImageUrl((string) $recipe->thumbnail_path);
                    $imageSource = 'recipe';
                } elseif ($currentProductImage !== null) {
                    // b) Current product's primary image
                    $image = $currentProductImage;
                    $imageSource = 'product';
                } else {
                    // c) First other active, publishable linked product's primary image
                    $linkedProducts = $recipe->relationLoaded('products')
                        ? $recipe->products
                        : $recipe->products()->publishable()->with('primaryImage')->get();

                    foreach ($linkedProducts as $linked) {
                        if ($linked->id === $product->id || ! $linked->is_active) {
                            continue;
                        }
                        if ($linked->primaryImage?->path) {
                            $image = $this->publicImageUrl((string) $linked->primaryImage->path);
                            $imageSource = 'product';
                            break;
                        }
                    }
                }

                return [
                    'id' => (string) ($recipe->slug ?: $recipe->id),
                    'name' => (string) $recipe->title,
                    'description' => (string) ($recipe->short_description ?? ''),
                    'image' => $image,
                    'image_source' => $imageSource,
                    'prepMinutes' => $recipe->prep_time_minutes,
                    'cookMinutes' => $recipe->cook_time_minutes,
                    'servings' => $recipe->servings,
                    'difficulty' => $recipe->difficulty?->label() ?? 'Easy',
                    'ingredients' => $ingredients,
                    'steps' => $steps,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{quantity: string, item: string}>
     */
    private function normalizeRecipeList(mixed $raw): array
    {
        $lines = is_array($raw)
            ? $raw
            : preg_split('/\r\n|\r|\n/', (string) ($raw ?? ''));

        $items = [];
        foreach ($lines as $entry) {
            if (is_array($entry)) {
                $qty = trim((string) ($entry['quantity'] ?? ''));
                $unit = trim((string) ($entry['unit'] ?? ''));
                $item = trim((string) ($entry['item'] ?? $entry['name'] ?? ''));
                $fullQty = trim($qty.' '.$unit);
                if ($fullQty !== '' || $item !== '') {
                    $items[] = ['quantity' => $fullQty, 'item' => $item];
                }
            } else {
                $text = trim((string) $entry);
                if ($text !== '') {
                    $items[] = ['quantity' => '', 'item' => $text];
                }
            }
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    private function normalizeRecipeSteps(mixed $raw): array
    {
        $lines = is_array($raw)
            ? $raw
            : preg_split('/\r\n|\r|\n/', (string) ($raw ?? ''));

        $steps = [];
        foreach ($lines as $entry) {
            $text = is_array($entry)
                ? trim((string) ($entry['step'] ?? $entry['text'] ?? $entry['instruction'] ?? ''))
                : trim((string) $entry);
            $text = preg_replace('/^\d+[\.\)]\s*/', '', $text) ?? $text;
            if ($text !== '') {
                $steps[] = $text;
            }
        }

        return $steps;
    }

    /**
     * Customer-facing nutrition facts (only when product-level nutrition_approved is true).
     *
     * @return array{basis: string, items: list<array{label: string, value: string}>}|null
     */
    private function nutritionPayload(Product $product): ?array
    {
        $facts = $product->approvedNutritionFacts();

        if ($facts->isEmpty()) {
            return null;
        }

        $items = $facts
            ->filter(static fn (ProductNutritionFact $fact): bool => $fact->value !== null && trim((string) $fact->value) !== '')
            ->map(function (ProductNutritionFact $fact): array {
                $num = (string) $fact->value;
                if (is_numeric($num)) {
                    $formatted = rtrim(rtrim(number_format((float) $num, 2, '.', ''), '0'), '.');
                } else {
                    $formatted = trim($num);
                }

                $unit = trim((string) ($fact->unit ?? $fact->nutrition_type?->unit() ?? ''));

                return [
                    'label' => $fact->nutrition_type?->label() ?? 'Nutrient',
                    'value' => trim($formatted.' '.$unit),
                ];
            })
            ->values()
            ->all();

        if ($items === []) {
            return null;
        }

        return [
            'basis' => $product->nutrition_serving_basis?->label() ?? 'Per 100 g',
            'items' => $items,
        ];
    }

    /**
     * Customer-facing agronomist verification for a product, or null.
     *
     * Source of truth is the Phase 9 product-level workflow: the current verification must be
     * approved by an admin and its agronomist must still be active. Only persisted, approved
     * profile fields are exposed; empty fields are omitted rather than replaced with filler.
     *
     * @return array{name: string, qualification: ?string, credentials: ?string, message: ?string, photo: ?string, verifiedOn: ?string}|null
     */
    public function agronomistPayload(Product $product): ?array
    {
        $verification = $product->qualifiedAgronomistVerification();
        $agronomist = $verification?->agronomist;

        if ($verification === null || $agronomist === null) {
            return null;
        }

        return [
            'name' => (string) $agronomist->name,
            'qualification' => filled($agronomist->qualification) ? (string) $agronomist->qualification : null,
            'credentials' => filled($agronomist->credentials) ? (string) $agronomist->credentials : null,
            'message' => filled($agronomist->short_bio) ? (string) $agronomist->short_bio : null,
            'photo' => $agronomist->photoUrlFor('storefront.catalogue.media'),
            'verifiedOn' => $verification->verified_at?->format('d M Y'),
        ];
    }

    public function publicImageUrl(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return route('storefront.catalogue.media', ['path' => $path], false);
    }

    private function paiseToRupees(int $paise): int
    {
        return (int) round($paise / 100);
    }

    private function unitLabel(Product $product): string
    {
        $qty = rtrim(rtrim(number_format((float) $product->unit_quantity, 3, '.', ''), '0'), '.');
        $unit = $product->unit_of_measure?->shortLabel() ?? '';

        return trim($qty.' '.$unit);
    }

    /**
     * @return list<string>
     */
    private function filterGroupsFor(Product $product): array
    {
        $groups = [];

        if ($product->is_featured) {
            $groups[] = 'naati';
        }

        if ($product->selling_price_paise < 5000) {
            $groups[] = 'under50';
        }

        $categorySlug = Str::lower((string) $product->category?->slug);
        $categoryName = Str::lower((string) $product->category?->name);

        if (
            str_contains($categorySlug, 'leaf')
            || str_contains($categoryName, 'leaf')
            || str_contains($categoryName, 'green')
        ) {
            $groups[] = 'leafy';
        }

        if ($product->category?->slug) {
            $groups[] = 'category:'.$product->category->slug;
        }

        return array_values(array_unique($groups));
    }

    private function applyCategoryFilter(Builder $query, ?string $categorySlug, string $filter): void
    {
        $slug = $categorySlug;

        if (($slug === null || $slug === '') && str_starts_with($filter, 'category:')) {
            $slug = substr($filter, strlen('category:'));
        }

        if ($slug === null || $slug === '' || $slug === 'all') {
            return;
        }

        $category = Category::query()->active()->where('slug', $slug)->first();

        if ($category === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('products.category_id', $category->descendantIdsIncludingSelf());
    }

    private function applyNamedFilter(Builder $query, string $filter): void
    {
        if (in_array($filter, ['all', ''], true) || str_starts_with($filter, 'category:')) {
            return;
        }

        match ($filter) {
            'naati' => $query->where('products.is_featured', true),
            'under50' => $query->where('products.selling_price_paise', '<', 5000),
            'offers' => $query->where(function (Builder $inner): void {
                $inner->whereColumn('products.actual_price_paise', '>', 'products.selling_price_paise')
                    ->orWhereExists(function ($sub): void {
                        $sub->select(DB::raw(1))
                            ->from('deal_campaign_products as dcp')
                            ->join('deal_campaigns as dc', 'dc.id', '=', 'dcp.deal_campaign_id')
                            ->whereColumn('dcp.product_id', 'products.id')
                            ->where('dc.is_active', true)
                            ->where('dc.starts_at', '<=', now())
                            ->where('dc.ends_at', '>=', now());
                    });
            }),
            'leafy' => $query->whereHas('category', static function (Builder $category): void {
                $category->where(function (Builder $inner): void {
                    $inner->where('categories.slug', 'like', '%leaf%')
                        ->orWhere('categories.name', 'like', '%leaf%')
                        ->orWhere('categories.name', 'like', '%green%');
                });
            }),
            default => $query->whereRaw('1 = 0'),
        };
    }

    private function applySearch(Builder $query, ?string $search): void
    {
        if ($search === null || $search === '') {
            return;
        }

        $escaped = addcslashes($search, '\\%_');
        $like = '%'.$escaped.'%';

        $query->where(function (Builder $inner) use ($like): void {
            $inner->where('products.name', 'like', $like)
                ->orWhere('products.name_kn', 'like', $like)
                ->orWhere('products.short_description', 'like', $like)
                ->orWhere('products.sku', 'like', $like);
        });
    }

    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'name_asc' => $query->orderBy('products.name')->orderBy('products.id'),
            'name_desc' => $query->orderByDesc('products.name')->orderBy('products.id'),
            'price_asc' => $query->orderBy('products.selling_price_paise')->orderBy('products.id'),
            'price_desc' => $query->orderByDesc('products.selling_price_paise')->orderBy('products.id'),
            'discount_desc' => $query->orderByRaw('CASE WHEN products.actual_price_paise > products.selling_price_paise AND products.actual_price_paise > 0 THEN ((products.actual_price_paise - products.selling_price_paise) * 1.0 / products.actual_price_paise) ELSE 0 END DESC')
                ->orderBy('products.name')
                ->orderBy('products.id'),
            default => $query->orderByRaw('CASE WHEN '.$this->inStockSqlExpression().' THEN 0 ELSE 1 END ASC')
                ->orderByDesc('products.is_featured')
                ->orderBy('products.name')
                ->orderBy('products.id'),
        };
    }

    /**
     * @return list<int>
     */
    private function normalizeSearch(?string $search): ?string
    {
        if ($search === null) {
            return null;
        }

        $search = trim(Str::limit($search, 80, ''));

        return $search === '' ? null : $search;
    }
}
