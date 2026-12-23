<?php

namespace App\Livewire\Storefront;

use App\Enums\DeliverySlot;
use App\Models\Order;
use App\Services\CashbackSettings;
use App\Services\ReferralService;
use App\Services\StorefrontCatalogueService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class OrderConfirmation extends Component
{
    public string $orderCode = '';

    public function mount(): void
    {
        $user = Auth::user();

        if ($user === null || $user->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.order-confirmation')]), navigate: false);

            return;
        }

        $profileId = $user->customerProfile->id;
        $sessionCode = trim((string) session()->get('storefront.confirmed_order_code', ''));
        $queryCode = trim((string) request()->query('order', ''));

        if ($sessionCode !== '') {
            $this->orderCode = $sessionCode;
        } elseif ($queryCode !== '') {
            // Preserve direct legacy ?order= links when visited explicitly.
            $this->orderCode = $queryCode;
        } else {
            $latest = Order::query()
                ->where('customer_profile_id', $profileId)
                ->latest('id')
                ->value('order_code');

            if ($latest === null) {
                $this->redirect(route('storefront.orders'), navigate: false);

                return;
            }

            $this->orderCode = (string) $latest;
        }
    }

    public function viewOrder(): void
    {
        if ($this->orderCode !== '') {
            session()->put('storefront.open_order_code', $this->orderCode);
        }

        $this->redirect(route('storefront.orders'), navigate: false);
    }

    public function render(StorefrontCatalogueService $catalogue): View
    {
        $user = Auth::user();
        $profileId = $user?->customerProfile?->id;
        $order = null;

        if ($profileId !== null && $this->orderCode !== '') {
            $order = Order::query()
                ->with(['items.product.images', 'invoice', 'payments'])
                ->where('order_code', $this->orderCode)
                ->where('customer_profile_id', $profileId)
                ->first();

            if ($order === null) {
                abort(404);
            }
        }

        $slotLabel = null;
        if ($order !== null && filled($order->delivery_slot)) {
            $slotLabel = DeliverySlot::tryFrom((string) $order->delivery_slot)?->label() ?? (string) $order->delivery_slot;
        }

        $cashbackPopupPaise = $order !== null && CashbackSettings::enabled()
            ? (int) $order->items->sum('cashback_paise')
            : 0;
        $styles = ['tokens', 'base', 'layout', 'components', 'pages', 'checkout-pages'];
        if ($cashbackPopupPaise > 0) {
            $styles[] = 'cashback';
        }

        $referralNotice = $order !== null ? app(ReferralService::class)->confirmationNoticeFor($user) : null;
        if ($referralNotice !== null) {
            $styles[] = 'referral';
        }

        return view('storefrontend.pages.order-confirmation', [
            'referralNotice' => $referralNotice,
            'order' => $order,
            'slotLabel' => $slotLabel,
            'catalogue' => $catalogue,
            'cashbackPopupPaise' => $cashbackPopupPaise,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Order Confirmation — '.brand()->name(),
            'description' => 'Your '.brand()->name().' order confirmation.',
            'bodyClass' => 'page-body page-confirmation',
            'styles' => $styles,
            'pageScript' => $cashbackPopupPaise > 0 ? 'cashback-popup' : null,
            'robots' => 'noindex',
        ]);
    }
}
