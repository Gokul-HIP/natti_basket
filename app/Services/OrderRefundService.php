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
use App\Enums\RefundDestination;
use App\Enums\WalletTransactionSource;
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
use Throwable;

/**
 * Refund lifecycle: requested (pending) → processing → processed | failed | reconciliation_required.
 *
 * The gateway is never called inside a database transaction. A refund is first committed as
 * "processing" together with the idempotency key that is sent to the gateway, then the gateway
 * is called, then the outcome is settled in a second transaction. If the settle step never runs,
 * the refund stays "processing" and can only be settled by reconcile (gateway lookup) or a
 * webhook — never by a blind retry.
 */
class OrderRefundService
{
    /**
     * A refund the gateway cannot find is only treated as failed once its last attempt is older
     * than this, so a request still in flight at the gateway is never mistaken for a failure.
     */
    public const UNCERTAIN_SETTLE_MINUTES = 15;

    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly PaymentGatewayInterface $gateway,
        private readonly OrderLifecycleService $lifecycle,
        private readonly AuditLogger $auditLogger,
        private readonly CouponRedemptionService $couponRedemptions,
        private readonly OrderMerchandiseRefundAccounting $merchandiseAccounting,
        private readonly WalletService $wallets,
        private readonly OrderCashbackService $cashback,
        private readonly ReferralService $referrals,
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
        string $destination = 'original_method',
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
            $destination,
        );
    }

    /**
     * Remaining amount that can still be requested against the order's captured payment.
     */
    public function refundableRemainingPaise(Order $order): int
    {
        $payments = OrderPayment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [OrderPaymentRecordStatus::Paid->value, OrderPaymentRecordStatus::ReconciliationRequired->value])
            ->where('captured_amount_paise', '>', 0)
            ->get();

        return (int) $payments->sum(fn (OrderPayment $payment): int => max(0, (int) $payment->captured_amount_paise - $this->reservedPaise($payment)));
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

        $otherTenders = OrderPayment::query()
            ->where('order_id', $order->id)
            ->whereKeyNot($payment->id)
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('captured_amount_paise', '>', 0)
            ->orderBy('id')
            ->get();
        foreach ($otherTenders as $otherTender) {
            $this->createRefundRecord(
                actor: $actor,
                order: $order,
                payment: $otherTender,
                amountPaise: (int) $otherTender->captured_amount_paise,
                reason: 'Automatic refund request: inventory reservation failed after payment capture.',
                triggerType: 'reservation_failure',
                idempotencyKey: 'auto-res-fail-'.$order->id.'-'.$otherTender->id,
            );
        }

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
        string $destination = 'original_method',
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

        $refundDestination = RefundDestination::tryFrom($destination);
        if ($refundDestination === null) {
            throw ValidationException::withMessages(['destination' => 'Unknown refund destination.']);
        }

        $hashPayload = [
            'order_id' => $order->id,
            'amount_paise' => $amountPaise,
            'trigger_type' => $triggerType,
            'reason' => $cleanReason,
            'item_allocations' => $itemAllocations,
        ];
        if ($refundDestination === RefundDestination::Wallet) {
            $hashPayload['destination'] = $refundDestination->value;
        }
        $payloadHash = hash('sha256', (string) json_encode($hashPayload));

        $result = DB::transaction(function () use ($actor, $order, $payment, $amountPaise, $cleanReason, $triggerType, $cleanKey, $payloadHash, $itemAllocations, $refundDestination): array {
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

            $targets = $this->resolveRefundTargets($lockedOrder, $payment, $amountPaise, $refundDestination);

            $items = $this->merchandiseAccounting->lockOrderItems($lockedOrder);
            $allocations = $this->merchandiseAccounting->resolveRefundAllocations($items, $amountPaise, $itemAllocations);

            $primary = null;
            foreach ($targets as $index => $target) {
                /** @var OrderPayment $targetPayment */
                $targetPayment = $target['payment'];
                $toWallet = $target['destination'] === RefundDestination::Wallet;

                $refund = OrderRefund::query()->create([
                    'refund_reference' => $this->sequences->nextCode('refund_reference', 'NB-REF-', 5),
                    'order_id' => $lockedOrder->id,
                    'order_payment_id' => $targetPayment->id,
                    'status' => OrderRefundStatus::Pending,
                    'amount_paise' => $target['amount_paise'],
                    'reason' => $cleanReason,
                    'trigger_type' => $triggerType,
                    'destination' => $target['destination'],
                    'gateway' => $toWallet ? 'wallet' : $targetPayment->gateway,
                    'is_sandbox' => $toWallet ? false : $targetPayment->is_sandbox,
                    'idempotency_key' => $index === 0 ? $cleanKey : substr($cleanKey, 0, 60).'-s'.$index,
                    'payload_hash' => $payloadHash,
                    'requested_by' => $actor->id,
                ]);

                OrderRefundEvent::query()->create([
                    'order_refund_id' => $refund->id,
                    'event_type' => 'requested',
                    'from_status' => null,
                    'to_status' => OrderRefundStatus::Pending->value,
                    'source' => 'request',
                    'notes' => $cleanReason,
                    'actor_user_id' => $actor->id,
                ]);

                if ($index === 0) {
                    $primary = $refund;
                    if ($allocations !== []) {
                        $this->merchandiseAccounting->applyRefundAllocations($refund, $items, $allocations);
                    }
                }
            }

            return ['refund' => $primary->fresh(['allocations']), 'replayed' => false];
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
                    'destination' => $refundDestination->value,
                ],
                reason: $cleanReason,
            );
        }

        return $result['refund'];
    }

    /**
     * Which captured tender(s) a refund draws from. Without an explicit payment the gateway tender is used first and
     * the wallet tender covers the rest; the wallet-paid part always goes back to the wallet.
     *
     * @return list<array{payment: OrderPayment, amount_paise: int, destination: RefundDestination}>
     *
     * @throws ValidationException
     */
    private function resolveRefundTargets(Order $order, ?OrderPayment $payment, int $amountPaise, RefundDestination $destination): array
    {
        $exceeds = ValidationException::withMessages([
            'amount_paise' => 'Requested refund exceeds remaining refundable captured amount.',
        ]);

        if ($payment !== null) {
            $locked = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (($this->reservedPaise($locked, lock: true) + $amountPaise) > (int) $locked->captured_amount_paise) {
                throw $exceeds;
            }

            return [[
                'payment' => $locked,
                'amount_paise' => $amountPaise,
                'destination' => $locked->gateway === 'wallet' ? RefundDestination::Wallet : $destination,
            ]];
        }

        $payments = OrderPayment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [OrderPaymentRecordStatus::Paid->value, OrderPaymentRecordStatus::ReconciliationRequired->value])
            ->where('captured_amount_paise', '>', 0)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        if ($payments->isEmpty()) {
            throw ValidationException::withMessages([
                'order' => 'No captured payment found to refund.',
            ]);
        }

        $ordered = $payments->sortBy(fn (OrderPayment $candidate): int => $candidate->gateway === 'wallet' ? 1 : 0)->values();
        $left = $amountPaise;
        $targets = [];

        foreach ($ordered as $candidate) {
            $remaining = max(0, (int) $candidate->captured_amount_paise - $this->reservedPaise($candidate, lock: true));
            $take = min($left, $remaining);
            if ($take <= 0) {
                continue;
            }

            $targets[] = [
                'payment' => $candidate,
                'amount_paise' => $take,
                'destination' => $candidate->gateway === 'wallet' ? RefundDestination::Wallet : $destination,
            ];
            $left -= $take;
        }

        if ($left > 0 || $targets === []) {
            throw $exceeds;
        }

        return $targets;
    }

    /**
     * Wallet refunds need no gateway: Pending → Processing → Processed in one transaction, crediting the ledger once
     * (key "refund-<id>"), then the usual order payment-status sync and cashback reversal.
     */
    private function settleWalletRefund(User $actor, OrderRefund $refund, Order $order, OrderPayment $payment): void
    {
        $user = $order->customerProfile?->user;
        if ($user === null) {
            throw ValidationException::withMessages([
                'refund' => 'This customer has no account to receive a wallet refund.',
            ]);
        }

        $this->transition($refund, OrderRefundStatus::Processing, [
            'approved_by' => $refund->approved_by ?? $actor->id,
            'approved_at' => $refund->approved_at ?? now(),
            'retry_count' => $refund->retry_count + 1,
            'processing_started_at' => now(),
            'failure_reason' => null,
            'failure_code' => null,
        ], 'processing', $actor, 'admin', notes: 'Refund to store wallet');

        $this->wallets->credit(
            $user,
            (int) $refund->amount_paise,
            WalletTransactionSource::Refund,
            'refund-'.$refund->id,
            "Refund {$refund->refund_reference} for order {$order->order_code}",
            $order,
            $refund,
            $actor,
        );

        $this->transition($refund, OrderRefundStatus::Processed, [
            'gateway_status' => 'wallet',
            'processed_at' => now(),
        ], 'processed', $actor, 'admin', notes: 'Credited to store wallet');

        $this->syncOrderRefundedPaymentStatus($order, $payment, $actor);
        $this->cashback->reverseForProcessedRefund($order, $refund, $actor);
        $this->referrals->reverseForProcessedRefund($order, $refund, $actor);
    }

    /**
     * Approve (first attempt) or retry (failed refund) and send the refund to the gateway.
     *
     * @param  array<string, mixed>  $gatewayOptions
     */
    public function approveAndProcessRefund(User $actor, OrderRefund $refund, array $gatewayOptions = [], bool $enforcePermission = true): OrderRefund
    {
        if ($enforcePermission) {
            Gate::forUser($actor)->authorize('approveRefund', $refund->order);
        }

        $claim = DB::transaction(function () use ($actor, $refund): array {
            $lockedRefund = OrderRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($lockedRefund->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = OrderPayment::query()->whereKey($lockedRefund->order_payment_id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->status === OrderRefundStatus::Processed) {
                return ['refund' => $lockedRefund, 'proceed' => false];
            }

            if ($lockedRefund->status === OrderRefundStatus::Processing) {
                throw ValidationException::withMessages([
                    'refund' => 'This refund is already being processed. Reconcile it with the gateway if it does not settle.',
                ]);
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

            $toWallet = $lockedRefund->destination === RefundDestination::Wallet;

            if (! $toWallet) {
                $this->assertGatewayMatches($lockedRefund);
            }

            if ($this->reservedPaise($lockedPayment, lock: true) > (int) $lockedPayment->captured_amount_paise) {
                throw ValidationException::withMessages([
                    'amount_paise' => 'Refunds on this payment exceed the captured amount. Reject a refund before processing.',
                ]);
            }

            if ($toWallet) {
                $this->settleWalletRefund($actor, $lockedRefund, $lockedOrder, $lockedPayment);

                return ['refund' => $lockedRefund->fresh(), 'proceed' => false, 'wallet_settled' => true];
            }

            $attempt = $lockedRefund->retry_count + 1;
            $lookupFirst = $lockedRefund->gateway_idempotency_key !== null || $lockedRefund->gateway_refund_id !== null;
            $gatewayKey = $lockedRefund->gateway_idempotency_key ?? $this->attemptKey($lockedRefund, $attempt);
            $isRetry = $lockedRefund->status === OrderRefundStatus::Failed;

            $this->transition($lockedRefund, OrderRefundStatus::Processing, [
                'approved_by' => $lockedRefund->approved_by ?? $actor->id,
                'approved_at' => $lockedRefund->approved_at ?? now(),
                'retry_count' => $attempt,
                'gateway_idempotency_key' => $gatewayKey,
                'processing_started_at' => now(),
                'failure_reason' => null,
                'failure_code' => null,
            ], $isRetry ? 'retry_processing' : 'processing', $actor, 'admin', notes: "Gateway refund attempt #{$attempt}");

            return [
                'refund' => $lockedRefund->fresh(['payment']),
                'payment' => $lockedPayment,
                'proceed' => true,
                'attempt' => $attempt,
                'lookup_first' => $lookupFirst,
            ];
        }, 5);

        if (! $claim['proceed']) {
            if (($claim['wallet_settled'] ?? false) === true) {
                $this->auditLogger->log(
                    action: 'orders.refund_processed',
                    subject: $claim['refund'],
                    targetLabel: $claim['refund']->refund_reference,
                    newState: [
                        'status' => $claim['refund']->status->value,
                        'destination' => RefundDestination::Wallet->value,
                        'amount_paise' => $claim['refund']->amount_paise,
                    ],
                );
            }

            return $claim['refund'];
        }

        /** @var OrderRefund $claimed */
        $claimed = $claim['refund'];
        $attempt = (int) $claim['attempt'];
        $reused = false;
        $outcome = null;

        if ($claim['lookup_first']) {
            $existing = $this->safeFetch($claimed);

            if (in_array($existing['status'], ['processed', 'pending'], true)) {
                $outcome = $existing;
                $reused = true;
            } elseif ($existing['status'] === 'uncertain') {
                $outcome = $existing;
            } elseif ($existing['status'] === 'failed') {
                $claimed = $this->rotateGatewayKey($claimed, $attempt);
            }
        }

        if ($outcome === null) {
            try {
                $outcome = $this->gateway->refundPayment($claimed, $claim['payment'], (string) $claimed->gateway_idempotency_key, $gatewayOptions);
            } catch (Throwable $exception) {
                report($exception);
                $outcome = [
                    'status' => 'uncertain',
                    'gateway_refund_id' => null,
                    'failure_reason' => 'Gateway call raised an unexpected error.',
                    'raw_payload' => ['exception' => class_basename($exception)],
                ];
            }
        }

        $updated = DB::transaction(function () use ($actor, $claimed, $attempt, $outcome, $reused): OrderRefund {
            $lockedRefund = OrderRefund::query()->whereKey($claimed->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($lockedRefund->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = OrderPayment::query()->whereKey($lockedRefund->order_payment_id)->lockForUpdate()->firstOrFail();

            if ($lockedRefund->retry_count !== $attempt) {
                $this->recordEvent($lockedRefund, 'stale_attempt_response', $lockedRefund->status, $actor, 'gateway', $outcome, 'Gateway response for an older attempt was ignored.');

                return $lockedRefund->fresh();
            }

            $this->applyGatewayOutcome($lockedRefund, $lockedOrder, $lockedPayment, $outcome, $actor, $reused ? 'gateway_lookup' : 'gateway');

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
                'reused_gateway_refund' => $reused,
            ],
            reason: $updated->failure_reason,
        );

        $this->alertIfUncertain($updated);

        return $updated;
    }

    /**
     * Settle an uncertain or stuck refund from the gateway's own record. Never sends a new refund.
     */
    public function reconcileUncertainRefund(User $actor, OrderRefund $refund): OrderRefund
    {
        Gate::forUser($actor)->authorize('approveRefund', $refund->order);

        $current = OrderRefund::query()->with('payment')->findOrFail($refund->id);

        if (! $current->canBeReconciled()) {
            throw ValidationException::withMessages([
                'refund' => 'Only uncertain or in-progress refunds can be reconciled.',
            ]);
        }

        $this->assertGatewayMatches($current);

        $outcome = $this->safeFetch($current);

        $updated = DB::transaction(function () use ($actor, $current, $outcome): OrderRefund {
            $lockedRefund = OrderRefund::query()->whereKey($current->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($lockedRefund->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = OrderPayment::query()->whereKey($lockedRefund->order_payment_id)->lockForUpdate()->firstOrFail();

            if (! $lockedRefund->canBeReconciled() || $lockedRefund->retry_count !== $current->retry_count) {
                return $lockedRefund->fresh();
            }

            $this->applyGatewayOutcome($lockedRefund, $lockedOrder, $lockedPayment, $outcome, $actor, 'reconcile');
            $lockedRefund->update(['reconciled_at' => now()]);

            return $lockedRefund->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.refund_reconciled',
            subject: $updated,
            targetLabel: $updated->refund_reference,
            newState: [
                'status' => $updated->status->value,
                'gateway_result' => $outcome['status'],
                'gateway_refund_id' => $updated->gateway_refund_id,
            ],
        );

        return $updated;
    }

    /**
     * Matches a gateway refund entity (from a webhook) to a local refund.
     *
     * @param  array<string, mixed>  $entity
     */
    public function findRefundForGatewayEntity(array $entity): ?OrderRefund
    {
        $gatewayRefundId = (string) ($entity['id'] ?? '');
        if ($gatewayRefundId !== '') {
            $byId = OrderRefund::query()->where('gateway_refund_id', $gatewayRefundId)->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $reference = is_array($entity['notes'] ?? null) ? (string) ($entity['notes']['refund_reference'] ?? '') : '';
        if ($reference === '') {
            return null;
        }

        $refund = OrderRefund::query()->with('payment')->where('refund_reference', $reference)->first();
        if ($refund === null) {
            return null;
        }

        $paymentId = (string) ($entity['payment_id'] ?? '');

        return $paymentId !== '' && $paymentId === (string) $refund->payment?->gateway_payment_id ? $refund : null;
    }

    /**
     * Apply a refund.* webhook. Runs inside the caller's webhook transaction; never throws for
     * out-of-order events so the provider does not retry a delivery forever.
     *
     * @param  array<string, mixed>  $entity
     * @param  array<string, mixed>  $sanitizedEntity
     */
    public function applyGatewayRefundEvent(OrderRefund $refund, string $eventName, array $entity, array $sanitizedEntity): string
    {
        $lockedRefund = OrderRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
        $lockedOrder = Order::query()->whereKey($lockedRefund->order_id)->lockForUpdate()->firstOrFail();
        $lockedPayment = OrderPayment::query()->whereKey($lockedRefund->order_payment_id)->lockForUpdate()->firstOrFail();

        if ((int) ($entity['amount'] ?? 0) !== (int) $lockedRefund->amount_paise) {
            $this->recordEvent($lockedRefund, 'webhook_amount_mismatch', $lockedRefund->status, null, 'webhook', ['raw_payload' => $sanitizedEntity], 'Webhook refund amount does not match the local refund.');

            return 'refund_amount_mismatch';
        }

        $outcome = match ($eventName) {
            'refund.processed' => 'processed',
            'refund.failed' => 'failed',
            'refund.created' => 'pending',
            default => null,
        };

        if ($outcome === null) {
            return 'ignored';
        }

        $result = [
            'status' => $outcome,
            'gateway_refund_id' => (string) ($entity['id'] ?? '') !== '' ? (string) $entity['id'] : null,
            'failure_reason' => $outcome === 'failed' ? 'Razorpay reported the refund as failed.' : null,
            'failure_code' => $outcome === 'failed' ? 'gateway_refund_failed' : null,
            'raw_payload' => ['event' => $eventName, 'refund' => $sanitizedEntity],
        ];

        $before = $lockedRefund->status;
        $this->applyGatewayOutcome($lockedRefund, $lockedOrder, $lockedPayment, $result, null, 'webhook');
        $after = $lockedRefund->fresh()->status;

        if ($before !== $after) {
            $this->auditLogger->log(
                action: 'orders.refund_webhook_applied',
                subject: $lockedRefund,
                targetLabel: $lockedRefund->refund_reference,
                previousState: ['status' => $before->value],
                newState: ['status' => $after->value, 'event' => $eventName],
            );
        }

        return 'refund_'.$after->value;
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

            if (! in_array($lockedRefund->status, [OrderRefundStatus::Pending, OrderRefundStatus::Approved, OrderRefundStatus::Failed], true)) {
                throw ValidationException::withMessages([
                    'refund' => 'Only pending or failed refund requests can be rejected.',
                ]);
            }

            // A failed refund whose gateway outcome was never confirmed absent must be reconciled first.
            if ($lockedRefund->status === OrderRefundStatus::Failed && $lockedRefund->gateway_idempotency_key !== null && $lockedRefund->failure_code !== 'gateway_not_found') {
                throw ValidationException::withMessages([
                    'refund' => 'This refund may still exist at the gateway. Retry it so the gateway is checked first.',
                ]);
            }

            $this->transition($lockedRefund, OrderRefundStatus::Rejected, [
                'failure_reason' => $cleanReason,
            ], 'rejected', $actor, 'admin', notes: $cleanReason);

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

    /**
     * @param  array<string, mixed>  $outcome
     */
    private function applyGatewayOutcome(OrderRefund $refund, Order $order, OrderPayment $payment, array $outcome, ?User $actor, string $source): void
    {
        $status = (string) ($outcome['status'] ?? 'uncertain');
        $gatewayRefundId = isset($outcome['gateway_refund_id']) && $outcome['gateway_refund_id'] !== '' ? (string) $outcome['gateway_refund_id'] : null;
        $current = $refund->status;

        if ($gatewayRefundId !== null && $refund->gateway_refund_id !== null && $refund->gateway_refund_id !== $gatewayRefundId) {
            $this->recordEvent($refund, 'gateway_conflict', $current, $actor, $source, $outcome, "Gateway refund {$gatewayRefundId} differs from recorded {$refund->gateway_refund_id}.");
            $this->dispatchUncertainAlert($refund, 'Gateway reported a different refund id for this refund.');

            return;
        }

        if ($status === 'processed') {
            if ($current === OrderRefundStatus::Processed) {
                $this->recordEvent($refund, 'gateway_confirmed', $current, $actor, $source, $outcome);

                return;
            }

            if (! $current->canTransitionTo(OrderRefundStatus::Processed)) {
                $this->recordEvent($refund, 'gateway_conflict', $current, $actor, $source, $outcome, 'Gateway reports processed for a refund in a terminal state.');
                $this->dispatchUncertainAlert($refund, 'Gateway reports a processed refund for a rejected refund.');

                return;
            }

            $this->transition($refund, OrderRefundStatus::Processed, [
                'gateway_refund_id' => $gatewayRefundId ?? $refund->gateway_refund_id,
                'gateway_status' => 'processed',
                'processed_at' => now(),
                'failure_reason' => null,
                'failure_code' => null,
            ], $source === 'gateway' ? 'processed' : $source.'_processed', $actor, $source, $outcome);

            $this->syncOrderRefundedPaymentStatus($order, $payment, $actor);
            $this->cashback->reverseForProcessedRefund($order, $refund, $actor);
            $this->referrals->reverseForProcessedRefund($order, $refund, $actor);

            return;
        }

        if ($status === 'pending') {
            if (! in_array($current, [OrderRefundStatus::Processing, OrderRefundStatus::ReconciliationRequired], true)) {
                $this->recordEvent($refund, 'gateway_pending_ignored', $current, $actor, $source, $outcome);

                return;
            }

            $refund->update([
                'gateway_refund_id' => $gatewayRefundId ?? $refund->gateway_refund_id,
                'gateway_status' => 'pending',
            ]);
            $this->recordEvent($refund, 'gateway_accepted', $current, $actor, $source, $outcome, 'Gateway accepted the refund; waiting for it to settle.');

            return;
        }

        if ($status === 'failed') {
            if (! in_array($current, [OrderRefundStatus::Processing, OrderRefundStatus::ReconciliationRequired], true)) {
                $this->recordEvent($refund, 'gateway_failed_ignored', $current, $actor, $source, $outcome);
                if ($current === OrderRefundStatus::Processed) {
                    $this->dispatchUncertainAlert($refund, 'Gateway reports failure for a refund already marked refunded.');
                }

                return;
            }

            // The gateway definitively refused (or failed) this refund, so the next retry needs a fresh key.
            $this->transition($refund, OrderRefundStatus::Failed, [
                'gateway_refund_id' => null,
                'gateway_idempotency_key' => null,
                'gateway_status' => 'failed',
                'failure_reason' => substr((string) ($outcome['failure_reason'] ?? 'Gateway refused the refund.'), 0, 255),
                'failure_code' => isset($outcome['failure_code']) ? substr((string) $outcome['failure_code'], 0, 64) : null,
            ], $source === 'gateway' ? 'failed' : $source.'_failed', $actor, $source, $outcome, $outcome['failure_reason'] ?? null);

            return;
        }

        if ($status === 'not_found' && $this->attemptIsSettled($refund)) {
            // Nothing exists at the gateway. The idempotency key is kept so a retry that races a
            // late-arriving original request is still de-duplicated by the gateway.
            $this->transition($refund, OrderRefundStatus::Failed, [
                'gateway_status' => 'not_found',
                'failure_reason' => 'Gateway has no refund for this reference.',
                'failure_code' => 'gateway_not_found',
            ], $source.'_not_found', $actor, $source, $outcome, 'Gateway confirmed no refund exists.');

            return;
        }

        $notes = $status === 'not_found'
            ? 'Gateway has no refund yet; the attempt is too recent to treat as failed.'
            : (string) ($outcome['failure_reason'] ?? 'Gateway outcome unknown.');

        if ($current === OrderRefundStatus::Processing) {
            $this->transition($refund, OrderRefundStatus::ReconciliationRequired, [
                'gateway_status' => 'unknown',
                'failure_reason' => substr($notes, 0, 255),
            ], $source === 'gateway' ? 'uncertain_timeout' : $source.'_uncertain', $actor, $source, $outcome, $notes);

            return;
        }

        $this->recordEvent($refund, $source.'_inconclusive', $current, $actor, $source, $outcome, $notes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>|null  $outcome
     */
    private function transition(
        OrderRefund $refund,
        OrderRefundStatus $to,
        array $attributes,
        string $eventType,
        ?User $actor,
        string $source,
        ?array $outcome = null,
        ?string $notes = null,
    ): void {
        $from = $refund->status;

        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'refund' => "Refund cannot move from {$from->label()} to {$to->label()}.",
            ]);
        }

        $refund->update(['status' => $to] + $attributes);

        OrderRefundEvent::query()->create([
            'order_refund_id' => $refund->id,
            'event_type' => substr($eventType, 0, 40),
            'from_status' => $from->value,
            'to_status' => $to->value,
            'attempt_no' => $refund->retry_count > 0 ? $refund->retry_count : null,
            'source' => $source,
            'gateway_refund_id' => $refund->gateway_refund_id ?? ($outcome['gateway_refund_id'] ?? null),
            'raw_payload' => $outcome['raw_payload'] ?? null,
            'notes' => $notes !== null ? substr($notes, 0, 255) : null,
            'actor_user_id' => $actor?->id,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $outcome
     */
    private function recordEvent(OrderRefund $refund, string $eventType, OrderRefundStatus $status, ?User $actor, string $source, ?array $outcome = null, ?string $notes = null): void
    {
        OrderRefundEvent::query()->create([
            'order_refund_id' => $refund->id,
            'event_type' => substr($eventType, 0, 40),
            'from_status' => $status->value,
            'to_status' => $status->value,
            'attempt_no' => $refund->retry_count > 0 ? $refund->retry_count : null,
            'source' => $source,
            'gateway_refund_id' => $outcome['gateway_refund_id'] ?? null,
            'raw_payload' => $outcome['raw_payload'] ?? null,
            'notes' => $notes !== null ? substr($notes, 0, 255) : null,
            'actor_user_id' => $actor?->id,
        ]);
    }

    /**
     * @return array{status: string, gateway_refund_id: ?string, failure_reason: ?string, raw_payload: array<string, mixed>}
     */
    private function safeFetch(OrderRefund $refund): array
    {
        try {
            return $this->gateway->fetchRefundStatus($refund);
        } catch (Throwable $exception) {
            report($exception);

            return [
                'status' => 'uncertain',
                'gateway_refund_id' => null,
                'failure_reason' => 'Gateway lookup raised an unexpected error.',
                'raw_payload' => ['exception' => class_basename($exception)],
            ];
        }
    }

    private function rotateGatewayKey(OrderRefund $refund, int $attempt): OrderRefund
    {
        return DB::transaction(function () use ($refund, $attempt): OrderRefund {
            $locked = OrderRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'gateway_refund_id' => null,
                'gateway_idempotency_key' => $this->attemptKey($locked, $attempt),
            ]);

            return $locked->fresh(['payment']);
        }, 5);
    }

    private function attemptKey(OrderRefund $refund, int $attempt): string
    {
        return $refund->refund_reference.'-a'.$attempt;
    }

    private function attemptIsSettled(OrderRefund $refund): bool
    {
        $startedAt = $refund->processing_started_at ?? $refund->updated_at;

        return $startedAt === null || $startedAt->lte(now()->subMinutes(self::UNCERTAIN_SETTLE_MINUTES));
    }

    private function reservedPaise(OrderPayment $payment, bool $lock = false): int
    {
        $query = OrderRefund::query()
            ->where('order_payment_id', $payment->id)
            ->whereIn('status', array_map(static fn (OrderRefundStatus $status): string => $status->value, OrderRefundStatus::reservingStatuses()));

        if ($lock) {
            $query->lockForUpdate();
        }

        return (int) $query->sum('amount_paise');
    }

    private function assertGatewayMatches(OrderRefund $refund): void
    {
        if (! app()->environment('testing') && (string) $refund->gateway === 'sandbox') {
            throw ValidationException::withMessages([
                'refund' => 'Sandbox refunds cannot be processed outside the testing environment.',
            ]);
        }

        $active = $this->gateway->gatewayName();

        if ((string) $refund->gateway !== $active) {
            throw ValidationException::withMessages([
                'refund' => "This refund belongs to the {$refund->gateway} gateway, but the active gateway is {$active}.",
            ]);
        }
    }

    private function alertIfUncertain(OrderRefund $refund): void
    {
        if ($refund->status === OrderRefundStatus::ReconciliationRequired) {
            $this->dispatchUncertainAlert($refund, $refund->failure_reason ?? 'Refund outcome is unknown.');
        }
    }

    private function dispatchUncertainAlert(OrderRefund $refund, string $reason): void
    {
        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::RefundUncertain,
            title: 'Uncertain refund status',
            message: "Refund {$refund->refund_reference} needs gateway reconciliation.",
            actionUrl: route('admin.refunds.index'),
            relatedType: OrderRefund::class,
            relatedId: $refund->id,
            meta: [
                'order_id' => $refund->order_id,
                'failure_reason' => $reason,
            ],
            dedupeKey: 'refund.uncertain:'.$refund->id.':'.$refund->retry_count,
        );
    }

    private function syncOrderRefundedPaymentStatus(Order $order, OrderPayment $payment, ?User $actor): void
    {
        $totalProcessed = (int) OrderRefund::query()
            ->where('order_id', $order->id)
            ->where('status', OrderRefundStatus::Processed->value)
            ->sum('amount_paise');

        $totalCaptured = (int) OrderPayment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [OrderPaymentRecordStatus::Paid->value, OrderPaymentRecordStatus::ReconciliationRequired->value])
            ->sum('captured_amount_paise');

        $previous = $order->payment_status->value;
        $next = $totalProcessed >= max($totalCaptured, (int) $payment->captured_amount_paise)
            ? OrderPaymentStatus::Refunded
            : OrderPaymentStatus::PartiallyRefunded;

        if ($previous !== $next->value) {
            $order->update([
                'payment_status' => $next,
                'updated_by' => $actor?->id ?? $order->updated_by,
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
                'cancelled_by' => $order->cancelled_by ?? $actor?->id,
                'cancellation_reason' => $order->cancellation_reason ?? $cancelReason,
                'updated_by' => $actor?->id ?? $order->updated_by,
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
                    'actor_user_id' => $actor?->id,
                ]);
            }
        }
    }
}
