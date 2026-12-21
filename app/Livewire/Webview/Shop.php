<?php

namespace App\Livewire\Webview;

use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Models\Category;
use App\Models\Product;
use App\Services\CartService;
use App\Services\StorefrontCartPromotionService;
use App\Services\StorefrontCatalogueService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class Shop extends Component
{
    use InteractsWithWebview;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * @var array<int, int>
     */
    public array $selectedPacks = [];

    #[On('webview-search-updated')]
    public function updateSearchFromHeader(string $query = ''): void
    {
        $this->search = mb_substr(trim($query), 0, 80);
    }

    public function updatedSearch(string $value): void
    {
        $this->search = mb_substr(trim($value), 0, 80);
    }

    public function selectPack(int $productId, int $packageId): void
    {
        if ($productId > 0 && $packageId > 0) {
            $this->selectedPacks[$productId] = $packageId;
        }
    }

    public function increasePackage(int $productId, int $packageId, CartService $carts): void
    {
        $user = $this->webviewUser();

        try {
            $carts->add($user, $productId, $packageId, 1);
            $this->selectedPacks[$productId] = $packageId;
            $summary = $carts->summarizeForUser($user);
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to add this item.';
            $this->dispatch('webview-toast', message: (string) $message);
        }
    }

    public function decreasePackage(int $productId, int $packageId, CartService $carts): void
    {
        $user = $this->webviewUser();

        $line = collect($carts->presentLinesForUser($user))
            ->first(static fn (array $row): bool => (int) ($row['product_id'] ?? 0) === $productId
                && (int) ($row['product_package_id'] ?? 0) === $packageId);

        if ($line === null) {
            return;
        }

        $nextQty = ((int) $line['quantity']) - 1;

        try {
            if ($nextQty < 1) {
                $carts->remove($user, (int) $line['id']);
            } else {
                $carts->updateQuantity($user, (int) $line['id'], $nextQty);
            }
            $summary = $carts->summarizeForUser($user);
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to update quantity.';
            $this->dispatch('webview-toast', message: (string) $message);
        }
    }

    public function render(
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
    ): View {
        $user = $this->webviewUser();
        $totals = $this->computeWebviewTotals($user, $carts, $promotions);

        $qtyByPackageId = [];
        foreach ($totals['summary']['lines'] ?? [] as $line) {
            $pkgId = $line['product_package_id'] ?? null;
            if (is_numeric($pkgId)) {
                $qtyByPackageId[(int) $pkgId] = (int) ($line['quantity'] ?? 0);
            }
        }

        $cards = $catalogue->listProducts(
            filter: 'all',
            categorySlug: null,
            search: $this->search,
            sort: 'featured',
        );

        $productIds = $cards->pluck('productId')->filter()->map(static fn ($id): int => (int) $id)->values()->all();
        $models = $productIds === []
            ? collect()
            : Product::query()
                ->publishable()
                ->whereIn('id', $productIds)
                ->with(['packages', 'storeInventories', 'category', 'primaryImage'])
                ->get()
                ->keyBy('id');

        $fallbackImg = asset('webview/images/hero-basket.jpg');

        $enrichedCards = $cards->map(function (array $card) use ($models, $carts, $qtyByPackageId, $catalogue, $fallbackImg): ?array {
            $productId = (int) ($card['productId'] ?? 0);
            /** @var ?Product $product */
            $product = $models->get($productId);

            if ($product === null) {
                return null;
            }

            $packs = [];
            foreach ($card['packs'] ?? [] as $pack) {
                if (! is_numeric($pack['id'] ?? null)) {
                    continue;
                }

                $packageId = (int) $pack['id'];
                $packageModel = $product->packages->firstWhere('id', $packageId);
                if ($packageModel === null) {
                    continue;
                }

                $maxUnits = $carts->maxPurchasableUnitsFor($product, $packageModel);
                $pack['id'] = $packageId;
                $pack['maxUnits'] = $maxUnits;
                $pack['inStock'] = $maxUnits >= 1;
                $pack['qty'] = $qtyByPackageId[$packageId] ?? 0;
                $pack['priceFormatted'] = self::formatPaise((int) $pack['selling_price_paise']);
                $mrpPaise = ((int) $pack['actual_price_paise'] > (int) $pack['selling_price_paise'])
                    ? (int) $pack['actual_price_paise']
                    : (((bool) ($pack['isDeal'] ?? false) && (int) $pack['regular_selling_price_paise'] > (int) $pack['selling_price_paise'])
                        ? (int) $pack['regular_selling_price_paise']
                        : null);
                $pack['mrpFormatted'] = $mrpPaise !== null ? self::formatPaise($mrpPaise) : null;
                $packs[] = $pack;
            }

            $selectedPackId = $this->selectedPacks[$productId] ?? null;
            $selectedPack = $selectedPackId !== null
                ? collect($packs)->firstWhere('id', $selectedPackId)
                : null;

            $selectedPack ??= collect($packs)->first(static fn (array $p): bool => ($p['qty'] ?? 0) > 0)
                ?? collect($packs)->first(static fn (array $p): bool => ($p['isDefault'] ?? false) && ($p['inStock'] ?? false))
                ?? collect($packs)->firstWhere('inStock', true)
                ?? collect($packs)->firstWhere('isDefault', true)
                ?? ($packs[0] ?? null);

            $primaryPath = $product->primaryImage?->path;
            $realImage = $catalogue->publicImageUrl($primaryPath);

            $card['img'] = $realImage ?? $fallbackImg;
            $card['packs'] = $packs;
            $card['selectedPack'] = $selectedPack;
            $card['inStock'] = $selectedPack !== null && (bool) ($selectedPack['inStock'] ?? false);

            return $card;
        })->filter()->values();

        $categoryOrder = Category::query()
            ->active()
            ->orderByDesc('is_featured')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get(['id', 'name', 'slug']);

        $groupedBySlug = $enrichedCards->groupBy(static fn (array $card): string => (string) ($card['categorySlug'] ?? 'other'));
        $sections = [];

        foreach ($categoryOrder as $cat) {
            $items = $groupedBySlug->pull($cat->slug);
            if ($items !== null && $items->isNotEmpty()) {
                $sections[] = [
                    'slug' => $cat->slug,
                    'name' => $cat->name,
                    'items' => $items->values()->all(),
                ];
            }
        }

        foreach ($groupedBySlug as $slug => $items) {
            if ($items->isNotEmpty()) {
                $first = $items->first();
                $sections[] = [
                    'slug' => (string) $slug,
                    'name' => (string) ($first['categoryName'] ?? 'Fresh Produce'),
                    'items' => $items->values()->all(),
                ];
            }
        }

        return view('webview.pages.shop', [
            'sections' => $sections,
            'totals' => $totals,
            'search' => $this->search,
        ])->layout('webview.layouts.app', [
            'title' => brand()->name().' — Fresh vegetables',
            'bodyClass' => 'page-home',
            'styles' => [],
            'showSearch' => true,
            'searchQuery' => $this->search,
            'showFooter' => false,
            'cartCount' => $totals['total_quantity'],
        ]);
    }
}
