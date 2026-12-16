<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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
    ];

    public function __construct(
        private readonly CatalogueMediaService $media,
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
            ->with(['category:id,name,slug,is_active', 'primaryImage', 'images', 'packages']);

        $this->applyCategoryFilter($query, $categorySlug, $filter);
        $this->applyNamedFilter($query, $filter);
        $this->applySearch($query, $search);
        $this->applySort($query, $sort);

        return $query
            ->get()
            ->map(fn (Product $product): array => $this->toCardPayload($product))
            ->values();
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
            ]);

        if (ctype_digit($identifier)) {
            return $query->whereKey((int) $identifier)->first();
        }

        return $query->where('slug', $identifier)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function toCardPayload(Product $product): array
    {
        $packs = $this->packagePayloads($product);
        $hasConfiguredPackages = $product->relationLoaded('packages')
            ? $product->packages->isNotEmpty()
            : $product->packages()->exists();

        $defaultPack = collect($packs)->firstWhere('isDefault', true) ?? ($packs[0] ?? null);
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
            'tag' => $product->is_featured ? 'Featured' : ($product->discountPercentage() > 0 ? $product->discountPercentage().'% Off' : 'Farm Fresh'),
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
     * @return list<array{id: int|string, label: string, price: int, mrp: ?int, selling_price_paise: int, actual_price_paise: int, isDefault: bool}>
     */
    private function packagePayloads(Product $product): array
    {
        $packages = $product->relationLoaded('packages')
            ? $product->packages
            : $product->packages()->orderBy('display_order')->orderBy('id')->get();

        if ($packages->isNotEmpty()) {
            return $packages
                ->map(function ($package): array {
                    $selling = (int) round($package->selling_price_paise / 100);
                    $actual = (int) round($package->actual_price_paise / 100);

                    return [
                        'id' => $package->id,
                        'label' => $package->label(),
                        'unit' => $package->unit_of_measure?->value ?? 'kg',
                        'price' => $selling,
                        'mrp' => $actual > $selling ? $actual : null,
                        'selling_price_paise' => $package->selling_price_paise,
                        'actual_price_paise' => $package->actual_price_paise,
                        'isDefault' => (bool) $package->is_default,
                    ];
                })
                ->values()
                ->all();
        }

        $sellingRupees = $this->paiseToRupees($product->selling_price_paise);
        $actualRupees = $this->paiseToRupees($product->actual_price_paise);
        $unitLabel = $this->unitLabel($product);

        return [[
            'id' => 'legacy',
            'label' => $unitLabel,
            'unit' => $product->unit_of_measure?->value ?? 'kg',
            'price' => $sellingRupees,
            'mrp' => $actualRupees > $sellingRupees ? $actualRupees : null,
            'selling_price_paise' => $product->selling_price_paise,
            'actual_price_paise' => $product->actual_price_paise,
            'isDefault' => true,
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDetailPayload(Product $product): array
    {
        $card = $this->toCardPayload($product);
        $card['highlights'] = $product->activeHighlights
            ->map(fn ($highlight): array => [
                'title' => $highlight->title,
                'body' => (string) ($highlight->description ?? ''),
            ])
            ->values()
            ->all();

        return $card;
    }

    public function publicImageUrl(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return route('storefront.catalogue.media', ['path' => $path]);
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

        $like = '%'.$search.'%';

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
            default => $query->orderByDesc('products.is_featured')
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
