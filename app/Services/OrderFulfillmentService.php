<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\CouponRedemptionStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackResultStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\CouponRedemption;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderPayment;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionPackResult;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderFulfillmentService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AssignmentEligibilityService $eligibility,
        private readonly OrderLifecycleService $lifecycle,
        private readonly OrderRefundService $refundService,
        private readonly AuditLogger $auditLogger,
        private readonly CouponRedemptionService $couponRedemptions,
        private readonly StorefrontCartCommitmentService $cartCommitments,
    ) {}

    public function assignStore(User $actor, Order $order, ?LocalStore $store = null, string $reason = 'Store assigned'): Order
    {
        Gate::forUser($actor)->authorize('assignDelivery', $order);

        $targetStore = $store;
        $mode = 'manual';

        if ($targetStore === null) {
            $targetStore = $this->eligibility->eligibleStoresForAutoAssign($order->serviceArea)->first();
            $mode = 'automatic';
            if ($targetStore === null) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'No eligible active store with auto-assign enabled covers this service area.',
                ]);
            }
        } else {
            if (! $targetStore->is_active) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Selected local store is inactive.',
                ]);
            }
            if (! $targetStore->serviceAreas()->where('service_areas.id', $order->service_area_id)->exists()) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Selected local store does not cover the order service area.',
                ]);
            }
        }

        $updated = DB::transaction(function () use ($actor, $order, $targetStore, $mode, $reason): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_status === OrderPaymentStatus::Refunded) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Store assignment is not allowed for refunded orders.',
                ]);
            }

            if (! in_array($lockedOrder->order_status, [OrderStatus::PendingPayment, OrderStatus::Placed, OrderStatus::Confirmed], true)) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Store reassignment is not allowed once packing has started.',
                ]);
            }

            $previousStoreId = $lockedOrder->assigned_store_id;
            if ($previousStoreId === $targetStore->id) {
                return ['order' => $lockedOrder, 'changed' => false];
            }

            if ($lockedOrder->order_status === OrderStatus::Confirmed) {
                $this->inventoryService->releaseOrderReservations($actor, $lockedOrder, 'Store reassigned');
                $res = $this->inventoryService->reserveOrderInventory(
                    $actor,
                    $lockedOrder,
                    $targetStore,
                    'Reserved at reassigned store',
                );
                if (! $res['success']) {
                    throw ValidationException::withMessages([
                        'assigned_store_id' => 'Target store has insufficient available stock for one or more order items.',
                    ]);
                }
            }

            $prevDeliveryStatus = $lockedOrder->delivery_status->value;
            $nextDeliveryStatus = $lockedOrder->delivery_status === OrderDeliveryStatus::Unassigned
                ? OrderDeliveryStatus::StoreAssigned
                : $lockedOrder->delivery_status;

            $lockedOrder->update([
                'assigned_store_id' => $targetStore->id,
                'store_assignment_mode' => $mode,
                'delivery_status' => $nextDeliveryStatus,
                'updated_by' => $actor->id,
            ]);

            if ($lockedOrder->order_status === OrderStatus::Confirmed) {
                $this->lifecycle->syncReservationStatus($lockedOrder, $actor, 'Reassigned store reservation');
            }

            if ($prevDeliveryStatus !== $nextDeliveryStatus->value) {
                $this->lifecycle->recordTransition($lockedOrder, 'delivery', $prevDeliveryStatus, $nextDeliveryStatus->value, $actor, $reason);
            }

            OrderAssignmentHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'assignment_type' => 'store',
                'previous_store_id' => $previousStoreId,
                'new_store_id' => $targetStore->id,
                'selection_mode' => $mode,
                'reason' => $reason,
                'actor_user_id' => $actor->id,
            ]);

            return ['order' => $lockedOrder->fresh(['assignedStore']), 'changed' => true];
        }, 5);

        if ($updated['changed']) {
            $this->auditLogger->log(
                action: 'orders.store_assigned',
                subject: $updated['order'],
                targetLabel: $updated['order']->order_code,
                newState: ['assigned_store_id' => $updated['order']->assigned_store_id, 'mode' => $mode],
                reason: $reason,
            );

            $this->notifyStoreAssignment($updated['order'], $targetStore, $mode);
        }

        return $updated['order'];
    }

    public function confirmOrder(User $actor, Order $order): Order
    {
        Gate::forUser($actor)->authorize('update', $order);

        $updated = DB::transaction(function () use ($actor, $order): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_status !== OrderPaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'order' => 'Order can only be confirmed after exact payment is captured.',
                ]);
            }

            if ($lockedOrder->order_status !== OrderStatus::Placed) {
                throw ValidationException::withMessages([
                    'order' => 'Only placed orders can be confirmed.',
                ]);
            }

            if ($lockedOrder->assigned_store_id === null) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Assign a local store before confirming the order.',
                ]);
            }

            $res = $this->inventoryService->reserveOrderInventory(
                $actor,
                $lockedOrder,
                $lockedOrder->assignedStore,
                "Order {$lockedOrder->order_code} confirmed",
            );
            if (! $res['success']) {
                throw ValidationException::withMessages([
                    'order' => 'Insufficient available stock at the assigned store.',
                ]);
            }

            $lockedOrder->update([
                'order_status' => OrderStatus::Confirmed,
                'confirmed_at' => now(),
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($lockedOrder, 'order', OrderStatus::Placed->value, OrderStatus::Confirmed->value, $actor, 'Order confirmed');
            $this->lifecycle->syncReservationStatus($lockedOrder, $actor, 'Order confirmed');
            $this->cartCommitments->clearCommittedSources($lockedOrder);

            return $lockedOrder->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.confirmed',
            subject: $updated,
            targetLabel: $updated->order_code,
            newState: ['order_status' => $updated->order_status->value],
        );

        return $updated;
    }

    public function startPacking(User $actor, Order $order): Order
    {
        Gate::forUser($actor)->authorize('update', $order);

        $updated = DB::transaction(function () use ($actor, $order): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->order_status !== OrderStatus::Confirmed) {
                throw ValidationException::withMessages(['order' => 'Only confirmed orders can move to packing.']);
            }
            if ($lockedOrder->items()->count() === 0) {
                throw ValidationException::withMessages(['order' => 'Add products before dispatch.']);
            }
            if ($lockedOrder->payment_status !== OrderPaymentStatus::Paid) {
                throw ValidationException::withMessages(['order' => 'Order payment must be paid before packing.']);
            }
            if ($lockedOrder->reservation_status !== OrderReservationStatus::Reserved) {
                throw ValidationException::withMessages(['order' => 'Order inventory must be reserved before packing.']);
            }

            $lockedOrder->update([
                'order_status' => OrderStatus::Packing,
                'packed_at' => now(),
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($lockedOrder, 'order', OrderStatus::Confirmed->value, OrderStatus::Packing->value, $actor, 'Packing started');

            return $lockedOrder->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.packing_started',
            subject: $updated,
            targetLabel: $updated->order_code,
            newState: ['order_status' => $updated->order_status->value],
        );

        return $updated;
    }

    public function markReadyForDispatch(User $actor, Order $order): Order
    {
        Gate::forUser($actor)->authorize('update', $order);

        $updated = DB::transaction(function () use ($actor, $order): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->order_status !== OrderStatus::Packing) {
                throw ValidationException::withMessages(['order' => 'Only packing orders can move to ready_for_dispatch.']);
            }
            if ($lockedOrder->items()->count() === 0) {
                throw ValidationException::withMessages(['order' => 'Add products before dispatch.']);
            }

            $lockedOrder->update([
                'order_status' => OrderStatus::ReadyForDispatch,
                'ready_for_dispatch_at' => now(),
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($lockedOrder, 'order', OrderStatus::Packing->value, OrderStatus::ReadyForDispatch->value, $actor, 'Ready for dispatch');

            return $lockedOrder->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.ready_for_dispatch',
            subject: $updated,
            targetLabel: $updated->order_code,
            newState: ['order_status' => $updated->order_status->value],
        );

        return $updated;
    }

    public function cancelOrder(User $actor, Order $order, string $reason): Order
    {
        Gate::forUser($actor)->authorize('cancel', $order);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Cancellation reason is required.']);
        }

        $result = DB::transaction(function () use ($actor, $order, $cleanReason): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $lockedOrder->isCancellable()) {
                throw ValidationException::withMessages([
                    'order' => 'Order cannot be cancelled after dispatch or in its current state.',
                ]);
            }

            $prevOrderStatus = $lockedOrder->order_status->value;
            $prevDeliveryStatus = $lockedOrder->delivery_status->value;

            $this->inventoryService->releaseOrderReservations($actor, $lockedOrder, "Order cancelled: {$cleanReason}");

            $pendingClaims = CouponRedemption::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', CouponRedemptionStatus::Pending->value)
                ->orderBy('id')
                ->get();
            foreach ($pendingClaims as $pendingClaim) {
                $this->couponRedemptions->release($pendingClaim, 'order_cancelled');
            }

            $lockedOrder->update([
                'order_status' => OrderStatus::Cancelled,
                'delivery_status' => OrderDeliveryStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancellation_reason' => $cleanReason,
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($lockedOrder, 'order', $prevOrderStatus, OrderStatus::Cancelled->value, $actor, $cleanReason);
            $this->lifecycle->recordTransition($lockedOrder, 'delivery', $prevDeliveryStatus, OrderDeliveryStatus::Cancelled->value, $actor, $cleanReason);
            $this->lifecycle->syncReservationStatus($lockedOrder, $actor, "Order cancelled: {$cleanReason}");
            $this->cartCommitments->releaseUnpaidCommitments($lockedOrder);

            if ($lockedOrder->is_subscription) {
                SubscriptionDelivery::query()
                    ->where('order_id', $lockedOrder->id)
                    ->update([
                        'status' => SubscriptionDeliveryStatus::Scheduled->value,
                        'order_id' => null,
                        'generation_status' => SubscriptionDeliveryGenerationStatus::Pending->value,
                        'generation_error' => null,
                    ]);

                SubscriptionPackResult::query()
                    ->where('order_id', $lockedOrder->id)
                    ->update([
                        'status' => SubscriptionPackResultStatus::Cancelled->value,
                        'reason' => 'Order cancelled',
                    ]);
            }

            $capturedPaise = (int) OrderPayment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('captured_amount_paise', '>', 0)
                ->whereIn('status', ['paid', 'reconciliation_required'])
                ->sum('captured_amount_paise');

            return ['order' => $lockedOrder->fresh(), 'captured_paise' => $capturedPaise];
        }, 5);

        if ($result['captured_paise'] > 0) {
            $this->refundService->requestRefund(
                actor: $actor,
                order: $result['order'],
                amountPaise: (int) $result['captured_paise'],
                reason: "Order cancelled: {$cleanReason}",
                triggerType: 'cancellation',
                idempotencyKey: 'cancel-refund-'.$result['order']->id,
                enforcePermission: false,
            );
        }

        $this->auditLogger->log(
            action: 'orders.cancelled',
            subject: $result['order'],
            targetLabel: $result['order']->order_code,
            newState: ['order_status' => OrderStatus::Cancelled->value],
            reason: $cleanReason,
        );

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::OrderCancelled,
            title: 'Order cancelled',
            message: "Order {$result['order']->order_code} was cancelled: {$cleanReason}",
            actionUrl: route('admin.orders.show', $result['order']),
            relatedType: Order::class,
            relatedId: $result['order']->id,
            meta: ['reason' => $cleanReason],
            dedupeKey: 'order.cancelled:'.$result['order']->id,
        );

        return $result['order'];
    }

    private function notifyStoreAssignment(Order $order, LocalStore $store, string $mode): void
    {
        $recipientIds = app(AdminNotifier::class)
            ->resolveStoreManagerUsers($store)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($recipientIds === []) {
            return;
        }

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::StoreOrderAssigned,
            title: 'Order assigned to your store',
            message: "Order {$order->order_code} was assigned to {$store->name}.",
            actionUrl: route('admin.orders.show', $order),
            relatedType: Order::class,
            relatedId: $order->id,
            meta: [
                'order_code' => $order->order_code,
                'store_id' => $store->id,
                'store_name' => $store->name,
                'assignment_mode' => $mode,
                'assigned_at' => now()->toIso8601String(),
            ],
            dedupeKey: 'store.order_assigned:'.$order->id.':'.$store->id,
            recipientUserIds: $recipientIds,
        );
    }
}
