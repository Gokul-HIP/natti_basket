<?php

namespace App\Livewire\Admin\PartnerWorkspace;

use App\Enums\DeliveryFailureReason;
use App\Models\DeliveryPartner;
use App\Models\Order;
use App\Services\OrderDeliveryService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class DeliveryShow extends Component
{
    public ?DeliveryPartner $partner = null;

    public string $delivery;

    public ?Order $order = null;

    public string $failureReason = 'customer_unavailable';

    public string $notes = '';

    public function mount(string $delivery): void
    {
        $partner = auth()->user()?->deliveryPartnerProfile;

        if ($partner !== null) {
            Gate::authorize('accessWorkspace', $partner);
        } else {
            Gate::authorize('viewWorkspace', DeliveryPartner::class);
        }

        $this->partner = $partner;
        $this->delivery = $delivery;

        $orderQuery = Order::query()->with(['assignedStore', 'items', 'deliveryHistories']);
        $found = is_numeric($delivery)
            ? $orderQuery->find((int) $delivery)
            : $orderQuery->where('order_code', $delivery)->first();

        if ($partner !== null) {
            if ($found !== null && (int) $found->assigned_delivery_partner_id !== (int) $partner->id) {
                abort(403);
            }

            if ($found === null && (is_numeric($delivery) || str_starts_with(strtoupper($delivery), 'NB-ORD-'))) {
                abort(403);
            }
        } elseif ($found === null && (is_numeric($delivery) || str_starts_with(strtoupper($delivery), 'NB-ORD-'))) {
            abort(404);
        }

        $this->order = $found;
    }

    public function dispatchOrder(OrderDeliveryService $service): void
    {
        $order = $this->authorizeAssignedOrder();
        $service->dispatchOrder(auth()->user(), $order);
        $this->order = $order->fresh();
        $this->dispatch('naati-toast', type: 'info', title: 'Order Dispatched', message: 'Order dispatched.');
    }

    public function markDelivered(OrderDeliveryService $service): void
    {
        $order = $this->authorizeAssignedOrder();
        $service->markDelivered(auth()->user(), $order, $this->notes ?: null);
        $this->notes = '';
        $this->order = $order->fresh();
        $this->dispatch('naati-toast', type: 'success', title: 'Order Delivered', message: 'Order marked delivered.');
    }

    public function markDeliveryFailed(OrderDeliveryService $service): void
    {
        $order = $this->authorizeAssignedOrder();
        $service->markDeliveryFailed(auth()->user(), $order, DeliveryFailureReason::from($this->failureReason), $this->notes ?: null);
        $this->notes = '';
        $this->order = $order->fresh();
        $this->dispatch('naati-toast', type: 'warning', title: 'Delivery Failed', message: 'Delivery failure recorded.');
    }

    public function reattemptDelivery(OrderDeliveryService $service): void
    {
        $order = $this->authorizeAssignedOrder();
        $service->reattemptDelivery(auth()->user(), $order, $this->notes ?: null);
        $this->notes = '';
        $this->order = $order->fresh();
        $this->dispatch('naati-toast', type: 'info', title: 'Delivery Reattempt', message: 'Delivery reattempt started.');
    }

    public function initiateReturnToStore(OrderDeliveryService $service): void
    {
        $order = $this->authorizeAssignedOrder();
        $service->initiateReturnToStore(auth()->user(), $order, $this->notes ?: null);
        $this->notes = '';
        $this->order = $order->fresh();
        $this->dispatch('naati-toast', type: 'warning', title: 'Return Initiated', message: 'Return to store initiated.');
    }

    public function render(): View
    {
        return view('livewire.admin.partner-workspace.delivery-show', [
            'partner' => $this->partner?->fresh(['user']),
            'deliveryReference' => $this->delivery,
            'order' => $this->order?->fresh(['assignedStore', 'items', 'deliveryHistories']),
            'failureReasons' => DeliveryFailureReason::options(),
        ])->layout('layouts.admin', [
            'title' => 'Delivery Details',
            'breadcrumbs' => [
                ['label' => 'Partner Workspace', 'url' => route('admin.partner.dashboard')],
                ['label' => 'Deliveries', 'url' => route('admin.partner.deliveries')],
                ['label' => $this->order?->order_code ?? 'Details'],
            ],
        ]);
    }

    private function authorizeAssignedOrder(): Order
    {
        $order = $this->order?->fresh();
        if ($order === null) {
            abort(403);
        }

        $partner = auth()->user()?->deliveryPartnerProfile;
        if ($partner !== null && (int) $order->assigned_delivery_partner_id !== (int) $partner->id) {
            abort(403);
        }

        if ($partner === null) {
            Gate::authorize('update', $order);
        }

        return $order;
    }
}
