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

        $orderQuery = Order::query()->with(['customerProfile.user', 'assignedStore', 'items', 'deliveryHistories']);
        $found = is_numeric($delivery)
            ? $orderQuery->find((int) $delivery)
            : $orderQuery->where('order_code', $delivery)->first();

        if ($found !== null) {
            if ($partner !== null && (int) $found->assigned_delivery_partner_id !== (int) $partner->id) {
                abort(403);
            }
            $this->order = $found;
        }
    }

    public function dispatchOrder(OrderDeliveryService $service): void
    {
        abort_unless($this->order !== null, 404);
        $service->dispatchOrder(auth()->user(), $this->order->fresh());
        session()->flash('status', 'Order dispatched.');
        $this->order->refresh();
    }

    public function markDelivered(OrderDeliveryService $service): void
    {
        abort_unless($this->order !== null, 404);
        $service->markDelivered(auth()->user(), $this->order->fresh(), $this->notes ?: null);
        $this->notes = '';
        session()->flash('status', 'Order marked delivered.');
        $this->order->refresh();
    }

    public function markDeliveryFailed(OrderDeliveryService $service): void
    {
        abort_unless($this->order !== null, 404);
        $service->markDeliveryFailed(auth()->user(), $this->order->fresh(), DeliveryFailureReason::from($this->failureReason), $this->notes ?: null);
        $this->notes = '';
        session()->flash('status', 'Delivery failure recorded.');
        $this->order->refresh();
    }

    public function reattemptDelivery(OrderDeliveryService $service): void
    {
        abort_unless($this->order !== null, 404);
        $service->reattemptDelivery(auth()->user(), $this->order->fresh(), $this->notes ?: null);
        $this->notes = '';
        session()->flash('status', 'Delivery reattempt started.');
        $this->order->refresh();
    }

    public function initiateReturnToStore(OrderDeliveryService $service): void
    {
        abort_unless($this->order !== null, 404);
        $service->initiateReturnToStore(auth()->user(), $this->order->fresh(), $this->notes ?: null);
        $this->notes = '';
        session()->flash('status', 'Return to store initiated.');
        $this->order->refresh();
    }

    public function render(): View
    {
        return view('livewire.admin.partner-workspace.delivery-show', [
            'partner' => $this->partner?->fresh(['user']),
            'deliveryReference' => $this->delivery,
            'order' => $this->order?->fresh(['customerProfile.user', 'assignedStore', 'items', 'deliveryHistories']),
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
}
