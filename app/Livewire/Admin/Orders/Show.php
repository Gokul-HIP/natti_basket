<?php

namespace App\Livewire\Admin\Orders;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\DeliveryFailureReason;
use App\Enums\OrderPaymentMethod;
use App\Enums\RefundDestination;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderAdminAdjustment;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\OrderStatusNote;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Services\AssignmentEligibilityService;
use App\Services\OrderAdminDiscountAdjustmentService;
use App\Services\OrderCashbackService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderReturnService;
use App\Services\ReferralService;
use App\Services\SubscriptionOrderItemService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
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

    public string $refundDestination = 'original_method';

    /**
     * Stable per form so a double-submitted refund request replays instead of duplicating.
     */
    #[Locked]
    public string $refundRequestKey = '';

    public string $adjustmentAmountRupees = '';

    public string $adjustmentReason = '';

    public string $voidAdjustmentReason = '';

    public string $reconcileNotes = '';

    /** @var array<int, string> */
    public array $receiveQuantities = [];

    /** @var array<int, string> */
    public array $inspectSellableQuantities = [];

    /** @var array<int, string> */
    public array $inspectDamagedQuantities = [];

    public string $returnNotes = '';

    // ORD-UI1: Subscription Add Product modal state
    public bool $showAddProductModal = false;

    public string $addProductSearch = '';

    public ?int $addProductId = null;

    public ?int $addPackageId = null;

    public string $addQuantity = '1';

    /** @var array<int, string> */
    public array $editItemQty = [];

    // ORD-UI1: Checkbox single-select status update + optional internal note
    public string $selectedNextStatus = '';

    public string $statusNote = '';

    public function mount(Order $order): void
    {
        Gate::authorize('view', $order);
        $this->refundRequestKey = 'ui-ref-'.Str::uuid()->toString();
        $this->syncOrderState($order);
    }

    public function processSandboxPayment(OrderPaymentService $paymentService): void
    {
        abort_unless($this->isTestingSandboxActive(), 403);

        $this->runOrderAction(function () use ($paymentService): string {
            $method = OrderPaymentMethod::from($this->paymentMethod);
            $paymentService->processPayment(
                auth()->user(),
                $this->order->fresh(),
                $method,
                'ui-pay-'.Str::uuid()->toString(),
                ['simulate' => $this->paymentSimulate],
            );
            $this->syncOrderState($this->order);

            return 'Sandbox payment processed.';
        }, 'Payment Updated');
    }

    public function reconcilePayment(int $paymentId, string $resolution, OrderPaymentService $paymentService): void
    {
        $this->runOrderAction(function () use ($paymentId, $resolution, $paymentService): string {
            $payment = OrderPayment::query()->where('order_id', $this->order->id)->findOrFail($paymentId);
            $paymentService->reconcilePaymentMismatch(auth()->user(), $payment, $resolution, $this->reconcileNotes ?: 'Reconciled via admin UI');
            $this->reconcileNotes = '';
            $this->syncOrderState($this->order);

            return 'Payment mismatch reconciled.';
        }, 'Payment Reconciled');
    }

    public function assignStore(OrderFulfillmentService $fulfillmentService, bool $auto = false): void
    {
        $this->runOrderAction(function () use ($fulfillmentService, $auto): string {
            $store = (! $auto && $this->selectedStoreId) ? LocalStore::query()->findOrFail((int) $this->selectedStoreId) : null;
            $updated = $fulfillmentService->assignStore(auth()->user(), $this->order->fresh(), $store, $auto ? 'Automatic store assignment' : 'Manual store assignment');
            $this->syncOrderState($updated);

            return "Store assigned: {$updated->assignedStore?->name}.";
        }, 'Store Assigned');
    }

    public function assignPartner(OrderDeliveryService $deliveryService, bool $auto = false): void
    {
        $this->runOrderAction(function () use ($deliveryService, $auto): string {
            $partner = (! $auto && $this->selectedPartnerId) ? DeliveryPartner::query()->findOrFail((int) $this->selectedPartnerId) : null;
            $updated = $deliveryService->assignPartner(auth()->user(), $this->order->fresh(), $partner, $auto ? 'Automatic partner assignment' : 'Manual partner assignment');
            $partnerName = $updated->assignedDeliveryPartner?->user?->name ?? 'Assigned partner';
            $this->syncOrderState($updated);

            return "Delivery partner assigned: {$partnerName}.";
        }, 'Partner Assigned');
    }

    public function confirmOrder(OrderFulfillmentService $fulfillmentService): void
    {
        $this->runOrderAction(function () use ($fulfillmentService): string {
            $fulfillmentService->confirmOrder(auth()->user(), $this->order->fresh());
            $this->order->refresh();

            return 'Order confirmed and inventory reserved.';
        }, 'Order Confirmed');
    }

    public function startPacking(OrderFulfillmentService $fulfillmentService): void
    {
        $this->runOrderAction(function () use ($fulfillmentService): string {
            $fulfillmentService->startPacking(auth()->user(), $this->order->fresh());
            $this->order->refresh();

            return 'Order moved to packing.';
        }, 'Packing Started', 'info');
    }

    public function markReadyForDispatch(OrderFulfillmentService $fulfillmentService): void
    {
        $this->runOrderAction(function () use ($fulfillmentService): string {
            $fulfillmentService->markReadyForDispatch(auth()->user(), $this->order->fresh());
            $this->order->refresh();

            return 'Order marked ready for dispatch.';
        }, 'Ready for Dispatch');
    }

    public function dispatchOrder(OrderDeliveryService $deliveryService): void
    {
        $this->runOrderAction(function () use ($deliveryService): string {
            $deliveryService->dispatchOrder(auth()->user(), $this->order->fresh());
            $this->order->refresh();

            return 'Order dispatched and inventory deducted.';
        }, 'Order Dispatched', 'info');
    }

    public function markDelivered(OrderDeliveryService $deliveryService): void
    {
        $this->runOrderAction(function () use ($deliveryService): string {
            $deliveryService->markDelivered(auth()->user(), $this->order->fresh(), $this->deliveryNotes ?: null);
            $this->deliveryNotes = '';
            $this->order->refresh();

            return 'Order marked delivered and completed.';
        }, 'Order Delivered');
    }

    public function markDeliveryFailed(OrderDeliveryService $deliveryService): void
    {
        $this->runOrderAction(function () use ($deliveryService): string {
            $deliveryService->markDeliveryFailed(
                auth()->user(),
                $this->order->fresh(),
                DeliveryFailureReason::from($this->failureReason),
                $this->deliveryNotes ?: null,
            );
            $this->deliveryNotes = '';
            $this->order->refresh();

            return 'Delivery failure recorded.';
        }, 'Delivery Failed', 'warning');
    }

    public function reattemptDelivery(OrderDeliveryService $deliveryService): void
    {
        $this->runOrderAction(function () use ($deliveryService): string {
            $deliveryService->reattemptDelivery(auth()->user(), $this->order->fresh(), $this->deliveryNotes ?: null);
            $this->deliveryNotes = '';
            $this->order->refresh();

            return 'Delivery reattempt started.';
        }, 'Delivery Reattempt', 'info');
    }

    public function initiateReturnToStore(OrderDeliveryService $deliveryService): void
    {
        $this->runOrderAction(function () use ($deliveryService): string {
            $deliveryService->initiateReturnToStore(auth()->user(), $this->order->fresh(), $this->deliveryNotes ?: null);
            $this->deliveryNotes = '';
            $this->order->refresh();

            return 'Return-to-store case initiated.';
        }, 'Return Initiated', 'warning');
    }

    public function receiveReturnBatch(OrderReturnService $returnService): void
    {
        $this->runOrderAction(function () use ($returnService): string {
            $lines = [];
            foreach ($this->receiveQuantities as $orderItemId => $qty) {
                if (is_numeric($qty) && (float) $qty > 0) {
                    $lines[] = ['order_item_id' => (int) $orderItemId, 'received_quantity' => (string) $qty];
                }
            }
            $returnService->receiveReturn(auth()->user(), $this->order->fresh(), $lines, 'ui-rec-'.Str::uuid()->toString(), $this->returnNotes ?: null);
            $this->receiveQuantities = [];
            $this->returnNotes = '';
            $this->order->refresh();

            return 'Return receipt batch recorded.';
        }, 'Return Received');
    }

    public function inspectReturnBatch(OrderReturnService $returnService): void
    {
        $orderReturn = $this->order->fresh('orderReturn.items')->orderReturn;
        if ($orderReturn === null) {
            return;
        }
        $this->runOrderAction(function () use ($returnService, $orderReturn): string {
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
            $this->order->refresh();

            return 'Return inspection recorded.';
        }, 'Return Inspected');
    }

    public function cancelOrder(OrderFulfillmentService $fulfillmentService): void
    {
        $this->runOrderAction(function () use ($fulfillmentService): string {
            $fulfillmentService->cancelOrder(auth()->user(), $this->order->fresh(), $this->cancelReason);
            $this->cancelReason = '';
            $this->order->refresh();

            return 'Order cancelled.';
        }, 'Order Cancelled', 'warning');
    }

    public function fillFullRefund(OrderRefundService $refundService): void
    {
        $remainingPaise = $refundService->refundableRemainingPaise($this->order->fresh());
        $this->refundAmountRupees = number_format($remainingPaise / 100, 2, '.', '');
    }

    public function requestRefund(OrderRefundService $refundService): void
    {
        $this->runOrderAction(function () use ($refundService): string {
            $amountPaise = (int) round(((float) ($this->refundAmountRupees ?: 0)) * 100);
            $refund = $refundService->requestRefund(
                auth()->user(),
                $this->order->fresh(),
                $amountPaise,
                $this->refundReason,
                'manual',
                $this->refundRequestKey,
                destination: $this->refundDestination,
            );
            $this->refundAmountRupees = '';
            $this->refundReason = '';
            $this->refundDestination = RefundDestination::OriginalMethod->value;
            $this->refundRequestKey = 'ui-ref-'.Str::uuid()->toString();
            $this->order->refresh();

            return "Refund request {$refund->refund_reference} submitted.";
        }, 'Refund Requested');
    }

    public function approveRefund(int $refundId, OrderRefundService $refundService): void
    {
        $this->runOrderAction(function () use ($refundId, $refundService): string {
            $refund = OrderRefund::query()->where('order_id', $this->order->id)->findOrFail($refundId);
            $updated = $refundService->approveAndProcessRefund(auth()->user(), $refund);
            $this->order->refresh();

            return "Refund {$updated->refund_reference}: {$updated->status->label()}.";
        }, 'Refund Updated');
    }

    public function reconcileRefund(int $refundId, OrderRefundService $refundService): void
    {
        $this->runOrderAction(function () use ($refundId, $refundService): string {
            $refund = OrderRefund::query()->where('order_id', $this->order->id)->findOrFail($refundId);
            $updated = $refundService->reconcileUncertainRefund(auth()->user(), $refund);
            $this->order->refresh();

            return "Refund {$updated->refund_reference}: {$updated->status->label()}.";
        }, 'Refund Reconciled');
    }

    public function applyAdminAdjustment(OrderAdminDiscountAdjustmentService $adjustmentService): void
    {
        Gate::authorize('orders.admin-adjustments');

        $this->runOrderAction(function () use ($adjustmentService): string {
            $amountPaise = (int) round(((float) ($this->adjustmentAmountRupees ?: 0)) * 100);
            $adjustmentService->apply(auth()->user(), $this->order->fresh(), $amountPaise, $this->adjustmentReason);
            $this->adjustmentAmountRupees = '';
            $this->adjustmentReason = '';
            $this->order->refresh();

            return 'Admin adjustment applied.';
        }, 'Adjustment Applied');
    }

    public function voidAdminAdjustment(int $adjustmentId, OrderAdminDiscountAdjustmentService $adjustmentService): void
    {
        Gate::authorize('orders.admin-adjustments');

        $this->runOrderAction(function () use ($adjustmentId, $adjustmentService): string {
            $adjustment = OrderAdminAdjustment::query()
                ->where('order_id', $this->order->id)
                ->findOrFail($adjustmentId);

            $adjustmentService->void(
                auth()->user(),
                $adjustment,
                $this->voidAdjustmentReason !== '' ? $this->voidAdjustmentReason : 'Voided from order screen',
            );
            $this->voidAdjustmentReason = '';
            $this->order->refresh();

            return 'Admin adjustment voided.';
        }, 'Adjustment Voided', 'warning');
    }

    private function runOrderAction(callable $action, string $title, string $type = 'success'): void
    {
        try {
            $message = $action();
            $this->dispatch('naati-toast', type: $type, title: $title, message: $message);
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first();
            $this->dispatch(
                'naati-toast',
                type: 'error',
                title: 'Action Failed',
                message: is_string($firstError) && $firstError !== '' ? $firstError : 'Please check the highlighted validation errors.',
            );

            throw $e;
        }
    }

    public function openAddProductModal(): void
    {
        Gate::authorize('update', $this->order);
        if (! SubscriptionOrderItemService::isEditable($this->order->fresh())) {
            throw ValidationException::withMessages(['order' => 'Products can only be added to pre-dispatch subscription orders.']);
        }
        $this->showAddProductModal = true;
        $this->addProductSearch = '';
        $this->addProductId = null;
        $this->addPackageId = null;
        $this->addQuantity = '1';
        $this->resetValidation();
    }

    public function closeAddProductModal(): void
    {
        $this->showAddProductModal = false;
        $this->resetValidation();
    }

    public function selectAddProduct(int $productId): void
    {
        $this->addProductId = $productId;
        $firstPkg = ProductPackage::query()
            ->where('product_id', $productId)
            ->orderBy('display_order')
            ->orderBy('id')
            ->first();
        $this->addPackageId = $firstPkg?->id;
    }

    public function addProductToOrder(SubscriptionOrderItemService $itemService): void
    {
        $this->validate([
            'addProductId' => ['required', 'integer', 'min:1'],
            'addPackageId' => ['nullable', 'integer'],
            'addQuantity' => ['required', 'numeric', 'gt:0'],
        ], [
            'addProductId.required' => 'Please select a product.',
            'addQuantity.gt' => 'Quantity must be greater than zero.',
        ]);

        $this->runOrderAction(function () use ($itemService): string {
            $updated = $itemService->addItem(
                auth()->user(),
                $this->order->fresh(),
                (int) $this->addProductId,
                $this->addPackageId ?: null,
                (float) $this->addQuantity,
            );
            $this->order = $updated;
            $this->showAddProductModal = false;
            $this->addProductSearch = '';
            $this->addProductId = null;
            $this->addPackageId = null;
            $this->addQuantity = '1';

            return 'Product added and stock reserved.';
        }, 'Item Added');
    }

    public function updateOrderItemQty(int $orderItemId, SubscriptionOrderItemService $itemService): void
    {
        $qtyRaw = $this->editItemQty[$orderItemId] ?? '';
        if (! is_numeric($qtyRaw) || (float) $qtyRaw <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }

        $this->runOrderAction(function () use ($itemService, $orderItemId, $qtyRaw): string {
            $updated = $itemService->updateItemQuantity(
                auth()->user(),
                $this->order->fresh(),
                $orderItemId,
                (float) $qtyRaw,
            );
            $this->order = $updated;
            unset($this->editItemQty[$orderItemId]);

            return 'Item quantity updated.';
        }, 'Item Updated');
    }

    public function removeOrderItem(int $orderItemId, SubscriptionOrderItemService $itemService): void
    {
        $this->runOrderAction(function () use ($itemService, $orderItemId): string {
            $updated = $itemService->removeItem(
                auth()->user(),
                $this->order->fresh(),
                $orderItemId,
            );
            $this->order = $updated;
            unset($this->editItemQty[$orderItemId]);

            return 'Item removed and stock released.';
        }, 'Item Removed', 'info');
    }

    public function toggleNextStatus(string $statusKey): void
    {
        $this->selectedNextStatus = $this->selectedNextStatus === $statusKey ? '' : $statusKey;
    }

    public function updateStatusWithNote(
        OrderFulfillmentService $fulfillmentService,
        OrderDeliveryService $deliveryService,
    ): void {
        Gate::authorize('update', $this->order);

        $this->validate([
            'selectedNextStatus' => ['required', 'string'],
            'statusNote' => ['nullable', 'string', 'max:500'],
        ], [
            'selectedNextStatus.required' => 'Select a next status to update.',
            'statusNote.max' => 'Note cannot exceed 500 characters.',
        ]);

        $freshOrder = $this->order->fresh(['items']);
        $target = $this->selectedNextStatus;
        $note = trim($this->statusNote);

        if (
            $freshOrder->is_subscription
            && $freshOrder->items->isEmpty()
            && in_array($target, ['packing', 'ready_for_dispatch', 'out_for_delivery', 'delivered'], true)
        ) {
            throw ValidationException::withMessages(['status' => 'Add products first']);
        }

        $fromStatus = match ($target) {
            'out_for_delivery', 'delivered', 'delivery_failed', 'reattempt_delivery', 'return_to_store' => $freshOrder->delivery_status->value,
            default => $freshOrder->order_status->value,
        };

        $this->runOrderAction(function () use ($fulfillmentService, $deliveryService, $freshOrder, $target, $fromStatus, $note): string {
            $actor = auth()->user();

            match ($target) {
                'confirmed' => $fulfillmentService->confirmOrder($actor, $freshOrder),
                'packing' => $fulfillmentService->startPacking($actor, $freshOrder),
                'ready_for_dispatch' => $fulfillmentService->markReadyForDispatch($actor, $freshOrder),
                'out_for_delivery' => $deliveryService->dispatchOrder($actor, $freshOrder),
                'delivered' => $deliveryService->markDelivered($actor, $freshOrder, $note !== '' ? $note : null),
                'delivery_failed' => $deliveryService->markDeliveryFailed($actor, $freshOrder, DeliveryFailureReason::from($this->failureReason), $note !== '' ? $note : null),
                'reattempt_delivery' => $deliveryService->reattemptDelivery($actor, $freshOrder, $note !== '' ? $note : null),
                'return_to_store' => $deliveryService->initiateReturnToStore($actor, $freshOrder, $note !== '' ? $note : null),
                default => throw ValidationException::withMessages(['status' => 'Invalid status transition selected.']),
            };

            // Only store a status note row when a note was actually entered.
            if ($note !== '') {
                OrderStatusNote::query()->create([
                    'order_id' => $freshOrder->id,
                    'from_status' => $fromStatus,
                    'to_status' => $target,
                    'note' => $note,
                    'created_by_user_id' => $actor->id,
                ]);
            }

            $this->selectedNextStatus = '';
            $this->statusNote = '';
            $this->order->refresh();

            return 'Order status updated.';
        }, 'Status Updated');
    }

    public function render(AssignmentEligibilityService $eligibility, OrderRefundService $refundService): View
    {
        $order = $this->order->fresh([
            'customerProfile.user',
            'serviceArea.area.city',
            'assignedStore',
            'assignedDeliveryPartner.user',
            'items.product',
            'payments.events',
            'refunds.events',
            'adminAdjustments.allocations.orderItem',
            'adminAdjustments.createdBy',
            'adminAdjustments.voidedBy',
            'statusHistories.actor',
            'statusNotes.author',
            'assignmentHistories.previousStore',
            'assignmentHistories.newStore',
            'assignmentHistories.previousPartner.user',
            'assignmentHistories.newPartner.user',
            'deliveryHistories.deliveryPartner.user',
            'reservationEvents.product',
            'orderReturn.items.orderItem',
            'orderReturn.operations.actor',
            'invoice',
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

        $showSandboxPaymentControls = $this->isTestingSandboxActive();
        $latestPayment = $order->payments->sortByDesc('id')->first();
        $paymentGatewayLabel = $latestPayment !== null
            ? $latestPayment->gatewayLabel()
            : ($showSandboxPaymentControls ? 'Sandbox' : 'Razorpay');

        $canEditSubscriptionItems = SubscriptionOrderItemService::isEditable($order)
            && auth()->user()->can('update', $order);

        $searchProducts = collect();
        $selectedProductPackages = collect();
        if ($this->showAddProductModal && $canEditSubscriptionItems) {
            $term = trim($this->addProductSearch);
            $searchProducts = Product::query()
                ->where('is_active', true)
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'unit_of_measure', 'selling_price_paise']);

            if ($this->addProductId !== null) {
                $selectedProductPackages = ProductPackage::query()
                    ->where('product_id', $this->addProductId)
                    ->orderBy('display_order')
                    ->orderBy('id')
                    ->get();
            }
        }

        $availableNextStatuses = [];
        if ($order->payment_status->value !== 'refunded' && auth()->user()->can('update', $order)) {
            if ($order->order_status->value === 'placed') {
                $availableNextStatuses['confirmed'] = 'Confirm & Reserve Inventory';
            }
            if ($order->order_status->value === 'confirmed') {
                $availableNextStatuses['packing'] = 'Start Packing';
            }
            if ($order->order_status->value === 'packing') {
                $availableNextStatuses['ready_for_dispatch'] = 'Mark Ready for Dispatch';
            }
            if ($order->order_status->value === 'ready_for_dispatch' && $order->delivery_status->value === 'partner_assigned') {
                $availableNextStatuses['out_for_delivery'] = 'Dispatch Order (Deduct Stock)';
            }
            if ($order->delivery_status->value === 'out_for_delivery') {
                $availableNextStatuses['delivered'] = 'Mark Delivered';
                $availableNextStatuses['delivery_failed'] = 'Mark Delivery Failed';
            }
            if ($order->delivery_status->value === 'delivery_failed') {
                $availableNextStatuses['reattempt_delivery'] = 'Reattempt Delivery';
                $availableNextStatuses['return_to_store'] = 'Initiate Return to Store';
            }
        }

        return view('livewire.admin.orders.show', [
            'order' => $order,
            'stores' => $stores,
            'partners' => $partners,
            'paymentMethods' => OrderPaymentMethod::options(),
            'paymentGatewayLabel' => $paymentGatewayLabel,
            'showSandboxPaymentControls' => $showSandboxPaymentControls,
            'failureReasons' => DeliveryFailureReason::options(),
            'refundDestinations' => RefundDestination::cases(),
            'refundableRemainingPaise' => $refundService->refundableRemainingPaise($order),
            'cashbackSummary' => app(OrderCashbackService::class)->summaryFor($order),
            'referralNotice' => auth()->user()->can('referral.view') ? app(ReferralService::class)->adminNoticeFor($order) : null,
            'canEditSubscriptionItems' => $canEditSubscriptionItems,
            'searchProducts' => $searchProducts,
            'selectedProductPackages' => $selectedProductPackages,
            'availableNextStatuses' => $availableNextStatuses,
        ])->layout('layouts.admin', [
            'title' => "Order {$order->order_code}",
            'breadcrumbs' => [
                ['label' => 'Orders', 'url' => route('admin.orders.index')],
                ['label' => $order->order_code],
            ],
        ]);
    }

    private function isTestingSandboxActive(): bool
    {
        return app()->environment('testing')
            && (string) config('payment.gateway') === 'sandbox'
            && app(PaymentGatewayInterface::class)->isSandbox();
    }

    private function syncOrderState(Order $order): void
    {
        $fresh = $order->fresh(['assignedStore', 'assignedDeliveryPartner.user']);
        $this->order = $fresh ?? $order;
        $this->selectedStoreId = $this->order->assigned_store_id ? (string) $this->order->assigned_store_id : null;
        $this->selectedPartnerId = $this->order->assigned_delivery_partner_id ? (string) $this->order->assigned_delivery_partner_id : null;
    }
}
