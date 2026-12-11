<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\CouponRedemptionStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderPayment;
use App\Models\OrderPaymentEvent;
use App\Models\User;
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

            $gatewayResponse = $this->gateway->chargeOrder(
                $lockedOrder,
                $method,
                (int) $lockedOrder->payable_amount_paise,
                $cleanKey,
                $gatewayOptions,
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
                    $resolvedIndependentPartner = $this->eligibility->eligibleIndependentPartnersForAutoAssign($lockedOrder->serviceArea)->first();
                }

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
                    }
                }

                if ($lockedOrder->assigned_store_id !== null) {
                    $reservationResult = $this->inventoryService->reserveForOrder($actor, $lockedOrder, $lockedOrder->assignedStore, "Order {$lockedOrder->order_code} confirmed");
                    if ($reservationResult['success']) {
                        $lockedOrder->update([
                            'order_status' => OrderStatus::Confirmed,
                            'confirmed_at' => now(),
                            'updated_by' => $actor->id,
                        ]);
                        $this->lifecycle->recordTransition($lockedOrder, 'order', OrderStatus::Placed->value, OrderStatus::Confirmed->value, $actor, 'Inventory reserved');
                        $this->lifecycle->syncReservationStatus($lockedOrder, $actor, 'Inventory reserved at confirmation');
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
                    }
                }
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
