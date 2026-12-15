<?php

namespace App\Livewire\Storefront;

use App\Models\Product;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\LastMinuteAdditionService;
use App\Services\StorefrontCatalogueService;
use App\Services\SystemSettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Cart extends Component
{
    public string $flashMessage = '';

    public string $flashTone = 'info';

    public function increase(int $itemId, CartService $carts): void
    {
        $this->adjustQuantity($itemId, 1, $carts);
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

        return view('storefrontend.pages.cart', [
            'authenticatedCart' => $authenticated,
            'cartSummary' => $summary,
            'lastMinuteProducts' => $lastMinute,
            'giftPanel' => $giftPanel,
            'checkoutBlocked' => $checkoutBlocked,
            'minOrderPaise' => $settings->minimumOrderValuePaise(),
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
            'title' => 'My Basket — Naati Basket',
            'description' => 'Review your farm-fresh basket before checkout.',
            'bodyClass' => 'page-body page-cart',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'shop-pages',
            ],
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
}
