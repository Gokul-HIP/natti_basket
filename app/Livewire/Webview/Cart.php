<?php

namespace App\Livewire\Webview;

use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\LastMinuteAdditionService;
use App\Services\OrderCashbackService;
use App\Services\StorefrontCartPromotionService;
use App\Services\StorefrontCatalogueService;
use App\Services\WeeklyBasketService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Cart extends Component
{
    use InteractsWithWebview;

    public string $flashMessage = '';

    public string $flashTone = 'info';

    public function increase(int $itemId, CartService $carts): void
    {
        $user = $this->webviewUser();
        $line = collect($carts->presentLinesForUser($user))->firstWhere('id', $itemId);

        if ($line === null) {
            return;
        }

        $this->setQuantity($itemId, ((int) $line['quantity']) + 1, $carts);
    }

    public function decrease(int $itemId, CartService $carts): void
    {
        $user = $this->webviewUser();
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
        $user = $this->webviewUser();
        $carts->remove($user, $itemId);
        $summary = $carts->summarizeForUser($user);
        $this->dispatch('cart-updated', count: $summary['total_quantity']);
        $this->flash('Item removed from your basket.', 'info');
    }

    public function increaseBasket(int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts): void
    {
        $user = $this->webviewUser();
        $line = collect($weeklyBaskets->presentCartLinesForUser($user))->firstWhere('id', $lineId);

        if ($line === null) {
            return;
        }

        try {
            $weeklyBaskets->updateCartBasketQuantity($user, $lineId, ((int) $line['quantity']) + 1);
            $summary = $carts->summarizeForUser($user);
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
            $this->flashMessage = '';
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to update basket quantity.';
            $this->flash((string) $message, 'error');
        }
    }

    public function decreaseBasket(int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts): void
    {
        $user = $this->webviewUser();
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
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
            $this->flashMessage = '';
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to update basket quantity.';
            $this->flash((string) $message, 'error');
        }
    }

    public function removeBasket(int $lineId, WeeklyBasketService $weeklyBaskets, CartService $carts): void
    {
        $user = $this->webviewUser();
        $weeklyBaskets->removeCartBasket($user, $lineId);
        $summary = $carts->summarizeForUser($user);
        $this->dispatch('cart-updated', count: $summary['total_quantity']);
        $this->flash('Weekly basket removed from your cart.', 'info');
    }

    public function claimGift(int $ruleId, CartGiftService $gifts): void
    {
        $user = $this->webviewUser();

        try {
            $gifts->claim($user, $ruleId);
            $this->flash('Gift added to your basket — FREE (₹0).', 'success');
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to claim free gift.';
            $this->flash((string) $message, 'error');
        }
    }

    public function addSuggestion(int $productId, int $packageId, CartService $carts): void
    {
        $user = $this->webviewUser();

        try {
            $carts->add($user, $productId, $packageId, 1);
            $summary = $carts->summarizeForUser($user);
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
            $this->flash('Added to your basket.', 'success');
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to add this item.';
            $this->flash((string) $message, 'error');
        }
    }

    public function render(
        StorefrontCatalogueService $catalogue,
        CartService $carts,
        StorefrontCartPromotionService $promotions,
        CartGiftService $gifts,
        LastMinuteAdditionService $lastMinute,
    ): View {
        $user = $this->webviewUser();
        $totals = $this->computeWebviewTotals($user, $carts, $promotions);
        $summary = $totals['summary'];

        $giftPresentation = $gifts->presentForUser($user, (int) $summary['purchasable_subtotal_paise']);
        $excludeProductIds = collect($summary['lines'] ?? [])
            ->pluck('product_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $suggestions = $totals['has_lines']
            ? $lastMinute->presentForCart($catalogue, $carts, $excludeProductIds)
            : [];

        $checkoutBlocked = ! $totals['has_lines']
            || $totals['below_minimum']
            || (bool) ($summary['has_unavailable'] ?? false)
            || (bool) ($giftPresentation['has_ineligible_claims'] ?? false);

        $cashbackHint = $totals['has_lines']
            ? app(OrderCashbackService::class)->minimumHintFor($user, (int) $totals['merchandise_net_paise'])
            : null;

        return view('webview.pages.cart', [
            'totals' => $totals,
            'summary' => $summary,
            'gifts' => $giftPresentation,
            'suggestions' => $suggestions,
            'checkoutBlocked' => $checkoutBlocked,
            'cashbackHint' => $cashbackHint,
        ])->layout('webview.layouts.app', [
            'title' => 'My Basket — '.brand()->name(),
            'bodyClass' => 'page-cart',
            'styles' => $cashbackHint !== null ? ['pages', 'shop-pages', 'cashback'] : ['pages', 'shop-pages'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $totals['total_quantity'],
        ]);
    }

    private function setQuantity(int $itemId, int $quantity, CartService $carts): void
    {
        $user = $this->webviewUser();

        try {
            $carts->updateQuantity($user, $itemId, $quantity);
            $summary = $carts->summarizeForUser($user);
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
            $this->flashMessage = '';
        } catch (ValidationException $exception) {
            $summary = $carts->summarizeForUser($user);
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to update quantity.';
            $this->flash((string) $message, 'info');
        }
    }

    private function flash(string $message, string $tone): void
    {
        $this->flashMessage = $message;
        $this->flashTone = $tone;
        $this->dispatch('webview-toast', message: $message);
    }
}
