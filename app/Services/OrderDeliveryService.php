<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\DeliveryFailureReason;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderReturnStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\DeliveryPartner;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderDeliveryHistory;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderDeliveryService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly AssignmentEligibilityService $eligibility,
        private readonly InventoryService $inventoryService,
        private readonly OrderLifecycleService $lifecycle,
        private readonly DeliveryFailureRefundPolicyService $refundPolicyService,
        private readonly OrderRefundService $refundService,
        private readonly AuditLogger $auditLogger,
        private readonly InvoiceService $invoices,
        private readonly OrderCashbackService $cashback,
        private readonly ReferralService $referrals,
    ) {}

    public function assignPartner(
        User $actor,
        Order $order,
        ?DeliveryPartner $partner = null,
        string $reason = 'Delivery partner assigned',
    ): Order {
        $isReassign = $order->assigned_delivery_partner_id !== null;
        Gate::forUser($actor)->authorize($isReassign ? 'reassignDelivery' : 'assignDelivery', $order);

        if ($order->assigned_store_id === null) {
            throw ValidationException::withMessages([
                'assigned_store_id' => 'Assign a local store before assigning a delivery partner.',
            ]);
        }

        if (
            $order->payment_status === OrderPaymentStatus::Refunded
            || in_array($order->order_status, [
                OrderStatus::Cancelled,
                OrderStatus::Completed,
                OrderStatus::ReturnPending,
                OrderStatus::ReturnedToStore,
            ], true)
        ) {
            throw ValidationException::withMessages([
                'assigned_delivery_partner_id' => 'Cannot assign a delivery partner to a cancelled, completed, or refunded order.',
            ]);
        }

        $store = $order->assignedStore;
        $serviceArea = $order->serviceArea;
        $targetPartner = $partner;
        $mode = 'manual';

        if ($targetPartner === null) {
            if ($store->partner_assignment_mode !== StorePartnerAssignmentMode::Automatic) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => "Store {$store->name} is configured for manual partner selection.",
                ]);
            }

            $targetPartner = $this->eligibility->selectAutomaticPartnerForStore($store, $serviceArea)
                ?? $this->eligibility->eligibleIndependentPartnersForAutoAssign($serviceArea)->first();
            $mode = 'automatic';
            if ($targetPartner === null) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => 'No eligible available delivery partner found. Order remains pending manual assignment.',
                ]);
            }
        } else {
            $throughStore = $targetPartner->activeStoreLink()->where('local_store_id', $store->id)->exists() ? $store : null;
            if (! $this->eligibility->isPartnerEligibleForManualAssignment($targetPartner, $serviceArea, $throughStore)) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => 'Selected delivery partner is not active, available, or covering this service area.',
                ]);
            }
        }

        $updated = DB::transaction(function () use ($actor, $order, $targetPartner, $mode, $reason): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (
                $lockedOrder->payment_status === OrderPaymentStatus::Refunded
                || in_array($lockedOrder->order_status, [
                    OrderStatus::Cancelled,
                    OrderStatus::Completed,
                    OrderStatus::ReturnPending,
                    OrderStatus::ReturnedToStore,
                ], true)
            ) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => 'Cannot assign a delivery partner to a cancelled, completed, or refunded order.',
                ]);
            }

            if (! in_array($lockedOrder->delivery_status, [
                OrderDeliveryStatus::StoreAssigned,
                OrderDeliveryStatus::PartnerAssigned,
                OrderDeliveryStatus::DeliveryFailed,
            ], true)) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => 'Delivery partner cannot be assigned or reassigned in the current delivery status.',
                ]);
            }

            $previousPartnerId = $lockedOrder->assigned_delivery_partner_id;
            if ($previousPartnerId === $targetPartner->id && $lockedOrder->delivery_status === OrderDeliveryStatus::PartnerAssigned) {
                return ['order' => $lockedOrder->fresh(['assignedDeliveryPartner.user']), 'changed' => false];
            }

            $prevDeliveryStatus = $lockedOrder->delivery_status->value;
            $nextDeliveryStatus = $lockedOrder->delivery_status === OrderDeliveryStatus::DeliveryFailed
                ? OrderDeliveryStatus::DeliveryFailed
                : OrderDeliveryStatus::PartnerAssigned;

            $lockedOrder->update([
                'assigned_delivery_partner_id' => $targetPartner->id,
                'partner_assignment_mode' => $mode,
                'delivery_status' => $nextDeliveryStatus,
                'updated_by' => $actor->id,
            ]);

            if ($prevDeliveryStatus !== $nextDeliveryStatus->value) {
                $this->lifecycle->recordTransition($lockedOrder, 'delivery', $prevDeliveryStatus, $nextDeliveryStatus->value, $actor, $reason);
            }

            OrderAssignmentHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'assignment_type' => 'partner',
                'previous_partner_id' => $previousPartnerId,
                'new_partner_id' => $targetPartner->id,
                'selection_mode' => $mode,
                'reason' => $reason,
                'actor_user_id' => $actor->id,
            ]);

            return ['order' => $lockedOrder->fresh(['assignedDeliveryPartner.user', 'serviceArea.area']), 'changed' => true, 'previous_partner_id' => $previousPartnerId];
        }, 5);

        if ($updated['changed']) {
            $this->auditLogger->log(
                action: 'orders.partner_assigned',
                subject: $updated['order'],
                targetLabel: $updated['order']->order_code,
                newState: ['assigned_delivery_partner_id' => $updated['order']->assigned_delivery_partner_id, 'mode' => $mode],
                reason: $reason,
            );

            $previousPartnerId = $updated['previous_partner_id'] ?? null;
            if ($previousPartnerId !== null && (int) $previousPartnerId !== (int) $targetPartner->id) {
                $previousPartner = DeliveryPartner::query()->with('user')->find($previousPartnerId);
                if ($previousPartner !== null) {
                    $this->notifyPartnerUnassigned($updated['order'], $previousPartner, $targetPartner->id);
                }
            }

            $this->notifyPartnerAssignment($updated['order'], $targetPartner, $mode);
        }

        return $updated['order'];
    }

    public function dispatchOrder(User $actor, Order $order): Order
    {
        $this->authorizeDeliveryExecution($actor, $order);

        $updated = DB::transaction(function () use ($actor, $order): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->order_status !== OrderStatus::ReadyForDispatch) {
                throw ValidationException::withMessages([
                    'order' => 'Order must be ready_for_dispatch before dispatch.',
                ]);
            }
            if ($lockedOrder->items()->count() === 0) {
                throw ValidationException::withMessages([
                    'order' => 'Add products before dispatch.',
                ]);
            }
            if ($lockedOrder->payment_status !== OrderPaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'order' => 'Order payment must be paid before dispatch.',
                ]);
            }
            if ($lockedOrder->assigned_delivery_partner_id === null || $lockedOrder->delivery_status !== OrderDeliveryStatus::PartnerAssigned) {
                throw ValidationException::withMessages([
                    'order' => 'An assigned delivery partner is required before dispatch.',
                ]);
            }
            if ($lockedOrder->inventory_deducted_at !== null) {
                throw ValidationException::withMessages([
                    'order' => 'Order inventory has already been deducted for dispatch.',
                ]);
            }

            $this->inventoryService->consumeAndDeductForOrder($actor, $lockedOrder);

            $now = now();
            $lockedOrder->update([
                'delivery_status' => OrderDeliveryStatus::OutForDelivery,
                'dispatched_at' => $now,
                'inventory_deducted_at' => $now,
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($lockedOrder, 'delivery', OrderDeliveryStatus::PartnerAssigned->value, OrderDeliveryStatus::OutForDelivery->value, $actor, 'Order dispatched');
            $this->lifecycle->syncReservationStatus($lockedOrder, $actor, 'Order dispatched');

            OrderDeliveryHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'delivery_partner_id' => $lockedOrder->assigned_delivery_partner_id,
                'attempt_number' => 1,
                'event_type' => 'dispatched',
                'notes' => 'Stock deducted once at dispatch; out for delivery.',
                'actor_user_id' => $actor->id,
            ]);

            return $lockedOrder->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.dispatched',
            subject: $updated,
            targetLabel: $updated->order_code,
            newState: [
                'order_status' => $updated->order_status->value,
                'delivery_status' => $updated->delivery_status->value,
                'reservation_status' => $updated->reservation_status->value,
            ],
        );

        $this->notifyPartnerOutForDelivery($updated);

        return $updated;
    }

    public function markDelivered(User $actor, Order $order, ?string $notes = null): Order
    {
        $this->authorizeDeliveryExecution($actor, $order);

        $updated = DB::transaction(function () use ($actor, $order, $notes): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->delivery_status !== OrderDeliveryStatus::OutForDelivery) {
                throw ValidationException::withMessages([
                    'order' => 'Order must be out_for_delivery to mark as delivered.',
                ]);
            }

            $now = now();
            $prevOrderStatus = $lockedOrder->order_status->value;
            $lockedOrder->update([
                'delivery_status' => OrderDeliveryStatus::Delivered,
                'order_status' => OrderStatus::Completed,
                'delivered_at' => $now,
                'completed_at' => $now,
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($lockedOrder, 'delivery', OrderDeliveryStatus::OutForDelivery->value, OrderDeliveryStatus::Delivered->value, $actor, $notes ?? 'Delivered');
            $this->lifecycle->recordTransition($lockedOrder, 'order', $prevOrderStatus, OrderStatus::Completed->value, $actor, $notes ?? 'Delivered');

            $attempt = $this->nextAttemptNumber($lockedOrder->id, current: true);
            OrderDeliveryHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'delivery_partner_id' => $lockedOrder->assigned_delivery_partner_id,
                'attempt_number' => $attempt,
                'event_type' => 'delivered',
                'notes' => $notes,
                'actor_user_id' => $actor->id,
            ]);

            $this->invoices->issueForDeliveredOrder($lockedOrder);
            if (! $lockedOrder->is_subscription) {
                $this->cashback->creditForDeliveredOrder($lockedOrder, $actor);
                $this->referrals->qualifyAndReward($lockedOrder, $actor);
            } else {
                app(SubscriptionPackOrderService::class)->markDeliveryCompletedForOrder($lockedOrder, $actor);
            }

            return $lockedOrder->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.delivered',
            subject: $updated,
            targetLabel: $updated->order_code,
            newState: [
                'order_status' => $updated->order_status->value,
                'delivery_status' => $updated->delivery_status->value,
            ],
            reason: $notes,
        );

        return $updated;
    }

    public function markDeliveryFailed(
        User $actor,
        Order $order,
        DeliveryFailureReason $failureReason,
        ?string $notes = null,
    ): Order {
        $this->authorizeDeliveryExecution($actor, $order);

        $result = DB::transaction(function () use ($actor, $order, $failureReason, $notes): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->delivery_status !== OrderDeliveryStatus::OutForDelivery) {
                throw ValidationException::withMessages([
                    'order' => 'Only out_for_delivery orders can be marked delivery_failed.',
                ]);
            }

            $lockedOrder->update([
                'delivery_status' => OrderDeliveryStatus::DeliveryFailed,
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition(
                $lockedOrder,
                'delivery',
                OrderDeliveryStatus::OutForDelivery->value,
                OrderDeliveryStatus::DeliveryFailed->value,
                $actor,
                $failureReason->label(),
            );

            $attempt = $this->nextAttemptNumber($lockedOrder->id, current: true);
            OrderDeliveryHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'delivery_partner_id' => $lockedOrder->assigned_delivery_partner_id,
                'attempt_number' => $attempt,
                'event_type' => 'delivery_failed',
                'failure_reason' => $failureReason,
                'notes' => $notes,
                'actor_user_id' => $actor->id,
            ]);

            return [
                'order' => $lockedOrder->fresh(),
                'attempt' => $attempt,
            ];
        }, 5);

        /** @var Order $updated */
        $updated = $result['order'];
        $attempt = (int) $result['attempt'];

        $this->auditLogger->log(
            action: 'orders.delivery_failed',
            subject: $updated,
            targetLabel: $updated->order_code,
            newState: ['delivery_status' => $updated->delivery_status->value, 'failure_reason' => $failureReason->value],
            reason: $notes,
        );

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::DeliveryFailed,
            title: 'Delivery failed',
            message: "Delivery failed for order {$updated->order_code}: {$failureReason->label()}",
            actionUrl: route('admin.orders.show', $updated),
            relatedType: Order::class,
            relatedId: $updated->id,
            meta: [
                'failure_reason' => $failureReason->value,
                'notes' => $notes,
            ],
            dedupeKey: 'delivery.failed:'.$updated->id.':'.$attempt,
        );

        return $updated;
    }

    public function reattemptDelivery(User $actor, Order $order, ?string $notes = null): Order
    {
        $this->authorizeDeliveryExecution($actor, $order);

        $result = DB::transaction(function () use ($actor, $order, $notes): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->delivery_status !== OrderDeliveryStatus::DeliveryFailed) {
                throw ValidationException::withMessages([
                    'order' => 'Only delivery_failed orders can be reattempted.',
                ]);
            }

            $lockedOrder->update([
                'delivery_status' => OrderDeliveryStatus::OutForDelivery,
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition(
                $lockedOrder,
                'delivery',
                OrderDeliveryStatus::DeliveryFailed->value,
                OrderDeliveryStatus::OutForDelivery->value,
                $actor,
                $notes ?? 'Delivery reattempt started',
            );

            $attempt = $this->nextAttemptNumber($lockedOrder->id, current: false);
            OrderDeliveryHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'delivery_partner_id' => $lockedOrder->assigned_delivery_partner_id,
                'attempt_number' => $attempt,
                'event_type' => 'reattempt',
                'notes' => $notes ?? "Delivery reattempt #{$attempt}",
                'actor_user_id' => $actor->id,
            ]);

            return ['order' => $lockedOrder->fresh(['serviceArea.area']), 'attempt' => $attempt];
        }, 5);

        $updated = $result['order'];
        $this->auditLogger->log(
            action: 'orders.delivery_reattempted',
            subject: $updated,
            targetLabel: $updated->order_code,
            newState: ['delivery_status' => $updated->delivery_status->value],
            reason: $notes,
        );

        $this->notifyPartnerReattempt($updated, (int) $result['attempt']);

        return $updated;
    }

    public function initiateReturnToStore(User $actor, Order $order, ?string $notes = null): OrderReturn
    {
        if (! Gate::forUser($actor)->allows('actAsAssignedPartner', $order) && ! Gate::forUser($actor)->allows('manageReturns', $order)) {
            Gate::forUser($actor)->authorize('assignDelivery', $order);
        }

        $result = DB::transaction(function () use ($actor, $order, $notes): array {
            $lockedOrder = Order::query()->whereKey($order->id)->with('items')->lockForUpdate()->firstOrFail();

            if ($lockedOrder->delivery_status !== OrderDeliveryStatus::DeliveryFailed) {
                throw ValidationException::withMessages([
                    'order' => 'Return to store can only be initiated after a failed delivery.',
                ]);
            }

            $existingReturn = OrderReturn::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->first();
            if ($existingReturn !== null) {
                return ['return' => $existingReturn, 'order' => $lockedOrder, 'refund_pct' => 0, 'failure_reason' => null, 'created' => false];
            }

            $returnCode = $this->sequences->nextCode('order_return_code', 'NB-RET-', 5);
            $orderReturn = OrderReturn::query()->create([
                'return_code' => $returnCode,
                'order_id' => $lockedOrder->id,
                'local_store_id' => $lockedOrder->assigned_store_id,
                'status' => OrderReturnStatus::PendingReceipt,
                'initiated_by' => $actor->id,
                'initiated_at' => now(),
                'notes' => $notes,
            ]);

            foreach ($lockedOrder->items as $item) {
                OrderReturnItem::query()->create([
                    'order_return_id' => $orderReturn->id,
                    'order_id' => $lockedOrder->id,
                    'order_item_id' => $item->id,
                    'dispatched_quantity' => $item->quantity,
                    'cumulative_received_quantity' => '0.000',
                    'cumulative_sellable_quantity' => '0.000',
                    'cumulative_damaged_quantity' => '0.000',
                ]);
            }

            $prevOrderStatus = $lockedOrder->order_status->value;
            $lockedOrder->update([
                'delivery_status' => OrderDeliveryStatus::ReturnToStore,
                'order_status' => OrderStatus::ReturnPending,
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($lockedOrder, 'delivery', OrderDeliveryStatus::DeliveryFailed->value, OrderDeliveryStatus::ReturnToStore->value, $actor, $notes ?? 'Returning to store');
            $this->lifecycle->recordTransition($lockedOrder, 'order', $prevOrderStatus, OrderStatus::ReturnPending->value, $actor, $notes ?? 'Return to store initiated');

            $attempt = $this->nextAttemptNumber($lockedOrder->id, current: true);
            OrderDeliveryHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'delivery_partner_id' => $lockedOrder->assigned_delivery_partner_id,
                'attempt_number' => $attempt,
                'event_type' => 'return_to_store',
                'notes' => $notes,
                'actor_user_id' => $actor->id,
            ]);

            $latestFailure = OrderDeliveryHistory::query()
                ->where('order_id', $lockedOrder->id)
                ->where('event_type', 'delivery_failed')
                ->whereNotNull('failure_reason')
                ->orderByDesc('id')
                ->first();

            $pct = $latestFailure?->failure_reason !== null
                ? $this->refundPolicyService->percentageForFailureReason($latestFailure->failure_reason)
                : 0;

            return [
                'return' => $orderReturn->fresh('items'),
                'order' => $lockedOrder->fresh(),
                'refund_pct' => $pct,
                'failure_reason' => $latestFailure?->failure_reason,
                'created' => true,
            ];
        }, 5);

        if ($result['created']) {
            $paidPayments = OrderPayment::query()
                ->where('order_id', $result['order']->id)
                ->where('captured_amount_paise', '>', 0)
                ->where('status', 'paid')
                ->orderByDesc('id')
                ->get();

            if ($paidPayments->isNotEmpty()) {
                $order = $result['order'];
                $productNetSubtotalPaise = $order->merchandiseNetPaise();
                $refundableDeliveryChargePaise = intdiv(((int) $order->delivery_charge_paise * $result['refund_pct']) + 50, 100);
                $eligibleRefundPaise = $productNetSubtotalPaise + $refundableDeliveryChargePaise;

                $alreadyCommittedPaise = (int) OrderRefund::query()
                    ->whereIn('order_payment_id', $paidPayments->modelKeys())
                    ->whereIn('status', [
                        OrderRefundStatus::Pending->value,
                        OrderRefundStatus::Approved->value,
                        OrderRefundStatus::Processing->value,
                        OrderRefundStatus::ReconciliationRequired->value,
                        OrderRefundStatus::Processed->value,
                    ])
                    ->sum('amount_paise');

                $remainingRefundablePaise = max(0, (int) $paidPayments->sum('captured_amount_paise') - $alreadyCommittedPaise);
                $refundAmount = min($eligibleRefundPaise, $remainingRefundablePaise);

                if ($refundAmount > 0) {
                    $reasonLabel = $result['failure_reason']?->label() ?? 'Delivery failure';
                    $this->refundService->requestRefund(
                        actor: $actor,
                        order: $order,
                        amountPaise: $refundAmount,
                        reason: "Return-to-store refund (100% product + {$result['refund_pct']}% delivery charge) for {$reasonLabel}",
                        triggerType: 'delivery_failure',
                        idempotencyKey: 'delivery-fail-refund-'.$order->id,
                        enforcePermission: false,
                    );
                }
            }
        }

        if ($result['created']) {
            $this->auditLogger->log(
                action: 'orders.return_initiated',
                subject: $result['return'],
                targetLabel: "{$result['order']->order_code} / {$result['return']->return_code}",
                newState: [
                    'order_status' => OrderStatus::ReturnPending->value,
                    'delivery_status' => OrderDeliveryStatus::ReturnToStore->value,
                ],
                reason: $notes,
            );

            $this->notifyPartnerReturnToStore($result['order'], $result['return']);
        }

        return $result['return'];
    }

    private function notifyPartnerAssignment(Order $order, DeliveryPartner $partner, string $mode): void
    {
        $userId = (int) ($partner->user_id ?? $partner->user?->id ?? 0);
        if ($userId <= 0) {
            return;
        }

        $area = (string) ($order->delivery_address_snapshot['area_name'] ?? $order->serviceArea?->area?->name ?? '');
        $slot = $order->delivery_slot instanceof \App\Enums\DeliverySlot
            ? $order->delivery_slot
            : (is_string($order->delivery_slot) ? \App\Enums\DeliverySlot::tryFrom($order->delivery_slot) : null);
        $slotText = $slot !== null ? trim($slot->label().($slot->window() !== '' ? ' ('.$slot->window().')' : '')) : '';
        $parts = array_filter([
            "Order {$order->order_code}",
            $area !== '' ? $area : null,
            $slotText !== '' ? $slotText : null,
        ]);

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::DeliveryAssigned,
            title: 'New delivery assigned',
            message: implode(' · ', $parts),
            actionUrl: route('admin.partner.deliveries.show', $order),
            relatedType: Order::class,
            relatedId: $order->id,
            meta: [
                'order_code' => $order->order_code,
                'partner_id' => $partner->id,
                'assignment_mode' => $mode,
                'assigned_at' => now()->toIso8601String(),
                'delivery_slot' => $slot?->value,
                'scheduled_delivery_date' => $order->scheduled_delivery_date?->toDateString(),
            ],
            dedupeKey: 'delivery.assigned:'.$order->id.':'.$partner->id,
            recipientUserIds: [$userId],
        );
    }

    private function notifyPartnerOutForDelivery(Order $order): void
    {
        $partnerId = (int) ($order->assigned_delivery_partner_id ?? 0);
        if ($partnerId <= 0) {
            return;
        }

        $partner = DeliveryPartner::query()->with('user')->find($partnerId);
        $userId = (int) ($partner?->user_id ?? $partner?->user?->id ?? 0);
        if ($userId <= 0) {
            return;
        }

        $area = (string) ($order->delivery_address_snapshot['area_name'] ?? $order->serviceArea?->area?->name ?? '');
        $slot = $order->delivery_slot instanceof \App\Enums\DeliverySlot
            ? $order->delivery_slot
            : (is_string($order->delivery_slot) ? \App\Enums\DeliverySlot::tryFrom($order->delivery_slot) : null);
        $slotText = $slot !== null ? trim($slot->label().($slot->window() !== '' ? ' ('.$slot->window().')' : '')) : '';
        $parts = array_filter([
            "Order {$order->order_code}",
            $area !== '' ? $area : null,
            $slotText !== '' ? $slotText : null,
        ]);

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::DeliveryOutForDelivery,
            title: 'Out for delivery',
            message: implode(' · ', $parts).' is out for delivery. Please pick it up.',
            actionUrl: route('admin.partner.deliveries.show', $order),
            relatedType: Order::class,
            relatedId: $order->id,
            meta: [
                'order_code' => $order->order_code,
                'partner_id' => $partnerId,
                'dispatched_at' => $order->dispatched_at?->toIso8601String() ?? now()->toIso8601String(),
                'delivery_slot' => $slot?->value,
                'scheduled_delivery_date' => $order->scheduled_delivery_date?->toDateString(),
            ],
            dedupeKey: 'delivery.out_for_delivery:'.$order->id.':'.($order->dispatched_at?->timestamp ?? 1),
            recipientUserIds: [$userId],
        );
    }

    private function notifyPartnerReattempt(Order $order, int $attempt): void
    {
        $partnerId = (int) ($order->assigned_delivery_partner_id ?? 0);
        if ($partnerId <= 0) {
            return;
        }

        $partner = DeliveryPartner::query()->with('user')->find($partnerId);
        $userId = (int) ($partner?->user_id ?? $partner?->user?->id ?? 0);
        if ($userId <= 0) {
            return;
        }

        $area = (string) ($order->delivery_address_snapshot['area_name'] ?? $order->serviceArea?->area?->name ?? '');
        $slot = $order->delivery_slot instanceof \App\Enums\DeliverySlot
            ? $order->delivery_slot
            : (is_string($order->delivery_slot) ? \App\Enums\DeliverySlot::tryFrom($order->delivery_slot) : null);
        $slotText = $slot !== null ? trim($slot->label().($slot->window() !== '' ? ' ('.$slot->window().')' : '')) : '';
        $parts = array_filter([
            "Order {$order->order_code}",
            $area !== '' ? $area : null,
            $slotText !== '' ? $slotText : null,
        ]);

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::DeliveryReattempt,
            title: 'Delivery reattempt',
            message: implode(' · ', $parts).' is back out for delivery. Please deliver again.',
            actionUrl: route('admin.partner.deliveries.show', $order),
            relatedType: Order::class,
            relatedId: $order->id,
            meta: [
                'order_code' => $order->order_code,
                'partner_id' => $partnerId,
                'attempt_number' => $attempt,
                'delivery_slot' => $slot?->value,
                'scheduled_delivery_date' => $order->scheduled_delivery_date?->toDateString(),
            ],
            dedupeKey: 'delivery.reattempt:'.$order->id.':'.$attempt,
            recipientUserIds: [$userId],
        );
    }

    private function notifyPartnerReturnToStore(Order $order, OrderReturn $orderReturn): void
    {
        $partnerId = (int) ($order->assigned_delivery_partner_id ?? 0);
        if ($partnerId <= 0) {
            return;
        }

        $partner = DeliveryPartner::query()->with('user')->find($partnerId);
        $userId = (int) ($partner?->user_id ?? $partner?->user?->id ?? 0);
        if ($userId <= 0) {
            return;
        }

        $storeName = trim((string) ($order->assignedStore?->name ?? 'the store'));

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::DeliveryReturnToStore,
            title: 'Return to store',
            message: "Order {$order->order_code} is being returned. Please bring it back to {$storeName}.",
            actionUrl: route('admin.partner.deliveries.show', $order),
            relatedType: Order::class,
            relatedId: $order->id,
            meta: [
                'order_code' => $order->order_code,
                'partner_id' => $partnerId,
                'order_return_id' => $orderReturn->id,
                'store_name' => $storeName,
            ],
            dedupeKey: 'delivery.return_to_store:'.$order->id.':'.$orderReturn->id,
            recipientUserIds: [$userId],
        );
    }

    private function notifyPartnerUnassigned(Order $order, DeliveryPartner $previousPartner, int $newPartnerId): void
    {
        $userId = (int) ($previousPartner->user_id ?? $previousPartner->user?->id ?? 0);
        if ($userId <= 0) {
            return;
        }

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::DeliveryAssigned,
            title: 'Delivery unassigned',
            message: "Order {$order->order_code} was unassigned from you.",
            actionUrl: route('admin.partner.deliveries'),
            relatedType: Order::class,
            relatedId: $order->id,
            meta: [
                'order_code' => $order->order_code,
                'partner_id' => $previousPartner->id,
                'new_partner_id' => $newPartnerId,
                'unassigned_at' => now()->toIso8601String(),
            ],
            dedupeKey: 'delivery.unassigned:'.$order->id.':'.$previousPartner->id.':'.$newPartnerId,
            recipientUserIds: [$userId],
        );
    }

    private function authorizeDeliveryExecution(User $actor, Order $order): void
    {
        if (Gate::forUser($actor)->allows('actAsAssignedPartner', $order)) {
            return;
        }

        Gate::forUser($actor)->authorize('update', $order);
    }

    private function nextAttemptNumber(int $orderId, bool $current): int
    {
        $max = (int) OrderDeliveryHistory::query()
            ->where('order_id', $orderId)
            ->max('attempt_number');

        if ($max <= 0) {
            return 1;
        }

        return $current ? $max : $max + 1;
    }
}
