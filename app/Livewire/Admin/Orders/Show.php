<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\DeliveryFailureReason;
use App\Enums\OrderPaymentMethod;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Services\AssignmentEligibilityService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderReturnService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Component;

class Show extends Component
{
    public Order $order;

    public string $paymentMethod = 'upi';

    public string $paymentSimulate = 'paid';

    public ?string $selectedStoreId = null;

    public ?string $selectedPartnerId = null;

    public string $cancelReason = '';

    public string $failureReason = 'customer_unavailable';

    public string $deliveryNotes = '';

    public string $refundAmountRupees = '';

    public string $refundReason = '';

    public string $reconcileNotes = '';

    /** @var array<int, string> */
    public array $receiveQuantities = [];

    /** @var array<int, string> */
    public array $inspectSellableQuantities = [];

    /** @var array<int, string> */
    public array $inspectDamagedQuantities = [];

    public string $returnNotes = '';

    public function mount(Order $order): void
    {
        Gate::authorize('view', $order);
        $this->syncOrderState($order);
    }

    public function processSandboxPayment(OrderPaymentService $paymentService): void
    {
        $method = OrderPaymentMethod::from($this->paymentMethod);
        $paymentService->processPayment(
            auth()->user(),
            $this->order->fresh(),
            $method,
            'ui-pay-'.Str::uuid()->toString(),
            ['simulate' => $this->paymentSimulate],
        );
        session()->flash('status', 'Sandbox payment processed.');
        $this->syncOrderState($this->order);
    }

    public function reconcilePayment(int $paymentId, string $resolution, OrderPaymentService $paymentService): void
    {
        $payment = OrderPayment::query()->where('order_id', $this->order->id)->findOrFail($paymentId);
        $paymentService->reconcilePaymentMismatch(auth()->user(), $payment, $resolution, $this->reconcileNotes ?: 'Reconciled via admin UI');
        $this->reconcileNotes = '';
        session()->flash('status', 'Payment mismatch reconciled.');
        $this->syncOrderState($this->order);
    }

    public function assignStore(OrderFulfillmentService $fulfillmentService, bool $auto = false): void
    {
        $store = (! $auto && $this->selectedStoreId) ? LocalStore::query()->findOrFail((int) $this->selectedStoreId) : null;
        $updated = $fulfillmentService->assignStore(auth()->user(), $this->order->fresh(), $store, $auto ? 'Automatic store assignment' : 'Manual store assignment');
        session()->flash('status', "Store assigned: {$updated->assignedStore?->name}.");
        $this->syncOrderState($updated);
    }

    public function assignPartner(OrderDeliveryService $deliveryService, bool $auto = false): void
    {
        $partner = (! $auto && $this->selectedPartnerId) ? DeliveryPartner::query()->findOrFail((int) $this->selectedPartnerId) : null;
        $updated = $deliveryService->assignPartner(auth()->user(), $this->order->fresh(), $partner, $auto ? 'Automatic partner assignment' : 'Manual partner assignment');
        $partnerName = $updated->assignedDeliveryPartner?->user?->name ?? 'Assigned partner';
        session()->flash('status', "Delivery partner assigned: {$partnerName}.");
        $this->syncOrderState($updated);
    }

    public function confirmOrder(OrderFulfillmentService $fulfillmentService): void
    {
        $fulfillmentService->confirmOrder(auth()->user(), $this->order->fresh());
        session()->flash('status', 'Order confirmed and inventory reserved.');
        $this->order->refresh();
    }

    public function startPacking(OrderFulfillmentService $fulfillmentService): void
    {
        $fulfillmentService->startPacking(auth()->user(), $this->order->fresh());
        session()->flash('status', 'Order moved to packing.');
        $this->order->refresh();
    }

    public function markReadyForDispatch(OrderFulfillmentService $fulfillmentService): void
    {
        $fulfillmentService->markReadyForDispatch(auth()->user(), $this->order->fresh());
        session()->flash('status', 'Order marked ready for dispatch.');
        $this->order->refresh();
    }

    public function dispatchOrder(OrderDeliveryService $deliveryService): void
    {
        $deliveryService->dispatchOrder(auth()->user(), $this->order->fresh());
        session()->flash('status', 'Order dispatched and inventory deducted.');
        $this->order->refresh();
    }

    public function markDelivered(OrderDeliveryService $deliveryService): void
    {
        $deliveryService->markDelivered(auth()->user(), $this->order->fresh(), $this->deliveryNotes ?: null);
        $this->deliveryNotes = '';
        session()->flash('status', 'Order marked delivered and completed.');
        $this->order->refresh();
    }

    public function markDeliveryFailed(OrderDeliveryService $deliveryService): void
    {
        $deliveryService->markDeliveryFailed(
            auth()->user(),
            $this->order->fresh(),
            DeliveryFailureReason::from($this->failureReason),
            $this->deliveryNotes ?: null,
        );
        $this->deliveryNotes = '';
        session()->flash('status', 'Delivery failure recorded.');
        $this->order->refresh();
    }

    public function reattemptDelivery(OrderDeliveryService $deliveryService): void
    {
        $deliveryService->reattemptDelivery(auth()->user(), $this->order->fresh(), $this->deliveryNotes ?: null);
        $this->deliveryNotes = '';
        session()->flash('status', 'Delivery reattempt started.');
        $this->order->refresh();
    }

    public function initiateReturnToStore(OrderDeliveryService $deliveryService): void
    {
        $deliveryService->initiateReturnToStore(auth()->user(), $this->order->fresh(), $this->deliveryNotes ?: null);
        $this->deliveryNotes = '';
        session()->flash('status', 'Return-to-store case initiated.');
        $this->order->refresh();
    }

    public function receiveReturnBatch(OrderReturnService $returnService): void
    {
        $lines = [];
        foreach ($this->receiveQuantities as $orderItemId => $qty) {
            if (is_numeric($qty) && (float) $qty > 0) {
                $lines[] = ['order_item_id' => (int) $orderItemId, 'received_quantity' => (string) $qty];
            }
        }
        $returnService->receiveReturn(auth()->user(), $this->order->fresh(), $lines, 'ui-rec-'.Str::uuid()->toString(), $this->returnNotes ?: null);
        $this->receiveQuantities = [];
        $this->returnNotes = '';
        session()->flash('status', 'Return receipt batch recorded.');
        $this->order->refresh();
    }

    public function inspectReturnBatch(OrderReturnService $returnService): void
    {
        $orderReturn = $this->order->fresh('orderReturn.items')->orderReturn;
        if ($orderReturn === null) {
            return;
        }
        $lines = [];
        foreach ($orderReturn->items as $item) {
            $sellable = $this->inspectSellableQuantities[$item->order_item_id] ?? '0';
            $damaged = $this->inspectDamagedQuantities[$item->order_item_id] ?? '0';
            if ((float) $sellable > 0 || (float) $damaged > 0) {
                $lines[] = [
                    'order_item_id' => $item->order_item_id,
                    'sellable_quantity' => (string) $sellable,
                    'damaged_quantity' => (string) $damaged,
                ];
            }
        }
        $returnService->inspectReturn(auth()->user(), $this->order->fresh(), $lines, 'ui-insp-'.Str::uuid()->toString(), $this->returnNotes ?: null);
        $this->inspectSellableQuantities = [];
        $this->inspectDamagedQuantities = [];
        $this->returnNotes = '';
        session()->flash('status', 'Return inspection recorded.');
        $this->order->refresh();
    }

    public function cancelOrder(OrderFulfillmentService $fulfillmentService): void
    {
        $fulfillmentService->cancelOrder(auth()->user(), $this->order->fresh(), $this->cancelReason);
        $this->cancelReason = '';
        session()->flash('status', 'Order cancelled.');
        $this->order->refresh();
    }

    public function requestRefund(OrderRefundService $refundService): void
    {
        $amountPaise = (int) round(((float) ($this->refundAmountRupees ?: 0)) * 100);
        $refundService->requestRefund(
            auth()->user(),
            $this->order->fresh(),
            $amountPaise,
            $this->refundReason,
            'manual',
            'ui-ref-'.Str::uuid()->toString(),
        );
        $this->refundAmountRupees = '';
        $this->refundReason = '';
        session()->flash('status', 'Refund request submitted.');
        $this->order->refresh();
    }

    public function approveRefund(int $refundId, OrderRefundService $refundService): void
    {
        $refund = OrderRefund::query()->where('order_id', $this->order->id)->findOrFail($refundId);
        $refundService->approveAndProcessRefund(auth()->user(), $refund);
        session()->flash('status', 'Refund approved and processed.');
        $this->order->refresh();
    }

    public function render(AssignmentEligibilityService $eligibility): View
    {
        $order = $this->order->fresh([
            'customerProfile.user',
            'serviceArea.area.city',
            'assignedStore',
            'assignedDeliveryPartner.user',
            'items.product',
            'payments.events',
            'refunds.events',
            'statusHistories.actor',
            'assignmentHistories.previousStore',
            'assignmentHistories.newStore',
            'assignmentHistories.previousPartner.user',
            'assignmentHistories.newPartner.user',
            'deliveryHistories.deliveryPartner.user',
            'reservationEvents.product',
            'orderReturn.items.orderItem',
            'orderReturn.operations.actor',
        ]);

        $stores = LocalStore::query()->where('is_active', true)->orderBy('name')->get();
        $partners = collect();
        if ($order->assignedStore !== null && $order->serviceArea !== null) {
            $partners = $eligibility->eligiblePartnersForStore($order->assignedStore, $order->serviceArea)
                ->merge($eligibility->eligibleIndependentPartnersForAutoAssign($order->serviceArea));
        } elseif ($order->serviceArea !== null) {
            $partners = $eligibility->eligibleIndependentPartnersForAutoAssign($order->serviceArea);
        }

        if ($order->assignedDeliveryPartner !== null && ! $partners->contains('id', $order->assignedDeliveryPartner->id)) {
            $partners->push($order->assignedDeliveryPartner);
        }
        $partners = $partners->unique('id')->values();

        return view('livewire.admin.orders.show', [
            'order' => $order,
            'stores' => $stores,
            'partners' => $partners,
            'paymentMethods' => OrderPaymentMethod::options(),
            'failureReasons' => DeliveryFailureReason::options(),
        ])->layout('layouts.admin', [
            'title' => "Order {$order->order_code}",
            'breadcrumbs' => [
                ['label' => 'Orders', 'url' => route('admin.orders.index')],
                ['label' => $order->order_code],
            ],
        ]);
    }

    private function syncOrderState(Order $order): void
    {
        $fresh = $order->fresh(['assignedStore', 'assignedDeliveryPartner.user']);
        $this->order = $fresh ?? $order;
        $this->selectedStoreId = $this->order->assigned_store_id ? (string) $this->order->assigned_store_id : null;
        $this->selectedPartnerId = $this->order->assigned_delivery_partner_id ? (string) $this->order->assigned_delivery_partner_id : null;
    }
}
