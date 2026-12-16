<?php

namespace App\Livewire\Storefront;

use App\Enums\DeliverySlot;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class OrderConfirmation extends Component
{
    public string $orderCode = '';

    public function mount(): void
    {
        $this->orderCode = trim((string) request()->query('order', ''));
        $user = Auth::user();

        if ($user === null || $user->customerProfile === null) {
            $target = $this->orderCode !== ''
                ? route('storefront.order-confirmation', ['order' => $this->orderCode])
                : route('storefront.order-confirmation');
            $this->redirect(route('login', ['redirect' => $target]), navigate: false);
        }
    }

    public function render(): View
    {
        $user = Auth::user();
        $profileId = $user?->customerProfile?->id;
        $order = null;

        if ($profileId !== null && $this->orderCode !== '') {
            $order = Order::query()
                ->with(['items', 'invoice'])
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

        return view('storefrontend.pages.order-confirmation', [
            'order' => $order,
            'slotLabel' => $slotLabel,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Order Confirmation — '.brand()->name(),
            'description' => 'Your '.brand()->name().' order confirmation.',
            'bodyClass' => 'page-body page-confirmation',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'checkout-pages',
            ],
            'robots' => 'noindex',
        ]);
    }
}
