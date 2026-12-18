<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AdminNotificationType;
use App\Enums\CouponRedemptionStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\OrderRefundEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderRefundService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly PaymentGatewayInterface $gateway,
        private readonly OrderLifecycleService $lifecycle,
        private readonly AuditLogger $auditLogger,
        private readonly CouponRedemptionService $couponRedemptions,
        private readonly OrderMerchandiseRefundAccounting $merchandiseAccounting,
    ) {}

    /**
     * @param  list<array{order_item_id: int, amount_paise: int, qty_milli?: int}>|null  $itemAllocations
     */
    public function requestRefund(
        User $actor,
        Order $order,
        int $amountPaise,
        string $reason,
        string $triggerType,
        string $idempotencyKey,
        bool $enforcePermission = true,
        ?array $itemAllocations = null,
    ): OrderRefund {
        if ($enforcePermission) {
            Gate::forUser($actor)->authorize('createRefund', $order);
        }

        return $this->createRefundRecord(
            $actor,
            $order,
            null,
            $amountPaise,
            $reason,
            $triggerType,
            $idempotencyKey,
            $itemAllocations,
        );
    }

    public function createSystemReservationFailureRefund(User $actor, Order $order, OrderPayment $payment): OrderRefund
    {
        $refund = $this->createRefundRecord(
            actor: $actor,
            order: $order,
            payment: $payment,
            amountPaise: (int) $payment->captured_amount_paise,
            reason: 'Automatic refund request: inventory reservation failed after payment capture.',
            triggerType: 'reservation_failure',
            idempotencyKey: 'auto-res-fail-'.$order->id.'-'.$payment->id,
        );

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::RefundReservationFailure,
            title: 'Reservation failure refund',
            message: "Automatic refund {$refund->refund_reference} requested for order {$order->order_code} after inventory reservation failure.",
            actionUrl: route('admin.refunds.index'),
            relatedType: OrderRefund::class,
            relatedId: $refund->id,
            meta: [
                'order_id' => $order->id,
                'order_code' => $order->order_code,
                'refund_reference' => $refund->refund_reference,
            ],
            dedupeKey: 'refund.reservation_failure:'.$refund->id,
        );

        return $refund;
    }

    public function createMismatchRefundRequest(User $actor, Order $order, OrderPayment $payment, string $notes): OrderRefund
    {
        return $this->createRefundRecord(
            actor: $actor,
            order: $order,
            payment: $payment,
            amountPaise: (int) $payment->captured_amount_paise,
            reason: 'Payment amount mismatch refund: '.$notes,
            triggerType: 'payment_mismatch',
            idempotencyKey: 'mismatch-refund-'.$payment->id,
        );
    }

    /**
     * @param  list<array{order_item_id: int, amount_paise: int, qty_milli?: int}>|null  $itemAllocations
     */
    private function createRefundRecord(
        User $actor,
        Order $order,
        ?OrderPayment $payment,
        int $amountPaise,
        string $reason,
        string $triggerType,
        string $idempotencyKey,
        ?array $itemAllocations = null,
    ): OrderRefund {
        $cleanKey = trim($idempotencyKey);
        $cleanReason = trim($reason);

        if ($cleanKey === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Refund reason is required.']);
        }
        if ($amountPaise <= 0) {
            throw ValidationException::withMessages(['amount_paise' => 'Refund amount must be greater than zero.']);
        }

        $payloadHash = hash('sha256', (string) json_encode([
            'order_id' => $order->id,
            'amount_paise' => $amountPaise,
            'trigger_type' => $triggerType,
            'reason' => $cleanReason,
            'item_allocations' => $itemAllocations,
        ]));

        $result = DB::transaction(function () use ($actor, $order, $payment, $amountPaise, $cleanReason, $triggerType, $cleanKey, $payloadHash, $itemAllocations): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = OrderRefund::query()
                ->where('order_id', $lockedOrder->id)
                ->where('idempotency_key', $cleanKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->payload_hash !== $payloadHash) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Refund idempotency key already used with a different payload.',
                    ]);
                }

                return ['refund' => $existing, 'replayed' => true];
            }

            $targetPayment = $payment ?? OrderPayment::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', [OrderPaymentRecordStatus::Paid->value, OrderPaymentRecordStatus::ReconciliationRequired->value])
                ->where('captured_amount_paise', '>', 0)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($targetPayment === null) {
                throw ValidationException::withMessages([
                    'order' => 'No captured payment found to refund.',
                ]);
            }

            $committedPaise = (int) OrderRefund::query()
                ->where('order_payment_id', $targetPayment->id)
                ->whereIn('status', [
                    OrderRefundStatus::Pending->value,
                    OrderRefundStatus::Approved->value,
                    OrderRefundStatus::Processing->value,
                    OrderRefundStatus::ReconciliationRequired->value,
                    OrderRefundStatus::Processed->value,
                ])
                ->lockForUpdate()
                ->sum('amount_paise');

            if (($committedPaise + $amountPaise) > (int) $targetPayment->captured_amount_paise) {
                throw ValidationException::withMessages([
                    'amount_paise' => 'Requested refund exceeds remaining refundable captured amount.',
                ]);
            }

            $items = $this->merchandiseAccounting->lockOrderItems($lockedOrder);
            $allocations = $this->merchandiseAccounting->resolveRefundAllocations($items, $amountPaise, $itemAllocations);

            $refundReference = $this->sequences->nextCode('refund_reference', 'NB-REF-', 5);
            $refund = OrderRefund::query()->create([
                'refund_reference' => $refundReference,
                'order_id' => $lockedOrder->id,
                'order_payment_id' => $targetPayment->id,
                'status' => OrderRefundStatus::Pending,
                'amount_paise' => $amountPaise,
                'reason' => $cleanReason,
                'trigger_type' => $triggerType,
                'gateway' => $targetPayment->gateway,
                'is_sandbox' => $targetPayment->is_sandbox,
                'idempotency_key' => $cleanKey,
                'payload_hash' => $payloadHash,
                'requested_by' => $actor->id,
            ]);

            OrderRefundEvent::query()->create([
                'order_refund_id' => $refund->id,
                'event_type' => 'requested',
                'from_status' => null,
                'to_status' => OrderRefundStatus::Pending->value,
                'notes' => $cleanReason,
                'actor_user_id' => $actor->id,
            ]);

            if ($allocations !== []) {
                $this->merchandiseAccounting->applyRefundAllocations($refund, $items, $allocations);
            }

            return ['refund' => $refund->fresh(['allocations']), 'replayed' => false];
        }, 5);

        if (! $result['replayed']) {
            $this->auditLogger->log(
                action: 'orders.refund_requested',
                subject: $result['refund'],
                targetLabel: "{$order->order_code} / {$result['refund']->refund_reference}",
                newState: [
                    'status' => $result['refund']->status->value,
                    'amount_paise' => $result['refund']->amount_paise,
                    'trigger_type' => $triggerType,
                ],
                reason: $cleanReason,
            );
        }

        return $result['refund'];
    }

    /**
     * @param  array<string, mixed>  $gatewayOptions
     */
    public function approveAndProcessRefund(User $actor, OrderRefund $refund, array $gatewayOptions = [], bool $enforcePermission = true): OrderRefund
    {
        if ($enforcePermission) {
            Gate::forUser($actor)->authorize('approveRefund', $refund->order);
        }

        $updated = DB::transaction(function () use ($actor, $refund, $gatewayOptions): OrderRefund {
            $lockedRefund = OrderRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($lockedRefund->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = OrderPayment::query()->whereKey($lockedRefund->order_payment_id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->status === OrderRefundStatus::Processed) {
                return $lockedRefund;
            }

            if ($lockedRefund->status === OrderRefundStatus::ReconciliationRequired) {
                throw ValidationException::withMessages([
                    'refund' => 'Refund status is uncertain (reconciliation_required). Reconcile with gateway before retrying.',
                ]);
            }

            if ($lockedRefund->status === OrderRefundStatus::Rejected) {
                throw ValidationException::withMessages([
                    'refund' => 'Rejected refund requests cannot be processed.',
                ]);
            }

            $fromStatus = $lockedRefund->status->value;
            $attempt = $lockedRefund->retry_count + 1;
            $attemptIdempotencyKey = $lockedRefund->refund_reference.'-attempt-'.$attempt;

            $lockedRefund->update([
                'status' => OrderRefundStatus::Processing,
                'approved_by' => $lockedRefund->approved_by ?? $actor->id,
                'approved_at' => $lockedRefund->approved_at ?? now(),
                'retry_count' => $attempt,
            ]);

            OrderRefundEvent::query()->create([
                'order_refund_id' => $lockedRefund->id,
                'event_type' => 'processing',
                'from_status' => $fromStatus,
                'to_status' => OrderRefundStatus::Processing->value,
                'notes' => "Gateway refund attempt #{$attempt}",
                'actor_user_id' => $actor->id,
            ]);

            $gatewayResp = $this->gateway->refundPayment($lockedRefund, $lockedPayment, $attemptIdempotencyKey, $gatewayOptions);

            if ($gatewayResp['status'] === 'processed') {
                $lockedRefund->update([
                    'status' => OrderRefundStatus::Processed,
                    'gateway_refund_id' => $gatewayResp['gateway_refund_id'],
                    'processed_at' => now(),
                    'failure_reason' => null,
                ]);

                OrderRefundEvent::query()->create([
                    'order_refund_id' => $lockedRefund->id,
                    'event_type' => 'processed',
                    'from_status' => OrderRefundStatus::Processing->value,
                    'to_status' => OrderRefundStatus::Processed->value,
                    'gateway_refund_id' => $gatewayResp['gateway_refund_id'],
                    'raw_payload' => $gatewayResp['raw_payload'],
                    'actor_user_id' => $actor->id,
                ]);

                $this->syncOrderRefundedPaymentStatus($lockedOrder, $lockedPayment, $actor);
            } elseif ($gatewayResp['status'] === 'uncertain') {
                $lockedRefund->update([
                    'status' => OrderRefundStatus::ReconciliationRequired,
                    'failure_reason' => $gatewayResp['failure_reason'],
                ]);

                OrderRefundEvent::query()->create([
                    'order_refund_id' => $lockedRefund->id,
                    'event_type' => 'uncertain_timeout',
                    'from_status' => OrderRefundStatus::Processing->value,
                    'to_status' => OrderRefundStatus::ReconciliationRequired->value,
                    'raw_payload' => $gatewayResp['raw_payload'],
                    'notes' => $gatewayResp['failure_reason'],
                    'actor_user_id' => $actor->id,
                ]);
            } else {
                $lockedRefund->update([
                    'status' => OrderRefundStatus::Failed,
                    'failure_reason' => $gatewayResp['failure_reason'],
                ]);

                OrderRefundEvent::query()->create([
                    'order_refund_id' => $lockedRefund->id,
                    'event_type' => 'failed',
                    'from_status' => OrderRefundStatus::Processing->value,
                    'to_status' => OrderRefundStatus::Failed->value,
                    'raw_payload' => $gatewayResp['raw_payload'],
                    'notes' => $gatewayResp['failure_reason'],
                    'actor_user_id' => $actor->id,
                ]);

                $this->merchandiseAccounting->reverseRefundAllocations($lockedRefund);
            }

            return $lockedRefund->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.refund_processed',
            subject: $updated,
            targetLabel: $updated->refund_reference,
            newState: [
                'status' => $updated->status->value,
                'gateway_refund_id' => $updated->gateway_refund_id,
                'retry_count' => $updated->retry_count,
            ],
            reason: $updated->failure_reason,
        );

        if ($updated->status === OrderRefundStatus::ReconciliationRequired) {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::RefundUncertain,
                title: 'Uncertain refund status',
                message: "Refund {$updated->refund_reference} needs gateway reconciliation.",
                actionUrl: route('admin.refunds.index'),
                relatedType: OrderRefund::class,
                relatedId: $updated->id,
                meta: [
                    'order_id' => $updated->order_id,
                    'failure_reason' => $updated->failure_reason,
                ],
                dedupeKey: 'refund.uncertain:'.$updated->id.':'.$updated->retry_count,
            );
        }

        return $updated;
    }

    public function reconcileUncertainRefund(User $actor, OrderRefund $refund): OrderRefund
    {
        Gate::forUser($actor)->authorize('approveRefund', $refund->order);

        $updated = DB::transaction(function () use ($actor, $refund): OrderRefund {
            $lockedRefund = OrderRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($lockedRefund->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = OrderPayment::query()->whereKey($lockedRefund->order_payment_id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->status !== OrderRefundStatus::ReconciliationRequired) {
                throw ValidationException::withMessages([
                    'refund' => 'Only refunds in reconciliation_required status can be reconciled.',
                ]);
            }

            $statusResp = $this->gateway->fetchRefundStatus($lockedRefund);

            if ($statusResp['status'] === 'processed') {
                $lockedRefund->update([
                    'status' => OrderRefundStatus::Processed,
                    'gateway_refund_id' => $statusResp['gateway_refund_id'],
                    'processed_at' => now(),
                    'failure_reason' => null,
                ]);
                OrderRefundEvent::query()->create([
                    'order_refund_id' => $lockedRefund->id,
                    'event_type' => 'reconciled_processed',
                    'from_status' => OrderRefundStatus::ReconciliationRequired->value,
                    'to_status' => OrderRefundStatus::Processed->value,
                    'gateway_refund_id' => $statusResp['gateway_refund_id'],
                    'raw_payload' => $statusResp['raw_payload'],
                    'actor_user_id' => $actor->id,
                ]);
                $this->syncOrderRefundedPaymentStatus($lockedOrder, $lockedPayment, $actor);
            } else {
                $lockedRefund->update([
                    'status' => OrderRefundStatus::Failed,
                    'failure_reason' => $statusResp['failure_reason'] ?? 'Gateway confirmed refund failed.',
                ]);
                OrderRefundEvent::query()->create([
                    'order_refund_id' => $lockedRefund->id,
                    'event_type' => 'reconciled_failed',
                    'from_status' => OrderRefundStatus::ReconciliationRequired->value,
                    'to_status' => OrderRefundStatus::Failed->value,
                    'raw_payload' => $statusResp['raw_payload'],
                    'actor_user_id' => $actor->id,
                ]);
                $this->merchandiseAccounting->reverseRefundAllocations($lockedRefund);
            }

            return $lockedRefund->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.refund_reconciled',
            subject: $updated,
            targetLabel: $updated->refund_reference,
            newState: ['status' => $updated->status->value],
        );

        return $updated;
    }

    public function rejectRefund(User $actor, OrderRefund $refund, string $reason): OrderRefund
    {
        Gate::forUser($actor)->authorize('approveRefund', $refund->order);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Rejection reason is required.']);
        }

        $updated = DB::transaction(function () use ($actor, $refund, $cleanReason): OrderRefund {
            $lockedRefund = OrderRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedRefund->status, [OrderRefundStatus::Pending, OrderRefundStatus::Failed], true)) {
                throw ValidationException::withMessages([
                    'refund' => 'Only pending or failed refund requests can be rejected.',
                ]);
            }

            $fromStatus = $lockedRefund->status->value;
            $lockedRefund->update([
                'status' => OrderRefundStatus::Rejected,
                'failure_reason' => $cleanReason,
            ]);

            OrderRefundEvent::query()->create([
                'order_refund_id' => $lockedRefund->id,
                'event_type' => 'rejected',
                'from_status' => $fromStatus,
                'to_status' => OrderRefundStatus::Rejected->value,
                'notes' => $cleanReason,
                'actor_user_id' => $actor->id,
            ]);

            $this->merchandiseAccounting->reverseRefundAllocations($lockedRefund);

            return $lockedRefund->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.refund_rejected',
            subject: $updated,
            targetLabel: $updated->refund_reference,
            newState: ['status' => $updated->status->value],
            reason: $cleanReason,
        );

        return $updated;
    }

    private function syncOrderRefundedPaymentStatus(Order $order, OrderPayment $payment, User $actor): void
    {
        $totalProcessed = (int) OrderRefund::query()
            ->where('order_payment_id', $payment->id)
            ->where('status', OrderRefundStatus::Processed->value)
            ->sum('amount_paise');

        $previous = $order->payment_status->value;
        $next = $totalProcessed >= (int) $payment->captured_amount_paise
            ? OrderPaymentStatus::Refunded
            : OrderPaymentStatus::PartiallyRefunded;

        if ($previous !== $next->value) {
            $order->update([
                'payment_status' => $next,
                'updated_by' => $actor->id,
            ]);
            $this->lifecycle->recordTransition($order, 'payment', $previous, $next->value, $actor, 'Refund processed');
        }

        if ($next === OrderPaymentStatus::Refunded) {
            $redeemedClaims = CouponRedemption::query()
                ->where('order_id', $order->id)
                ->where('status', CouponRedemptionStatus::Redeemed->value)
                ->orderBy('id')
                ->get();
            foreach ($redeemedClaims as $claim) {
                $this->couponRedemptions->restore($claim);
            }
        }

        if (
            $next === OrderPaymentStatus::Refunded
            && $order->inventory_deducted_at === null
            && in_array($order->reservation_status, [OrderReservationStatus::Unreserved, OrderReservationStatus::Released], true)
            && ! in_array($order->order_status, [OrderStatus::Cancelled, OrderStatus::Completed, OrderStatus::ReturnedToStore], true)
        ) {
            $prevOrderStatus = $order->order_status->value;
            $prevDeliveryStatus = $order->delivery_status->value;
            $prevPartnerId = $order->assigned_delivery_partner_id;
            $cancelReason = 'Cancelled automatically after full refund (no active inventory reservation).';

            $order->update([
                'order_status' => OrderStatus::Cancelled,
                'delivery_status' => OrderDeliveryStatus::Cancelled,
                'assigned_delivery_partner_id' => null,
                'cancelled_at' => $order->cancelled_at ?? now(),
                'cancelled_by' => $order->cancelled_by ?? $actor->id,
                'cancellation_reason' => $order->cancellation_reason ?? $cancelReason,
                'updated_by' => $actor->id,
            ]);

            $this->lifecycle->recordTransition($order, 'order', $prevOrderStatus, OrderStatus::Cancelled->value, $actor, $cancelReason);
            $this->lifecycle->recordTransition($order, 'delivery', $prevDeliveryStatus, OrderDeliveryStatus::Cancelled->value, $actor, $cancelReason);

            if ($prevPartnerId !== null) {
                OrderAssignmentHistory::query()->create([
                    'order_id' => $order->id,
                    'assignment_type' => 'partner',
                    'previous_partner_id' => $prevPartnerId,
                    'new_partner_id' => null,
                    'selection_mode' => 'system',
                    'reason' => $cancelReason,
                    'actor_user_id' => $actor->id,
                ]);
            }
        }
    }
}
