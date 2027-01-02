<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AdminNotificationType;
use App\Enums\CouponRedemptionStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\RazorpayPaymentStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderPayment;
use App\Models\OrderPaymentEvent;
use App\Models\RazorpayPayment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderPaymentService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly PaymentGatewayInterface $gateway,
        private readonly InventoryService $inventoryService,
        private readonly AssignmentEligibilityService $eligibility,
        private readonly OrderLifecycleService $lifecycle,
        private readonly OrderRefundService $refundService,
        private readonly SystemSettingService $settings,
        private readonly AuditLogger $auditLogger,
        private readonly CouponRedemptionService $couponRedemptions,
        private readonly StorefrontCartCommitmentService $cartCommitments,
    ) {}

    /**
     * @param  array<string, mixed>  $gatewayOptions
     */
    public function processPayment(
        User $actor,
        Order $order,
        OrderPaymentMethod $method,
        string $idempotencyKey,
        array $gatewayOptions = [],
    ): OrderPayment {
        Gate::forUser($actor)->authorize('update', $order);

        return $this->settlePayment($actor, $order, $method, $idempotencyKey, $gatewayOptions);
    }

    public function processOwnedCheckoutPayment(
        User $actor,
        Order $order,
        OrderPaymentMethod $method,
        string $idempotencyKey,
        array $gatewayOptions = [],
    ): OrderPayment {
        $profileId = $actor->customerProfile?->id;
        if ($profileId === null || (int) $order->customer_profile_id !== (int) $profileId) {
            throw ValidationException::withMessages([
                'order' => 'You can only pay for your own order.',
            ]);
        }

        if ($order->source_channel !== 'storefront') {
            throw ValidationException::withMessages([
                'order' => 'Checkout payment is only available for storefront orders.',
            ]);
        }

        return $this->settlePayment($actor, $order, $method, $idempotencyKey, $gatewayOptions);
    }

    /**
     * @param  array<string, mixed>  $gatewayOptions
     */
    private function settlePayment(
        User $actor,
        Order $order,
        OrderPaymentMethod $method,
        string $idempotencyKey,
        array $gatewayOptions = [],
    ): OrderPayment {
        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key is required.',
            ]);
        }

        $payloadHash = hash('sha256', (string) json_encode([
            'order_id' => $order->id,
            'method' => $method->value,
            'expected_amount_paise' => (int) $order->payable_amount_paise,
            'simulate' => $gatewayOptions['simulate'] ?? 'paid',
            'captured_amount_paise' => $gatewayOptions['captured_amount_paise'] ?? null,
        ]));

        $result = DB::transaction(function () use ($actor, $order, $method, $cleanKey, $payloadHash, $gatewayOptions): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = OrderPayment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('idempotency_key', $cleanKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->payload_hash !== $payloadHash) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Idempotency key already used with a different payment payload.',
                    ]);
                }

                return ['payment' => $existing, 'replayed' => true, 'order' => $lockedOrder, 'auto_refund' => false];
            }

            if (
                in_array($lockedOrder->payment_status, [
                    OrderPaymentStatus::Paid,
                    OrderPaymentStatus::PartiallyRefunded,
                    OrderPaymentStatus::Refunded,
                ], true)
                || OrderPayment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('status', OrderPaymentRecordStatus::Paid->value)
                    ->lockForUpdate()
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'Order already has a captured payment and cannot be charged again.',
                ]);
            }

            if (in_array($lockedOrder->order_status, [
                OrderStatus::Cancelled,
                OrderStatus::Completed,
                OrderStatus::ReturnPending,
                OrderStatus::ReturnedToStore,
            ], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'Cannot accept payment for a cancelled or terminal order.',
                ]);
            }

            $resumable = OrderPayment::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', [
                    OrderPaymentRecordStatus::Initiated->value,
                    OrderPaymentRecordStatus::Pending->value,
                ])
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($resumable !== null) {
                $payment = $resumable;
                $resumableFromStatus = $resumable->status->value;
                $payment->update([
                    'payment_method' => $method,
                    'idempotency_key' => $cleanKey,
                    'payload_hash' => $payloadHash,
                ]);
                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $payment->id,
                    'event_type' => 'resumed',
                    'from_status' => $resumableFromStatus,
                    'to_status' => OrderPaymentRecordStatus::Initiated->value,
                    'notes' => 'Resumed payment attempt via '.$method->label(),
                    'actor_user_id' => $actor->id,
                ]);
                $payment->update(['status' => OrderPaymentRecordStatus::Initiated]);
            } else {
                $paymentReference = $this->sequences->nextCode('payment_reference', 'NB-PAY-', 5);
                $payment = OrderPayment::query()->create([
                    'payment_reference' => $paymentReference,
                    'order_id' => $lockedOrder->id,
                    'payment_method' => $method,
                    'gateway' => $this->gateway->gatewayName(),
                    'is_sandbox' => $this->gateway->isSandbox(),
                    'status' => OrderPaymentRecordStatus::Initiated,
                    'expected_amount_paise' => $lockedOrder->payable_amount_paise,
                    'captured_amount_paise' => 0,
                    'idempotency_key' => $cleanKey,
                    'payload_hash' => $payloadHash,
                    'created_by' => $actor->id,
                ]);

                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $payment->id,
                    'event_type' => 'initiated',
                    'from_status' => null,
                    'to_status' => OrderPaymentRecordStatus::Initiated->value,
                    'notes' => 'Payment initiated via '.$method->label(),
                    'actor_user_id' => $actor->id,
                ]);
            }

            $chargeOptions = $gatewayOptions;
            $chargeOptions['order_payment_id'] = $payment->id;
            $gatewayResponse = $this->gateway->chargeOrder(
                $lockedOrder,
                $method,
                (int) $lockedOrder->payable_amount_paise,
                $cleanKey,
                $chargeOptions,
            );

            $gatewayStatus = $gatewayResponse['status'];
            $capturedPaise = (int) $gatewayResponse['captured_amount_paise'];
            $previousOrderPaymentStatus = $lockedOrder->payment_status->value;
            $needsAutoRefund = false;

            if ($gatewayStatus === 'paid' && $capturedPaise === (int) $lockedOrder->payable_amount_paise) {
                $payment->update([
                    'status' => OrderPaymentRecordStatus::Paid,
                    'captured_amount_paise' => $capturedPaise,
                    'gateway_order_id' => $gatewayResponse['gateway_order_id'],
                    'gateway_payment_id' => $gatewayResponse['gateway_payment_id'],
                    'paid_at' => now(),
                ]);

                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $payment->id,
                    'event_type' => 'captured',
                    'from_status' => OrderPaymentRecordStatus::Initiated->value,
                    'to_status' => OrderPaymentRecordStatus::Paid->value,
                    'gateway_event_id' => $gatewayResponse['gateway_payment_id'],
                    'raw_payload' => $gatewayResponse['raw_payload'],
                    'notes' => 'Exact payment amount captured.',
                    'actor_user_id' => $actor->id,
                ]);

                $prevOrderStatus = $lockedOrder->order_status->value;
                $lockedOrder->update([
                    'payment_status' => OrderPaymentStatus::Paid,
                    'order_status' => OrderStatus::Placed,
                    'placed_at' => $lockedOrder->placed_at ?? now(),
                    'updated_by' => $actor->id,
                ]);

                $this->lifecycle->recordTransition($lockedOrder, 'payment', $previousOrderPaymentStatus, OrderPaymentStatus::Paid->value, $actor, 'Payment captured');
                $this->lifecycle->recordTransition($lockedOrder, 'order', $prevOrderStatus, OrderStatus::Placed->value, $actor, 'Payment captured');

                $needsAutoRefund = $this->runPostPaymentFulfillment($actor, $lockedOrder);
            } elseif ($gatewayStatus === 'paid' && $capturedPaise !== (int) $lockedOrder->payable_amount_paise) {
                $payment->update([
                    'status' => OrderPaymentRecordStatus::ReconciliationRequired,
                    'captured_amount_paise' => $capturedPaise,
                    'gateway_order_id' => $gatewayResponse['gateway_order_id'],
                    'gateway_payment_id' => $gatewayResponse['gateway_payment_id'],
                    'reconciliation_notes' => "Captured {$capturedPaise} paise; expected {$lockedOrder->payable_amount_paise} paise.",
                ]);

                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $payment->id,
                    'event_type' => 'amount_mismatch',
                    'from_status' => OrderPaymentRecordStatus::Initiated->value,
                    'to_status' => OrderPaymentRecordStatus::ReconciliationRequired->value,
                    'gateway_event_id' => $gatewayResponse['gateway_payment_id'],
                    'raw_payload' => $gatewayResponse['raw_payload'],
                    'notes' => "Captured {$capturedPaise} != expected {$lockedOrder->payable_amount_paise}",
                    'actor_user_id' => $actor->id,
                ]);

                $lockedOrder->update([
                    'payment_status' => OrderPaymentStatus::ReconciliationRequired,
                    'updated_by' => $actor->id,
                ]);
                $this->lifecycle->recordTransition($lockedOrder, 'payment', $previousOrderPaymentStatus, OrderPaymentStatus::ReconciliationRequired->value, $actor, 'Payment amount mismatch');
            } elseif ($gatewayStatus === 'pending') {
                $payment->update([
                    'status' => OrderPaymentRecordStatus::Pending,
                    'gateway_order_id' => $gatewayResponse['gateway_order_id'],
                ]);
                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $payment->id,
                    'event_type' => 'pending',
                    'from_status' => OrderPaymentRecordStatus::Initiated->value,
                    'to_status' => OrderPaymentRecordStatus::Pending->value,
                    'raw_payload' => $gatewayResponse['raw_payload'],
                    'actor_user_id' => $actor->id,
                ]);
                $lockedOrder->update([
                    'payment_status' => OrderPaymentStatus::Pending,
                    'updated_by' => $actor->id,
                ]);
                $this->lifecycle->recordTransition($lockedOrder, 'payment', $previousOrderPaymentStatus, OrderPaymentStatus::Pending->value, $actor, 'Payment pending');
            } else {
                $payment->update([
                    'status' => OrderPaymentRecordStatus::Failed,
                    'gateway_order_id' => $gatewayResponse['gateway_order_id'],
                    'failure_reason' => $gatewayResponse['failure_reason'],
                ]);
                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $payment->id,
                    'event_type' => 'failed',
                    'from_status' => OrderPaymentRecordStatus::Initiated->value,
                    'to_status' => OrderPaymentRecordStatus::Failed->value,
                    'raw_payload' => $gatewayResponse['raw_payload'],
                    'notes' => $gatewayResponse['failure_reason'],
                    'actor_user_id' => $actor->id,
                ]);
                $lockedOrder->update([
                    'payment_status' => OrderPaymentStatus::Failed,
                    'updated_by' => $actor->id,
                ]);
                $this->lifecycle->recordTransition($lockedOrder, 'payment', $previousOrderPaymentStatus, OrderPaymentStatus::Failed->value, $actor, $gatewayResponse['failure_reason'] ?? 'Payment failed');
            }

            return [
                'payment' => $payment->fresh(),
                'replayed' => false,
                'order' => $lockedOrder->fresh(),
                'auto_refund' => $needsAutoRefund,
            ];
        }, 5);

        if ($result['replayed']) {
            return $result['payment'];
        }

        if ($result['auto_refund']) {
            $this->refundService->createSystemReservationFailureRefund(
                $actor,
                $result['order'],
                $result['payment'],
            );
        }

        $this->auditLogger->log(
            action: 'orders.payment_processed',
            subject: $result['payment'],
            targetLabel: "{$result['order']->order_code} / {$result['payment']->payment_reference}",
            newState: [
                'payment_status' => $result['payment']->status->value,
                'captured_amount_paise' => $result['payment']->captured_amount_paise,
                'order_status' => $result['order']->order_status->value,
            ],
        );

        return $result['payment'];
    }

    /**
     * First server-verified capture wins. Later captures are kept and marked for refund.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function acceptVerifiedCapture(
        User $actor,
        RazorpayPayment $attempt,
        string $razorpayPaymentId,
        int $capturedPaise,
        string $currency,
        array $snapshot,
        string $verifiedVia,
    ): string {
        $razorpayPaymentId = trim($razorpayPaymentId);
        if ($razorpayPaymentId === '') {
            throw ValidationException::withMessages([
                'payment' => 'A Razorpay payment id is required.',
            ]);
        }

        try {
            $result = DB::transaction(function () use ($actor, $attempt, $razorpayPaymentId, $capturedPaise, $currency, $snapshot, $verifiedVia): array {
                $lockedOrder = Order::query()->whereKey($attempt->order_id)->lockForUpdate()->firstOrFail();
                $lockedAttempt = RazorpayPayment::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

                if ((int) $lockedAttempt->order_id !== (int) $lockedOrder->id) {
                    throw ValidationException::withMessages([
                        'payment' => 'Payment attempt does not belong to this order.',
                    ]);
                }

                if ($lockedAttempt->is_winning_capture && $lockedAttempt->razorpay_payment_id === $razorpayPaymentId) {
                    return ['outcome' => 'duplicate', 'auto_refund' => false, 'order' => $lockedOrder, 'payment' => $lockedAttempt->orderPayment];
                }

                $winnerExists = RazorpayPayment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('is_winning_capture', true)
                    ->lockForUpdate()
                    ->exists();

                $orderAlreadyPaid = in_array($lockedOrder->payment_status, [
                    OrderPaymentStatus::Paid,
                    OrderPaymentStatus::PartiallyRefunded,
                    OrderPaymentStatus::Refunded,
                ], true);

                if ($lockedOrder->order_status === OrderStatus::Cancelled || $winnerExists || $orderAlreadyPaid || $lockedAttempt->is_winning_capture) {
                    $this->markAttemptSuperseded($lockedAttempt, $razorpayPaymentId, $capturedPaise, $snapshot, $verifiedVia);

                    return [
                        'outcome' => $lockedOrder->order_status === OrderStatus::Cancelled ? 'cancelled' : 'superseded',
                        'auto_refund' => false,
                        'order' => $lockedOrder,
                        'payment' => null,
                    ];
                }

                if (strtoupper($currency) !== 'INR'
                    || $capturedPaise !== (int) $lockedOrder->payable_amount_paise
                    || $capturedPaise !== (int) $lockedAttempt->amount_paise) {
                    $this->markAttemptAmountMismatch($lockedAttempt, $lockedOrder, $actor, $razorpayPaymentId, $capturedPaise, $snapshot, $verifiedVia);

                    return ['outcome' => 'mismatch', 'auto_refund' => false, 'order' => $lockedOrder, 'payment' => null];
                }

                $payment = OrderPayment::query()->whereKey($lockedAttempt->order_payment_id)->lockForUpdate()->firstOrFail();
                $previousOrderPaymentStatus = $lockedOrder->payment_status->value;
                $previousOrderStatus = $lockedOrder->order_status->value;
                $previousPaymentStatus = $payment->status instanceof OrderPaymentRecordStatus
                    ? $payment->status->value
                    : (string) $payment->status;

                $payment->update([
                    'status' => OrderPaymentRecordStatus::Paid,
                    'captured_amount_paise' => $capturedPaise,
                    'gateway_order_id' => $lockedAttempt->razorpay_order_id,
                    'gateway_payment_id' => $razorpayPaymentId,
                    'paid_at' => now(),
                ]);

                $lockedAttempt->update([
                    'razorpay_payment_id' => $razorpayPaymentId,
                    'status' => RazorpayPaymentStatus::Captured,
                    'is_winning_capture' => true,
                    'signature_verified_at' => $verifiedVia === 'signature' ? now() : $lockedAttempt->signature_verified_at,
                    'webhook_verified_at' => $verifiedVia === 'webhook' ? now() : $lockedAttempt->webhook_verified_at,
                    'captured_at' => now(),
                    'gateway_response_snapshot' => $snapshot,
                ]);

                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $payment->id,
                    'razorpay_payment_id' => $lockedAttempt->id,
                    'event_type' => 'captured',
                    'from_status' => $previousPaymentStatus,
                    'to_status' => OrderPaymentRecordStatus::Paid->value,
                    'raw_payload' => $snapshot,
                    'notes' => 'Server-verified Razorpay capture.',
                    'actor_user_id' => $actor->id,
                    'processing_status' => 'processed',
                    'processed_at' => now(),
                ]);

                $lockedOrder->update([
                    'payment_status' => OrderPaymentStatus::Paid,
                    'order_status' => OrderStatus::Placed,
                    'placed_at' => $lockedOrder->placed_at ?? now(),
                    'updated_by' => $actor->id,
                ]);

                $this->lifecycle->recordTransition($lockedOrder, 'payment', $previousOrderPaymentStatus, OrderPaymentStatus::Paid->value, $actor, 'Payment captured');
                $this->lifecycle->recordTransition($lockedOrder, 'order', $previousOrderStatus, OrderStatus::Placed->value, $actor, 'Payment captured');

                $needsAutoRefund = $this->runPostPaymentFulfillment($actor, $lockedOrder);

                return [
                    'outcome' => 'won',
                    'auto_refund' => $needsAutoRefund,
                    'order' => $lockedOrder->fresh(),
                    'payment' => $payment->fresh(),
                ];
            }, 5);
        } catch (UniqueConstraintViolationException) {
            $this->markAttemptSuperseded($attempt->fresh() ?? $attempt, $razorpayPaymentId, $capturedPaise, $snapshot, $verifiedVia);

            return 'superseded';
        }

        if ($result['auto_refund'] && $result['payment'] instanceof OrderPayment && $result['order'] instanceof Order) {
            $this->refundService->createSystemReservationFailureRefund($actor, $result['order'], $result['payment']);
        }

        if ($result['order'] instanceof Order) {
            if ($result['outcome'] === 'won') {
                AdminOperationalAlertOccurred::dispatch(
                    type: AdminNotificationType::PaymentCaptured,
                    title: 'Payment captured',
                    message: "Payment captured for order {$result['order']->order_code}.",
                    actionUrl: route('admin.orders.show', $result['order']),
                    relatedType: Order::class,
                    relatedId: $result['order']->id,
                    meta: ['razorpay_payment_id' => $razorpayPaymentId],
                    dedupeKey: 'payment.captured:'.$result['order']->id.':'.$razorpayPaymentId,
                );
            }

            if ($result['outcome'] === 'mismatch') {
                AdminOperationalAlertOccurred::dispatch(
                    type: AdminNotificationType::PaymentAmountMismatch,
                    title: 'Payment amount mismatch',
                    message: "Captured amount did not match payable for order {$result['order']->order_code}.",
                    actionUrl: route('admin.orders.show', $result['order']),
                    relatedType: Order::class,
                    relatedId: $result['order']->id,
                    meta: [
                        'razorpay_payment_id' => $razorpayPaymentId,
                        'captured_paise' => $capturedPaise,
                        'expected_paise' => $result['order']->payable_amount_paise,
                    ],
                    dedupeKey: 'payment.amount_mismatch:'.$result['order']->id.':'.$razorpayPaymentId,
                );
            }
        }

        $this->auditLogger->log(
            action: 'orders.razorpay_capture_processed',
            subject: $attempt->fresh() ?? $attempt,
            targetLabel: $attempt->order?->order_code ?? ('order-'.$attempt->order_id),
            newState: [
                'outcome' => $result['outcome'],
                'razorpay_payment_id' => $razorpayPaymentId,
            ],
        );

        return $result['outcome'];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function recordFailedRazorpayAttempt(RazorpayPayment $attempt, string $razorpayPaymentId, array $snapshot): string
    {
        $outcome = DB::transaction(function () use ($attempt, $razorpayPaymentId, $snapshot): array {
            $lockedOrder = Order::query()->whereKey($attempt->order_id)->lockForUpdate()->firstOrFail();
            $lockedAttempt = RazorpayPayment::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($lockedAttempt->is_winning_capture || in_array($lockedOrder->payment_status, [
                OrderPaymentStatus::Paid,
                OrderPaymentStatus::PartiallyRefunded,
                OrderPaymentStatus::Refunded,
            ], true)) {
                return ['status' => 'ignored', 'order' => $lockedOrder];
            }

            $lockedAttempt->update([
                'razorpay_payment_id' => $razorpayPaymentId !== '' ? $razorpayPaymentId : $lockedAttempt->razorpay_payment_id,
                'status' => RazorpayPaymentStatus::Failed,
                'failed_at' => now(),
                'failure_message' => 'Payment failed at the provider.',
                'gateway_response_snapshot' => $snapshot,
            ]);

            if ($lockedAttempt->order_payment_id !== null) {
                OrderPayment::query()->whereKey($lockedAttempt->order_payment_id)->update([
                    'status' => OrderPaymentRecordStatus::Failed,
                    'failure_reason' => 'Razorpay payment failed.',
                ]);
            }

            if ($lockedOrder->payment_status !== OrderPaymentStatus::Paid) {
                $lockedOrder->update([
                    'payment_status' => OrderPaymentStatus::Failed,
                ]);
            }

            return ['status' => 'failed', 'order' => $lockedOrder->fresh() ?? $lockedOrder];
        }, 5);

        if ($outcome['status'] === 'failed' && $outcome['order'] instanceof Order) {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::PaymentFailed,
                title: 'Payment failed',
                message: "Payment failed for order {$outcome['order']->order_code}.",
                actionUrl: route('admin.orders.show', $outcome['order']),
                relatedType: Order::class,
                relatedId: $outcome['order']->id,
                meta: ['razorpay_payment_id' => $razorpayPaymentId],
                dedupeKey: 'payment.failed:'.$outcome['order']->id.':'.($razorpayPaymentId !== '' ? $razorpayPaymentId : $attempt->id),
            );
        }

        return $outcome['status'];
    }

    /**
     * Run coupon redeem, auto-assign, inventory reservation, and cart clear after a paid order.
     * Returns true when an automatic reservation-failure refund should be requested.
     */
    public function runPostPaymentFulfillmentForOrder(User $actor, Order $lockedOrder): bool
    {
        return $this->runPostPaymentFulfillment($actor, $lockedOrder);
    }

    private function runPostPaymentFulfillment(User $actor, Order $lockedOrder): bool
    {
        $pendingClaim = CouponRedemption::query()
            ->where('order_id', $lockedOrder->id)
            ->where('status', CouponRedemptionStatus::Pending->value)
            ->orderBy('id')
            ->first();
        if ($pendingClaim !== null) {
            $this->couponRedemptions->redeem($pendingClaim);
        }

        $storeAutoEnabled = $this->settings->isAutoAssignStoreEnabled();
        $independentPartnerAutoEnabled = ! $storeAutoEnabled && $this->settings->isAutoAssignDeliveryPartnerEnabled();

        $resolvedIndependentPartner = null;
        if ($independentPartnerAutoEnabled && $lockedOrder->assigned_delivery_partner_id === null) {
            $indepCandidates = $this->eligibility->eligibleIndependentPartnersForAutoAssign($lockedOrder->serviceArea);
            $pickedIndep = app(DeliveryPartnerAssignmentService::class)->pickFromCandidates(
                $indepCandidates,
                $lockedOrder->scheduled_delivery_date?->toDateString(),
            );
            $resolvedIndependentPartner = $pickedIndep['partner'] ?? null;
        }

        $autoAssignedStore = null;
        if ($lockedOrder->assigned_store_id === null && ($storeAutoEnabled || $independentPartnerAutoEnabled)) {
            $autoStore = $this->eligibility->eligibleStoresForAutoAssign($lockedOrder->serviceArea)->first();
            if ($autoStore !== null) {
                $prevDelStatus = $lockedOrder->delivery_status->value;
                $lockedOrder->update([
                    'assigned_store_id' => $autoStore->id,
                    'store_assignment_mode' => 'automatic',
                    'delivery_status' => OrderDeliveryStatus::StoreAssigned,
                ]);
                $this->lifecycle->recordTransition($lockedOrder, 'delivery', $prevDelStatus, OrderDeliveryStatus::StoreAssigned->value, $actor, 'Automatic store assignment at confirmation');
                OrderAssignmentHistory::query()->create([
                    'order_id' => $lockedOrder->id,
                    'assignment_type' => 'store',
                    'previous_store_id' => null,
                    'new_store_id' => $autoStore->id,
                    'selection_mode' => 'automatic',
                    'reason' => $independentPartnerAutoEnabled
                        ? 'Auto-assigned fulfillment store for independent partner mode'
                        : 'Auto-assigned store upon payment confirmation',
                    'actor_user_id' => $actor->id,
                ]);
                $autoAssignedStore = $autoStore;
            }
        }

        $needsAutoRefund = false;

        if ($lockedOrder->assigned_store_id !== null) {
            $reservationResult = $this->reserveConfirmedOrder($actor, $lockedOrder);
            if ($reservationResult['success']) {
                $lockedOrder->update([
                    'order_status' => OrderStatus::Confirmed,
                    'confirmed_at' => now(),
                    'updated_by' => $actor->id,
                ]);
                $this->lifecycle->recordTransition($lockedOrder, 'order', OrderStatus::Placed->value, OrderStatus::Confirmed->value, $actor, 'Inventory reserved');
                $this->lifecycle->syncReservationStatus($lockedOrder, $actor, 'Inventory reserved at confirmation');
                $this->cartCommitments->clearCommittedSources($lockedOrder);
            } else {
                $needsAutoRefund = true;
            }
        }

        if (! $needsAutoRefund && $lockedOrder->assigned_delivery_partner_id === null) {
            $autoPartner = null;

            if ($storeAutoEnabled && $lockedOrder->assigned_store_id !== null) {
                $assignedStore = $lockedOrder->assignedStore()->first();
                if ($assignedStore !== null && $assignedStore->partner_assignment_mode === StorePartnerAssignmentMode::Automatic) {
                    $autoPartner = $this->eligibility->selectAutomaticPartnerForStore($assignedStore, $lockedOrder->serviceArea);
                }
            } elseif ($independentPartnerAutoEnabled) {
                $autoPartner = $resolvedIndependentPartner;
            }

            if ($autoPartner !== null) {
                $prevDelStatus = $lockedOrder->delivery_status->value;
                $lockedOrder->update([
                    'assigned_delivery_partner_id' => $autoPartner->id,
                    'partner_assignment_mode' => 'automatic',
                    'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
                ]);
                $this->lifecycle->recordTransition($lockedOrder, 'delivery', $prevDelStatus, OrderDeliveryStatus::PartnerAssigned->value, $actor, 'Automatic partner assignment at confirmation');
                OrderAssignmentHistory::query()->create([
                    'order_id' => $lockedOrder->id,
                    'assignment_type' => 'partner',
                    'previous_partner_id' => null,
                    'new_partner_id' => $autoPartner->id,
                    'selection_mode' => 'automatic',
                    'reason' => $independentPartnerAutoEnabled
                        ? 'Auto-assigned independent partner upon payment confirmation'
                        : 'Auto-assigned store-linked partner upon payment confirmation',
                    'actor_user_id' => $actor->id,
                ]);

                $partnerUserId = (int) ($autoPartner->user_id ?? 0);
                if ($partnerUserId > 0) {
                    AdminOperationalAlertOccurred::dispatch(
                        type: AdminNotificationType::DeliveryAssigned,
                        title: 'Delivery assigned to you',
                        message: "Order {$lockedOrder->order_code} was assigned for delivery.",
                        actionUrl: route('admin.partner.deliveries.show', $lockedOrder),
                        relatedType: Order::class,
                        relatedId: $lockedOrder->id,
                        meta: [
                            'order_code' => $lockedOrder->order_code,
                            'partner_id' => $autoPartner->id,
                            'assignment_mode' => 'automatic',
                            'assigned_at' => now()->toIso8601String(),
                        ],
                        dedupeKey: 'delivery.assigned:'.$lockedOrder->id.':'.$autoPartner->id,
                        recipientUserIds: [$partnerUserId],
                    );
                }
            }
        }

        if ($autoAssignedStore !== null) {
            $recipientIds = app(AdminNotifier::class)
                ->resolveStoreManagerUsers($autoAssignedStore)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($recipientIds !== []) {
                AdminOperationalAlertOccurred::dispatch(
                    type: AdminNotificationType::StoreOrderAssigned,
                    title: 'Order assigned to your store',
                    message: "Order {$lockedOrder->order_code} was assigned to {$autoAssignedStore->name}.",
                    actionUrl: route('admin.orders.show', $lockedOrder),
                    relatedType: Order::class,
                    relatedId: $lockedOrder->id,
                    meta: [
                        'order_code' => $lockedOrder->order_code,
                        'store_id' => $autoAssignedStore->id,
                        'store_name' => $autoAssignedStore->name,
                        'assignment_mode' => 'automatic',
                        'assigned_at' => now()->toIso8601String(),
                    ],
                    dedupeKey: 'store.order_assigned:'.$lockedOrder->id.':'.$autoAssignedStore->id,
                    recipientUserIds: $recipientIds,
                );
            }
        }

        if (! $needsAutoRefund) {
            // Paid and fulfilled: the paid cart lines leave the cart on every finalize path, exactly once.
            $this->cartCommitments->clearPaidSources($lockedOrder);
        }

        return $needsAutoRefund;
    }

    /**
     * @return array{success: bool, shortages: array<int, array<string, mixed>>}
     */
    private function reserveConfirmedOrder(User $actor, Order $order): array
    {
        $store = $order->assignedStore()->first();
        if ($store === null) {
            return ['success' => false, 'shortages' => []];
        }

        return $this->inventoryService->reserveOrderInventory(
            $actor,
            $order,
            $store,
            "Order {$order->order_code} confirmed",
        );
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function markAttemptSuperseded(
        RazorpayPayment $attempt,
        string $razorpayPaymentId,
        int $capturedPaise,
        array $snapshot,
        string $verifiedVia,
    ): void {
        DB::transaction(function () use ($attempt, $razorpayPaymentId, $capturedPaise, $snapshot, $verifiedVia): void {
            $locked = RazorpayPayment::query()->whereKey($attempt->id)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }

            if ($locked->is_winning_capture) {
                if ($razorpayPaymentId === '' || $razorpayPaymentId === (string) $locked->razorpay_payment_id) {
                    return;
                }

                $this->refundOrphanCaptureOnWinningAttempt(
                    $locked,
                    $razorpayPaymentId,
                    $capturedPaise,
                    $snapshot,
                    $verifiedVia,
                );

                return;
            }

            if (
                $razorpayPaymentId !== ''
                && $locked->razorpay_payment_id === $razorpayPaymentId
                && in_array($locked->refund_status, ['refund_requested', 'refunded'], true)
            ) {
                return;
            }

            $locked->update([
                'razorpay_payment_id' => $razorpayPaymentId !== '' ? $razorpayPaymentId : $locked->razorpay_payment_id,
                'status' => RazorpayPaymentStatus::Captured,
                'is_winning_capture' => false,
                'refund_status' => 'pending_reconciliation',
                'refunded_amount_paise' => $capturedPaise,
                'captured_at' => $locked->captured_at ?? now(),
                'signature_verified_at' => $verifiedVia === 'signature' ? now() : $locked->signature_verified_at,
                'webhook_verified_at' => $verifiedVia === 'webhook' ? now() : $locked->webhook_verified_at,
                'failure_message' => 'Superseded capture queued for refund.',
                'gateway_response_snapshot' => $snapshot,
            ]);

            $this->requestOrphanRefund($locked->fresh() ?? $locked, $razorpayPaymentId, $capturedPaise);
        }, 5);
    }

    /**
     * Persist and refund an extra capture that arrived on an already-winning attempt row
     * without overwriting the winning razorpay_payment_id.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function refundOrphanCaptureOnWinningAttempt(
        RazorpayPayment $winningAttempt,
        string $razorpayPaymentId,
        int $capturedPaise,
        array $snapshot,
        string $verifiedVia,
    ): void {
        $existingSnapshot = is_array($winningAttempt->gateway_response_snapshot)
            ? $winningAttempt->gateway_response_snapshot
            : [];
        /** @var array<string, array<string, mixed>> $orphans */
        $orphans = is_array($existingSnapshot['orphan_captures'] ?? null)
            ? $existingSnapshot['orphan_captures']
            : [];

        $prior = $orphans[$razorpayPaymentId] ?? null;
        if (is_array($prior) && in_array($prior['refund_status'] ?? null, ['refund_requested', 'refunded'], true)) {
            return;
        }

        $orphans[$razorpayPaymentId] = [
            'amount_paise' => $capturedPaise,
            'refund_status' => 'pending_reconciliation',
            'verified_via' => $verifiedVia,
            'captured_at' => now()->toIso8601String(),
            'gateway_snapshot' => $snapshot,
            'gateway_refund_id' => is_array($prior) ? ($prior['gateway_refund_id'] ?? null) : null,
        ];

        $existingSnapshot['orphan_captures'] = $orphans;

        $winningAttempt->update([
            'gateway_response_snapshot' => $existingSnapshot,
            'signature_verified_at' => $verifiedVia === 'signature'
                ? ($winningAttempt->signature_verified_at ?? now())
                : $winningAttempt->signature_verified_at,
            'webhook_verified_at' => $verifiedVia === 'webhook'
                ? ($winningAttempt->webhook_verified_at ?? now())
                : $winningAttempt->webhook_verified_at,
        ]);

        if (! ($this->gateway instanceof RazorpayPaymentGateway) || $razorpayPaymentId === '') {
            return;
        }

        try {
            $refundId = $this->gateway->refundCapturedPayment($razorpayPaymentId, $capturedPaise);
            $orphans[$razorpayPaymentId]['refund_status'] = 'refund_requested';
            $orphans[$razorpayPaymentId]['gateway_refund_id'] = $refundId;
            $orphans[$razorpayPaymentId]['refunded_at'] = now()->toIso8601String();
            $existingSnapshot['orphan_captures'] = $orphans;
            $winningAttempt->update([
                'gateway_response_snapshot' => $existingSnapshot,
            ]);
        } catch (\Throwable $exception) {
            $orphans[$razorpayPaymentId]['refund_status'] = 'pending_reconciliation';
            $orphans[$razorpayPaymentId]['failure_message'] = 'Orphan capture refund could not be initiated.';
            $existingSnapshot['orphan_captures'] = $orphans;
            $winningAttempt->update([
                'gateway_response_snapshot' => $existingSnapshot,
            ]);
            report($exception);
        }
    }

    private function requestOrphanRefund(RazorpayPayment $attempt, string $razorpayPaymentId, int $capturedPaise): void
    {
        if (! ($this->gateway instanceof RazorpayPaymentGateway) || $razorpayPaymentId === '') {
            return;
        }

        try {
            $refundId = $this->gateway->refundCapturedPayment($razorpayPaymentId, $capturedPaise);
            $attempt->update([
                'status' => RazorpayPaymentStatus::OrphanRefunded,
                'refund_status' => 'refund_requested',
                'refunded_at' => now(),
                'gateway_response_snapshot' => array_merge(
                    is_array($attempt->gateway_response_snapshot) ? $attempt->gateway_response_snapshot : [],
                    ['gateway_refund_id' => $refundId],
                ),
            ]);
        } catch (\Throwable) {
            $attempt->update([
                'refund_status' => 'pending_reconciliation',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function markAttemptAmountMismatch(
        RazorpayPayment $attempt,
        Order $order,
        User $actor,
        string $razorpayPaymentId,
        int $capturedPaise,
        array $snapshot,
        string $verifiedVia,
    ): void {
        $attempt->update([
            'razorpay_payment_id' => $razorpayPaymentId,
            'status' => RazorpayPaymentStatus::Captured,
            'is_winning_capture' => false,
            'refund_status' => 'pending_reconciliation',
            'captured_at' => now(),
            'signature_verified_at' => $verifiedVia === 'signature' ? now() : $attempt->signature_verified_at,
            'webhook_verified_at' => $verifiedVia === 'webhook' ? now() : $attempt->webhook_verified_at,
            'failure_message' => "Captured {$capturedPaise} paise; expected {$order->payable_amount_paise} paise.",
            'gateway_response_snapshot' => $snapshot,
        ]);

        if ($attempt->order_payment_id !== null) {
            OrderPayment::query()->whereKey($attempt->order_payment_id)->update([
                'status' => OrderPaymentRecordStatus::ReconciliationRequired,
                'captured_amount_paise' => $capturedPaise,
                'gateway_payment_id' => $razorpayPaymentId,
                'reconciliation_notes' => "Captured {$capturedPaise} paise; expected {$order->payable_amount_paise} paise.",
            ]);
        }

        $previous = $order->payment_status->value;
        $order->update([
            'payment_status' => OrderPaymentStatus::ReconciliationRequired,
            'updated_by' => $actor->id,
        ]);
        $this->lifecycle->recordTransition($order, 'payment', $previous, OrderPaymentStatus::ReconciliationRequired->value, $actor, 'Payment amount mismatch');
    }

    public function reconcilePaymentMismatch(
        User $actor,
        OrderPayment $payment,
        string $resolution,
        string $notes,
    ): OrderPayment {
        $order = $payment->order;
        Gate::forUser($actor)->authorize('reconcilePayment', $order);

        $cleanNotes = trim($notes);
        if ($cleanNotes === '') {
            throw ValidationException::withMessages([
                'notes' => 'Reconciliation notes are required.',
            ]);
        }

        if ($payment->status !== OrderPaymentRecordStatus::ReconciliationRequired) {
            throw ValidationException::withMessages([
                'payment' => 'Only payments in reconciliation_required status can be reconciled.',
            ]);
        }

        if ($resolution === 'gateway_reversed') {
            $updated = DB::transaction(function () use ($actor, $payment, $order, $cleanNotes): OrderPayment {
                $lockedPayment = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                $lockedPayment->update([
                    'status' => OrderPaymentRecordStatus::Failed,
                    'failure_reason' => 'Gateway-reversed mismatch: '.$cleanNotes,
                    'reconciliation_notes' => $cleanNotes,
                    'reconciled_at' => now(),
                    'reconciled_by' => $actor->id,
                ]);

                OrderPaymentEvent::query()->create([
                    'order_payment_id' => $lockedPayment->id,
                    'event_type' => 'reconciled_gateway_reversed',
                    'from_status' => OrderPaymentRecordStatus::ReconciliationRequired->value,
                    'to_status' => OrderPaymentRecordStatus::Failed->value,
                    'notes' => $cleanNotes,
                    'actor_user_id' => $actor->id,
                ]);

                $prevOrderPaymentStatus = $lockedOrder->payment_status->value;
                $lockedOrder->update([
                    'payment_status' => OrderPaymentStatus::Failed,
                    'updated_by' => $actor->id,
                ]);
                $this->lifecycle->recordTransition($lockedOrder, 'payment', $prevOrderPaymentStatus, OrderPaymentStatus::Failed->value, $actor, $cleanNotes);

                return $lockedPayment->fresh();
            }, 5);

            $this->auditLogger->log(
                action: 'orders.payment_reconciled',
                subject: $updated,
                targetLabel: $updated->payment_reference,
                newState: ['status' => $updated->status->value, 'resolution' => 'gateway_reversed'],
                reason: $cleanNotes,
            );

            return $updated;
        }

        if ($resolution === 'refund_captured') {
            $this->refundService->createMismatchRefundRequest($actor, $order, $payment, $cleanNotes);

            return $payment->fresh();
        }

        throw ValidationException::withMessages([
            'resolution' => 'Unsupported reconciliation resolution.',
        ]);
    }
}
