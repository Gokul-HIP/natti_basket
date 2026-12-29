<?php

namespace App\Livewire\Storefront;

use App\Models\Product;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\LastMinuteAdditionService;
use App\Services\OrderCashbackService;
use App\Services\StorefrontCatalogueService;
use App\Services\SystemSettingService;
use App\Services\WeeklyBasketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Cart extends Component
{
    public string $flashMessage = '';

    public string $flashTone = 'info';

    public ?int $lineDetailProductId = null;

    public ?int $lineDetailPackageId = null;

    public ?int $lineDetailSourceItemId = null;

    public int $lineDetailQuantity = 1;

    public function increase(int $itemId, CartService $carts): void
    {
        $this->adjustQuantity($itemId, 1, $carts);
    }

    public function increaseBasket(int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $line = collect($weeklyBaskets->presentCartLinesForUser($user))->firstWhere('id', $lineId);
        if ($line === null) {
            return;
        }

        try {
            $weeklyBaskets->updateCartBasketQuantity($user, $lineId, ((int) $line['quantity']) + 1);
            $summary = $carts->summarizeForUser($user);
            $this->dispatchCartUpdated($summary);
            $this->flashMessage = '';
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to update basket quantity.';
            $this->flash((string) $message, 'error');
        }
    }

    public function decreaseBasket(int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $line = collect($weeklyBaskets->presentCartLinesForUser($user))->firstWhere('id', $lineId);
        if ($line === null) {
            return;
        }

        $next = ((int) $line['quantity']) - 1;
        if ($next < 1) {
            $this->removeBasket($lineId, $weeklyBaskets, $carts);

            return;
        }

        try {
            $weeklyBaskets->updateCartBasketQuantity($user, $lineId, $next);
            $summary = $carts->summarizeForUser($user);
            $this->dispatchCartUpdated($summary);
            $this->flashMessage = '';
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to update basket quantity.';
            $this->flash((string) $message, 'error');
        }
    }

    public function removeBasket(int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $weeklyBaskets->removeCartBasket($user, $lineId);
        $summary = $carts->summarizeForUser($user);
        $this->dispatchCartUpdated($summary);
        $this->flash('Weekly basket removed from your cart.', 'info');
    }

    public function openLineDetail(int $itemId, CartService $carts, StorefrontCatalogueService $catalogue): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $line = collect($carts->presentLinesForUser($user))->firstWhere('id', $itemId);
        if ($line === null || ! is_numeric($line['product_id'] ?? null)) {
            $this->flash('That basket item is no longer available.', 'error');

            return;
        }

        $detail = $this->buildLineDetailPayload((int) $line['product_id'], $catalogue, $carts);
        if ($detail === null) {
            $this->flash('That product is no longer available.', 'error');

            return;
        }

        $preferredPackageId = is_numeric($line['product_package_id'] ?? null)
            ? (int) $line['product_package_id']
            : null;
        $selected = collect($detail['packs'])
            ->first(static fn (array $pack): bool => (int) $pack['id'] === $preferredPackageId && ($pack['inStock'] ?? false))
            ?? collect($detail['packs'])->firstWhere('inStock', true)
            ?? ($detail['packs'][0] ?? null);

        $this->lineDetailSourceItemId = $itemId;
        $this->lineDetailProductId = (int) $detail['productId'];
        $this->lineDetailPackageId = is_numeric($selected['id'] ?? null) ? (int) $selected['id'] : null;
        $this->lineDetailQuantity = 1;
    }

    public function closeLineDetail(): void
    {
        $this->lineDetailProductId = null;
        $this->lineDetailPackageId = null;
        $this->lineDetailSourceItemId = null;
        $this->lineDetailQuantity = 1;
    }

    public function incrementLineDetailQty(StorefrontCatalogueService $catalogue, CartService $carts): void
    {
        if ($this->lineDetailProductId === null || $this->lineDetailPackageId === null) {
            return;
        }
        $detail = $this->buildLineDetailPayload($this->lineDetailProductId, $catalogue, $carts);
        $pack = collect($detail['packs'] ?? [])->firstWhere('id', $this->lineDetailPackageId);
        $max = (int) ($pack['maxUnits'] ?? 0);
        if ($max > 0 && $this->lineDetailQuantity >= $max) {
            return;
        }
        $this->lineDetailQuantity++;
    }

    public function decrementLineDetailQty(): void
    {
        if ($this->lineDetailQuantity > 1) {
            $this->lineDetailQuantity--;
        }
    }

    public function selectLinePackage(int $packageId, StorefrontCatalogueService $catalogue, CartService $carts): void
    {
        if ($this->lineDetailProductId === null) {
            return;
        }

        $detail = $this->buildLineDetailPayload($this->lineDetailProductId, $catalogue, $carts);
        $pack = collect($detail['packs'] ?? [])->firstWhere('id', $packageId);
        if ($detail === null || $pack === null || ! ($pack['inStock'] ?? false)) {
            return;
        }

        $this->lineDetailPackageId = $packageId;
        $this->lineDetailQuantity = 1;
    }

    public function addProductPackage(
        int $productId,
        int $packageId,
        int $quantity,
        CartService $carts,
        StorefrontCatalogueService $catalogue,
    ): void {
        $this->lineDetailProductId = $productId;
        $this->lineDetailPackageId = $packageId;
        $this->lineDetailQuantity = max(1, $quantity);
        $this->addLinePackage($carts, $catalogue);
    }

    public function addLinePackage(CartService $carts, StorefrontCatalogueService $catalogue): void
    {
        $user = Auth::user();
        if ($user === null || $this->lineDetailProductId === null || $this->lineDetailPackageId === null) {
            return;
        }

        $detail = $this->buildLineDetailPayload($this->lineDetailProductId, $catalogue, $carts);
        $pack = collect($detail['packs'] ?? [])->firstWhere('id', $this->lineDetailPackageId);
        if ($detail === null || $pack === null) {
            $this->flash('That package is currently unavailable.', 'error');

            return;
        }

        if ((int) ($pack['productId'] ?? $detail['productId']) !== $this->lineDetailProductId) {
            $this->flash('That package does not belong to this product.', 'error');

            return;
        }

        if (! ($pack['inStock'] ?? false)) {
            $this->flash('That package is currently unavailable.', 'error');

            return;
        }

        try {
            $carts->add($user, $this->lineDetailProductId, $this->lineDetailPackageId, max(1, $this->lineDetailQuantity));
            $summary = $carts->summarizeForUser($user);
            $this->dispatchCartUpdated($summary);
            $this->closeLineDetail();
            $this->flash('Added to your basket.', 'success');
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to add product.';
            $this->flash((string) $message, 'error');
        }
    }

    public function decrease(int $itemId, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $line = collect($carts->presentLinesForUser($user))->firstWhere('id', $itemId);
        if ($line === null) {
            return;
        }

        $next = ((int) $line['quantity']) - 1;
        if ($next < 1) {
            $this->remove($itemId, $carts);

            return;
        }

        $this->setQuantity($itemId, $next, $carts);
    }

    public function remove(int $itemId, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $carts->remove($user, $itemId);
        $summary = $carts->summarizeForUser($user);
        $this->dispatchCartUpdated($summary);
        $this->flash('Item removed from your basket.', 'info');
    }

    public function claimGift(int $ruleId, CartGiftService $gifts, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        try {
            $gifts->claim($user, $ruleId);
            $summary = $carts->summarizeForUser($user);
            $this->dispatchCartUpdated($summary);
            $this->flash('Gift added to your basket — FREE (₹0).', 'success');
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to claim gift.';
            $this->flash((string) $message, 'error');
        }
    }

    public function addSuggestion(int $productId, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $product = Product::query()
            ->publishable()
            ->with(['packages', 'storeInventories', 'category'])
            ->whereKey($productId)
            ->first();
        if ($product === null) {
            $this->flash('That product is no longer available.', 'error');

            return;
        }

        $package = $product->packages->firstWhere('is_default', true) ?? $product->packages->first();
        if ($package === null) {
            $this->flash('No package is available for that product.', 'error');

            return;
        }

        if ($carts->maxPurchasableUnitsFor($product, $package) < 1) {
            $this->flash('That product is currently out of stock.', 'error');

            return;
        }

        try {
            $carts->add($user, $product->id, $package->id, 1);
            $summary = $carts->summarizeForUser($user);
            $this->dispatchCartUpdated($summary);
            $this->flashMessage = '';
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to add product.';
            $this->flash((string) $message, 'error');
        }
    }

    public function render(
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        CartGiftService $gifts,
        SystemSettingService $settings,
        LastMinuteAdditionService $lastMinuteAdditions,
    ): View {
        $user = Auth::user();
        $products = $catalogue->listProducts()->values()->all();
        $authenticated = $user !== null;
        $summary = $authenticated
            ? $carts->summarizeForUser($user)
            : null;

        $giftPanel = $authenticated
            ? $gifts->presentForUser($user, (int) ($summary['purchasable_subtotal_paise'] ?? 0))
            : [
                'gifts' => [],
                'claims' => [],
                'progress_percent' => 0,
                'message' => '',
                'has_ineligible_claims' => false,
            ];

        $cartProductIds = collect($summary['lines'] ?? [])->pluck('product_id')->all();
        $lastMinute = $lastMinuteAdditions->presentForCart(
            $catalogue,
            $carts,
            $cartProductIds,
        );

        $checkoutBlocked = $authenticated && (
            ($summary['below_minimum'] ?? true)
            || ($summary['has_unavailable'] ?? false)
            || ($giftPanel['has_ineligible_claims'] ?? false)
        );

        $lineDetail = null;
        if ($this->lineDetailProductId !== null) {
            $lineDetail = $this->buildLineDetailPayload($this->lineDetailProductId, $catalogue, $carts);
            if ($lineDetail === null) {
                $this->lineDetailProductId = null;
                $this->lineDetailPackageId = null;
                $this->lineDetailSourceItemId = null;
            } elseif ($this->lineDetailPackageId === null) {
                $fallback = collect($lineDetail['packs'])->firstWhere('inStock', true)
                    ?? ($lineDetail['packs'][0] ?? null);
                $this->lineDetailPackageId = is_numeric($fallback['id'] ?? null) ? (int) $fallback['id'] : null;
            }
        }

        $cashbackHint = $authenticated ? app(OrderCashbackService::class)->minimumHintFor($user) : null;
        $styles = ['tokens', 'base', 'layout', 'components', 'pages', 'shop-pages'];
        if ($cashbackHint !== null) {
            $styles[] = 'cashback';
        }

        return view('storefrontend.pages.cart', [
            'authenticatedCart' => $authenticated,
            'cartSummary' => $summary,
            'lastMinuteProducts' => $lastMinute,
            'lineDetail' => $lineDetail,
            'lineDetailPackageId' => $this->lineDetailPackageId,
            'giftPanel' => $giftPanel,
            'checkoutBlocked' => $checkoutBlocked,
            'minOrderPaise' => $settings->minimumOrderValuePaise(),
            'cashbackHint' => $cashbackHint,
            'flashMessage' => $this->flashMessage,
            'flashTone' => $this->flashTone,
            'catalogueProducts' => $products,
            'catalogueProduct' => null,
            'catalogueNotFound' => false,
            'catalogueCategories' => [],
            'catalogueMeta' => [
                'count' => count($products),
                'page' => 'cart',
                'authenticated' => $authenticated,
            ],
        ])->layout('storefrontend.layouts.app', [
            'title' => 'My Basket — '.brand()->name(),
            'description' => 'Review your farm-fresh basket before checkout.',
            'bodyClass' => 'page-body page-cart',
            'styles' => $styles,
            'pageScript' => 'cart',
            'robots' => null,
        ]);
    }

    private function adjustQuantity(int $itemId, int $delta, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $line = collect($carts->presentLinesForUser($user))->firstWhere('id', $itemId);
        if ($line === null) {
            return;
        }

        $this->setQuantity($itemId, ((int) $line['quantity']) + $delta, $carts);
    }

    private function setQuantity(int $itemId, int $quantity, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        try {
            $carts->updateQuantity($user, $itemId, $quantity);
            $summary = $carts->summarizeForUser($user);
            $this->dispatchCartUpdated($summary);
            $this->flashMessage = '';
        } catch (ValidationException $exception) {
            $summary = $carts->summarizeForUser($user);
            $this->dispatchCartUpdated($summary);
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to update quantity.';
            $this->flash((string) $message, 'info');
        }
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function dispatchCartUpdated(array $summary): void
    {
        $this->dispatch('cart-updated', count: $summary['total_quantity']);
    }

    private function flash(string $message, string $tone): void
    {
        $this->flashMessage = $message;
        $this->flashTone = $tone;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildLineDetailPayload(
        int $productId,
        StorefrontCatalogueService $catalogue,
        CartService $carts,
    ): ?array {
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
            return null;
        }

        $payload = $catalogue->toDetailPayload($product);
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
            $pack['productId'] = $product->id;
            $pack['maxUnits'] = $maxUnits;
            $pack['inStock'] = $maxUnits >= 1;
            $packs[] = $pack;
        }

        if ($packs === []) {
            return null;
        }

        $payload['packs'] = $packs;
        $payload['productId'] = $product->id;

        return $payload;
    }
}
