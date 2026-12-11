<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderReturnOperationType;
use App\Enums\OrderReturnStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderDeliveryHistory;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnInspectionLine;
use App\Models\OrderReturnItem;
use App\Models\OrderReturnOperation;
use App\Models\OrderReturnReceiptLine;
use App\Models\User;
use App\Support\QuantityScale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderReturnService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly OrderLifecycleService $lifecycle,
        private readonly AuditLogger $auditLogger,
        private readonly OrderMerchandiseRefundAccounting $merchandiseAccounting,
    ) {}

    /**
     * @param  array<int, array{order_item_id: int, received_quantity: string|int|float, notes?: string|null}>  $lines
     */
    public function receiveReturn(
        User $actor,
        Order $order,
        array $lines,
        string $idempotencyKey,
        ?string $notes = null,
    ): OrderReturnOperation {
        Gate::forUser($actor)->authorize('manageReturns', $order);

        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'At least one return receipt line is required.']);
        }

        $normalized = collect($lines)
            ->map(fn (array $line): array => [
                'order_item_id' => (int) $line['order_item_id'],
                'received_quantity' => (string) $line['received_quantity'],
                'notes' => isset($line['notes']) ? trim((string) $line['notes']) : null,
            ])
            ->sortBy('order_item_id')
            ->values()
            ->all();

        $payloadHash = hash('sha256', (string) json_encode([
            'order_id' => $order->id,
            'operation_type' => OrderReturnOperationType::Receipt->value,
            'lines' => $normalized,
            'notes' => $notes !== null ? trim($notes) : null,
        ]));

        $result = DB::transaction(function () use ($actor, $order, $normalized, $cleanKey, $payloadHash, $notes): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existingOp = OrderReturnOperation::query()
                ->where('order_id', $lockedOrder->id)
                ->where('operation_type', OrderReturnOperationType::Receipt->value)
                ->where('idempotency_key', $cleanKey)
                ->lockForUpdate()
                ->first();

            if ($existingOp !== null) {
                if ($existingOp->payload_hash !== $payloadHash) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Receipt idempotency key already used with a different payload.',
                    ]);
                }

                return ['operation' => $existingOp->load('receiptLines'), 'replayed' => true, 'return' => $existingOp->orderReturn];
            }

            if ($lockedOrder->order_status !== OrderStatus::ReturnPending) {
                throw ValidationException::withMessages([
                    'order' => 'Order must be in return_pending status to receive return batches.',
                ]);
            }

            $orderReturn = OrderReturn::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $returnItems = OrderReturnItem::query()
                ->where('order_return_id', $orderReturn->id)
                ->with('orderItem.product')
                ->lockForUpdate()
                ->get()
                ->keyBy('order_item_id');

            $prepared = [];
            foreach ($normalized as $index => $line) {
                $orderItemId = $line['order_item_id'];
                /** @var OrderReturnItem|null $returnItem */
                $returnItem = $returnItems->get($orderItemId);
                if ($returnItem === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.order_item_id" => 'Order item does not belong to this order return.',
                    ]);
                }

                $product = $returnItem->orderItem->product;
                $receiveMilli = QuantityScale::parseToMilli($line['received_quantity'], $product->unit_of_measure, "lines.{$index}.received_quantity");
                $dispatchedMilli = QuantityScale::fromDb($returnItem->dispatched_quantity);
                $prevReceivedMilli = QuantityScale::fromDb($returnItem->cumulative_received_quantity);

                if (($prevReceivedMilli + $receiveMilli) > $dispatchedMilli) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.received_quantity" => 'Cumulative received quantity cannot exceed dispatched quantity.',
                    ]);
                }

                $prepared[] = [
                    'return_item' => $returnItem,
                    'receive_milli' => $receiveMilli,
                    'new_received_milli' => $prevReceivedMilli + $receiveMilli,
                    'notes' => $line['notes'],
                ];
            }

            foreach ($prepared as $row) {
                $row['return_item']->update([
                    'cumulative_received_quantity' => QuantityScale::toDbString($row['new_received_milli']),
                ]);

                /** @var OrderItem $orderItem */
                $orderItem = $row['return_item']->orderItem;
                $orderItem = OrderItem::query()->whereKey($orderItem->id)->lockForUpdate()->firstOrFail();
                $this->merchandiseAccounting->consumeReturnQuantity(
                    $orderItem,
                    $row['receive_milli'],
                    'lines.received_quantity',
                );
            }

            $resultingStatus = $this->computeReturnStatus($orderReturn->fresh('items'));

            $operation = OrderReturnOperation::query()->create([
                'order_return_id' => $orderReturn->id,
                'order_id' => $lockedOrder->id,
                'operation_type' => OrderReturnOperationType::Receipt,
                'idempotency_key' => $cleanKey,
                'payload_hash' => $payloadHash,
                'resulting_status' => $resultingStatus,
                'notes' => $notes !== null ? trim($notes) : null,
                'actor_user_id' => $actor->id,
            ]);

            foreach ($prepared as $row) {
                /** @var OrderReturnItem $returnItem */
                $returnItem = $row['return_item'];
                OrderReturnReceiptLine::query()->create([
                    'order_return_operation_id' => $operation->id,
                    'order_return_id' => $orderReturn->id,
                    'order_id' => $lockedOrder->id,
                    'order_return_item_id' => $returnItem->id,
                    'order_item_id' => $returnItem->order_item_id,
                    'operation_type' => OrderReturnOperationType::Receipt->value,
                    'received_quantity' => QuantityScale::toDbString($row['receive_milli']),
                    'notes' => $row['notes'],
                ]);
            }

            $orderReturn->update([
                'status' => $resultingStatus,
            ]);

            return [
                'operation' => $operation->fresh('receiptLines'),
                'replayed' => false,
                'return' => $orderReturn->fresh(),
            ];
        }, 5);

        if (! $result['replayed']) {
            $this->auditLogger->log(
                action: 'orders.return_received',
                subject: $result['return'],
                targetLabel: "{$order->order_code} / {$result['return']->return_code}",
                newState: [
                    'return_status' => $result['return']->status->value,
                    'operation_id' => $result['operation']->id,
                ],
                reason: $notes,
            );
        }

        return $result['operation'];
    }

    /**
     * @param  array<int, array{order_item_id: int, sellable_quantity: string|int|float, damaged_quantity: string|int|float, notes?: string|null}>  $lines
     */
    public function inspectReturn(
        User $actor,
        Order $order,
        array $lines,
        string $idempotencyKey,
        ?string $notes = null,
    ): OrderReturnOperation {
        Gate::forUser($actor)->authorize('manageReturns', $order);

        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'At least one inspection line is required.']);
        }

        $normalized = collect($lines)
            ->map(fn (array $line): array => [
                'order_item_id' => (int) $line['order_item_id'],
                'sellable_quantity' => (string) ($line['sellable_quantity'] ?? '0'),
                'damaged_quantity' => (string) ($line['damaged_quantity'] ?? '0'),
                'notes' => isset($line['notes']) ? trim((string) $line['notes']) : null,
            ])
            ->sortBy('order_item_id')
            ->values()
            ->all();

        $payloadHash = hash('sha256', (string) json_encode([
            'order_id' => $order->id,
            'operation_type' => OrderReturnOperationType::Inspection->value,
            'lines' => $normalized,
            'notes' => $notes !== null ? trim($notes) : null,
        ]));

        $result = DB::transaction(function () use ($actor, $order, $normalized, $cleanKey, $payloadHash, $notes): array {
            $lockedOrder = Order::query()->whereKey($order->id)->with('assignedStore')->lockForUpdate()->firstOrFail();

            $existingOp = OrderReturnOperation::query()
                ->where('order_id', $lockedOrder->id)
                ->where('operation_type', OrderReturnOperationType::Inspection->value)
                ->where('idempotency_key', $cleanKey)
                ->lockForUpdate()
                ->first();

            if ($existingOp !== null) {
                if ($existingOp->payload_hash !== $payloadHash) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Inspection idempotency key already used with a different payload.',
                    ]);
                }

                return ['operation' => $existingOp->load('inspectionLines'), 'replayed' => true, 'return' => $existingOp->orderReturn];
            }

            if ($lockedOrder->order_status !== OrderStatus::ReturnPending) {
                throw ValidationException::withMessages([
                    'order' => 'Order must be in return_pending status to inspect returned items.',
                ]);
            }

            $orderReturn = OrderReturn::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $returnItems = OrderReturnItem::query()
                ->where('order_return_id', $orderReturn->id)
                ->with('orderItem.product')
                ->lockForUpdate()
                ->get()
                ->keyBy('order_item_id');

            $prepared = [];
            foreach ($normalized as $index => $line) {
                $orderItemId = $line['order_item_id'];
                /** @var OrderReturnItem|null $returnItem */
                $returnItem = $returnItems->get($orderItemId);
                if ($returnItem === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.order_item_id" => 'Order item does not belong to this order return.',
                    ]);
                }

                $product = $returnItem->orderItem->product;
                $sellableMilli = QuantityScale::parseToMilli($line['sellable_quantity'], $product->unit_of_measure, "lines.{$index}.sellable_quantity", allowZero: true);
                $damagedMilli = QuantityScale::parseToMilli($line['damaged_quantity'], $product->unit_of_measure, "lines.{$index}.damaged_quantity", allowZero: true);

                if (($sellableMilli + $damagedMilli) <= 0) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.sellable_quantity" => 'Inspection line must specify a positive sellable or damaged quantity.',
                    ]);
                }

                $receivedMilli = QuantityScale::fromDb($returnItem->cumulative_received_quantity);
                $prevSellableMilli = QuantityScale::fromDb($returnItem->cumulative_sellable_quantity);
                $prevDamagedMilli = QuantityScale::fromDb($returnItem->cumulative_damaged_quantity);

                if (($prevSellableMilli + $prevDamagedMilli + $sellableMilli + $damagedMilli) > $receivedMilli) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.sellable_quantity" => 'Inspected quantity cannot exceed physically received quantity.',
                    ]);
                }

                $prepared[] = [
                    'return_item' => $returnItem,
                    'order_item' => $returnItem->orderItem,
                    'product' => $product,
                    'sellable_milli' => $sellableMilli,
                    'damaged_milli' => $damagedMilli,
                    'new_sellable_milli' => $prevSellableMilli + $sellableMilli,
                    'new_damaged_milli' => $prevDamagedMilli + $damagedMilli,
                    'notes' => $line['notes'],
                ];
            }

            foreach ($prepared as $row) {
                $row['return_item']->update([
                    'cumulative_sellable_quantity' => QuantityScale::toDbString($row['new_sellable_milli']),
                    'cumulative_damaged_quantity' => QuantityScale::toDbString($row['new_damaged_milli']),
                ]);
            }

            $resultingStatus = $this->computeReturnStatus($orderReturn->fresh('items'));

            $operation = OrderReturnOperation::query()->create([
                'order_return_id' => $orderReturn->id,
                'order_id' => $lockedOrder->id,
                'operation_type' => OrderReturnOperationType::Inspection,
                'idempotency_key' => $cleanKey,
                'payload_hash' => $payloadHash,
                'resulting_status' => $resultingStatus,
                'notes' => $notes !== null ? trim($notes) : null,
                'actor_user_id' => $actor->id,
            ]);

            $store = $lockedOrder->assignedStore;

            foreach ($prepared as $row) {
                /** @var OrderReturnItem $returnItem */
                $returnItem = $row['return_item'];
                $sellableMilli = $row['sellable_milli'];
                $damagedMilli = $row['damaged_milli'];
                $movement = null;

                if ($sellableMilli > 0) {
                    $movement = $this->inventoryService->restockReturnedOrderItem(
                        actor: $actor,
                        store: $store,
                        product: $row['product'],
                        orderReturn: $orderReturn,
                        sellableMilli: $sellableMilli,
                        notes: $row['notes'],
                    );

                    // Mandatory 7-point persisted OrderRestock verification before commit
                    $persistedMovement = $movement->fresh();
                    $movementTypeValue = $persistedMovement?->movement_type instanceof InventoryMovementType
                        ? $persistedMovement->movement_type->value
                        : (string) ($persistedMovement?->movement_type ?? '');

                    if (
                        $persistedMovement === null
                        || $movementTypeValue !== InventoryMovementType::OrderRestock->value
                        || (int) $persistedMovement->local_store_id !== (int) $lockedOrder->assigned_store_id
                        || (int) $persistedMovement->product_id !== (int) $row['order_item']->product_id
                        || QuantityScale::fromDb($persistedMovement->quantity_delta) !== $sellableMilli
                        || $persistedMovement->reference_type !== OrderReturn::class
                        || (int) $persistedMovement->reference_id !== (int) $orderReturn->id
                    ) {
                        throw new RuntimeException('Persisted OrderRestock movement failed ownership verification.');
                    }
                }

                $inspectionLine = OrderReturnInspectionLine::query()->create([
                    'order_return_operation_id' => $operation->id,
                    'order_return_id' => $orderReturn->id,
                    'order_id' => $lockedOrder->id,
                    'order_return_item_id' => $returnItem->id,
                    'order_item_id' => $returnItem->order_item_id,
                    'operation_type' => OrderReturnOperationType::Inspection->value,
                    'sellable_quantity' => QuantityScale::toDbString($sellableMilli),
                    'damaged_quantity' => QuantityScale::toDbString($damagedMilli),
                    'inventory_movement_id' => $movement?->id,
                    'notes' => $row['notes'],
                ]);

                if ($movement !== null && (int) $inspectionLine->inventory_movement_id !== (int) $movement->id) {
                    throw new RuntimeException('Inspection line inventory_movement_id link verification failed.');
                }
            }

            $orderReturn->update([
                'status' => $resultingStatus,
                'completed_at' => $resultingStatus === OrderReturnStatus::Inspected ? now() : null,
            ]);

            if ($resultingStatus === OrderReturnStatus::Inspected) {
                $prevOrderStatus = $lockedOrder->order_status->value;
                $prevDeliveryStatus = $lockedOrder->delivery_status->value;

                $lockedOrder->update([
                    'order_status' => OrderStatus::ReturnedToStore,
                    'delivery_status' => OrderDeliveryStatus::ReturnedToStore,
                    'updated_by' => $actor->id,
                ]);

                $this->lifecycle->recordTransition($lockedOrder, 'order', $prevOrderStatus, OrderStatus::ReturnedToStore->value, $actor, 'All returned items inspected');
                $this->lifecycle->recordTransition($lockedOrder, 'delivery', $prevDeliveryStatus, OrderDeliveryStatus::ReturnedToStore->value, $actor, 'Returned to store');

                OrderDeliveryHistory::query()->create([
                    'order_id' => $lockedOrder->id,
                    'delivery_partner_id' => $lockedOrder->assigned_delivery_partner_id,
                    'attempt_number' => max(1, (int) OrderDeliveryHistory::query()->where('order_id', $lockedOrder->id)->max('attempt_number')),
                    'event_type' => 'returned_to_store',
                    'notes' => $notes ?? 'All dispatched units returned and inspected.',
                    'actor_user_id' => $actor->id,
                ]);
            }

            return [
                'operation' => $operation->fresh('inspectionLines'),
                'replayed' => false,
                'return' => $orderReturn->fresh(),
            ];
        }, 5);

        if (! $result['replayed']) {
            $this->auditLogger->log(
                action: 'orders.return_inspected',
                subject: $result['return'],
                targetLabel: "{$order->order_code} / {$result['return']->return_code}",
                newState: [
                    'return_status' => $result['return']->status->value,
                    'operation_id' => $result['operation']->id,
                ],
                reason: $notes,
            );
        }

        return $result['operation'];
    }

    private function computeReturnStatus(OrderReturn $orderReturn): OrderReturnStatus
    {
        $items = $orderReturn->items;
        $totalDispatched = 0;
        $totalReceived = 0;
        $totalInspected = 0;

        foreach ($items as $item) {
            $totalDispatched += QuantityScale::fromDb($item->dispatched_quantity);
            $totalReceived += QuantityScale::fromDb($item->cumulative_received_quantity);
            $totalInspected += QuantityScale::fromDb($item->cumulative_sellable_quantity)
                + QuantityScale::fromDb($item->cumulative_damaged_quantity);
        }

        if ($totalReceived === 0) {
            return OrderReturnStatus::PendingReceipt;
        }

        if ($totalInspected >= $totalDispatched) {
            return OrderReturnStatus::Inspected;
        }

        if ($totalInspected > 0) {
            return OrderReturnStatus::PartiallyInspected;
        }

        if ($totalReceived >= $totalDispatched) {
            return OrderReturnStatus::ReceivedPendingInspection;
        }

        return OrderReturnStatus::PartiallyReceived;
    }
}
