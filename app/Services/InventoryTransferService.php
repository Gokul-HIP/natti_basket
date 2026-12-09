<?php

namespace App\Services;

use App\Enums\InventoryDispositionType;
use App\Enums\InventoryMovementType;
use App\Enums\InventoryOperationType;
use App\Enums\InventoryTransferStatus;
use App\Models\InventoryMovement;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferItem;
use App\Models\InventoryTransferOperation;
use App\Models\InventoryTransferReceipt;
use App\Models\InventoryTransferReconciliation;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Models\User;
use App\Support\QuantityScale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InventoryTransferService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Request a new inter-store transfer.
     *
     * @param  list<array{product_id: int|string, quantity: string|int|float}>  $items
     *
     * @throws ValidationException
     */
    public function requestTransfer(
        User $actor,
        LocalStore $fromStore,
        LocalStore $toStore,
        array $items,
        ?string $notes = null,
    ): InventoryTransfer {
        Gate::forUser($actor)->authorize('create', [InventoryTransfer::class, $fromStore]);

        if ($fromStore->id === $toStore->id) {
            throw ValidationException::withMessages([
                'to_store_id' => 'Source and destination stores must be different.',
            ]);
        }

        if (! $fromStore->is_active || ! $toStore->is_active) {
            throw ValidationException::withMessages([
                'from_store_id' => 'Both source and destination stores must be active.',
            ]);
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'At least one product item is required for a transfer.',
            ]);
        }

        $parsedItems = [];
        $seenProducts = [];

        foreach ($items as $idx => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            if ($productId <= 0 || isset($seenProducts[$productId])) {
                throw ValidationException::withMessages([
                    "items.{$idx}.product_id" => 'Each transfer line must reference a unique valid product.',
                ]);
            }
            $seenProducts[$productId] = true;

            $product = Product::query()->find($productId);
            if ($product === null || ! $product->is_active) {
                throw ValidationException::withMessages([
                    "items.{$idx}.product_id" => 'Selected product is missing or inactive.',
                ]);
            }

            $qtyMilli = QuantityScale::parseToMilli($item['quantity'] ?? '', $product->unit_of_measure, "items.{$idx}.quantity");
            $parsedItems[] = [
                'product' => $product,
                'qty_milli' => $qtyMilli,
            ];
        }

        $transfer = $this->sequences->withRetry(function () use ($actor, $fromStore, $toStore, $parsedItems, $notes): InventoryTransfer {
            return DB::transaction(function () use ($actor, $fromStore, $toStore, $parsedItems, $notes): InventoryTransfer {
                $code = $this->sequences->nextCode('inventory_transfer_code', 'NB-TRF-');

                $transfer = InventoryTransfer::create([
                    'transfer_code' => $code,
                    'from_store_id' => $fromStore->id,
                    'to_store_id' => $toStore->id,
                    'status' => InventoryTransferStatus::Pending->value,
                    'notes' => trim((string) ($notes ?? '')) ?: null,
                    'requested_by' => $actor->id,
                ]);

                foreach ($parsedItems as $row) {
                    InventoryTransferItem::create([
                        'inventory_transfer_id' => $transfer->id,
                        'product_id' => $row['product']->id,
                        'requested_quantity' => QuantityScale::toDbString($row['qty_milli']),
                    ]);
                }

                return $transfer->load(['fromStore', 'toStore', 'items.product']);
            }, 5);
        });

        $this->auditLogger->log(
            action: 'inventory_transfer.requested',
            subject: $transfer,
            targetLabel: "{$transfer->transfer_code}: {$fromStore->store_code} → {$toStore->store_code}",
            newState: ['status' => $transfer->status->value, 'item_count' => count($parsedItems)],
        );

        return $transfer;
    }

    /**
     * Approve a pending transfer after checking source available stock.
     *
     * @throws ValidationException
     */
    public function approve(User $actor, InventoryTransfer $transfer): InventoryTransfer
    {
        Gate::forUser($actor)->authorize('approve', $transfer);

        $updated = DB::transaction(function () use ($actor, $transfer): InventoryTransfer {
            $locked = InventoryTransfer::query()->with(['items.product', 'fromStore'])->lockForUpdate()->findOrFail($transfer->id);

            if ($locked->status !== InventoryTransferStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending transfers can be approved.']);
            }

            $this->assertSourceAvailableStock($locked);

            $locked->update([
                'status' => InventoryTransferStatus::Approved->value,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            return $locked->fresh(['fromStore', 'toStore', 'items.product']);
        }, 5);

        $this->auditLogger->log(
            action: 'inventory_transfer.approved',
            subject: $updated,
            targetLabel: $updated->transfer_code,
            previousState: ['status' => InventoryTransferStatus::Pending->value],
            newState: ['status' => $updated->status->value],
        );

        return $updated;
    }

    /**
     * Reject a pending transfer.
     *
     * @throws ValidationException
     */
    public function reject(User $actor, InventoryTransfer $transfer, string $reason): InventoryTransfer
    {
        Gate::forUser($actor)->authorize('reject', $transfer);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required.']);
        }

        $updated = DB::transaction(function () use ($actor, $transfer, $cleanReason): InventoryTransfer {
            $locked = InventoryTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if ($locked->status !== InventoryTransferStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending transfers can be rejected.']);
            }

            $locked->update([
                'status' => InventoryTransferStatus::Rejected->value,
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => $cleanReason,
            ]);

            return $locked->fresh(['fromStore', 'toStore', 'items.product']);
        }, 5);

        $this->auditLogger->log(
            action: 'inventory_transfer.rejected',
            subject: $updated,
            targetLabel: $updated->transfer_code,
            previousState: ['status' => InventoryTransferStatus::Pending->value],
            newState: ['status' => $updated->status->value],
            reason: $cleanReason,
        );

        return $updated;
    }

    /**
     * Cancel a pending or approved transfer (never allowed after dispatch).
     *
     * @throws ValidationException
     */
    public function cancel(User $actor, InventoryTransfer $transfer, string $reason): InventoryTransfer
    {
        Gate::forUser($actor)->authorize('cancel', $transfer);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A cancellation reason is required.']);
        }

        [$updated, $previousStatus] = DB::transaction(function () use ($actor, $transfer, $cleanReason): array {
            $locked = InventoryTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if (! in_array($locked->status, [InventoryTransferStatus::Pending, InventoryTransferStatus::Approved], true)) {
                throw ValidationException::withMessages(['status' => 'Only pending or approved transfers can be cancelled.']);
            }

            $prev = $locked->status->value;

            $locked->update([
                'status' => InventoryTransferStatus::Cancelled->value,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $cleanReason,
            ]);

            return [$locked->fresh(['fromStore', 'toStore', 'items.product']), $prev];
        }, 5);

        $this->auditLogger->log(
            action: 'inventory_transfer.cancelled',
            subject: $updated,
            targetLabel: $updated->transfer_code,
            previousState: ['status' => $previousStatus],
            newState: ['status' => $updated->status->value],
            reason: $cleanReason,
        );

        return $updated;
    }

    /**
     * Dispatch an approved transfer: deducts source stock into in-transit state.
     *
     * @throws ValidationException
     */
    public function dispatch(User $actor, InventoryTransfer $transfer): InventoryTransfer
    {
        Gate::forUser($actor)->authorize('dispatch', $transfer);

        $updated = DB::transaction(function () use ($actor, $transfer): InventoryTransfer {
            $locked = InventoryTransfer::query()->with(['items.product', 'fromStore'])->lockForUpdate()->findOrFail($transfer->id);

            if ($locked->status !== InventoryTransferStatus::Approved) {
                throw ValidationException::withMessages(['status' => 'Only approved transfers can be dispatched.']);
            }

            $items = $locked->items->sortBy('product_id')->values();
            $lockedInventories = [];

            foreach ($items as $item) {
                $inventory = StoreInventory::query()
                    ->where('local_store_id', $locked->from_store_id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();

                $requestedMilli = QuantityScale::fromDb($item->requested_quantity);
                $availableMilli = $inventory ? $inventory->availableMilli() : 0;

                if ($inventory === null || $availableMilli < $requestedMilli) {
                    throw ValidationException::withMessages([
                        'stock' => "Insufficient available stock at {$locked->fromStore->name} for {$item->product->name}.",
                    ]);
                }

                $lockedInventories[$item->id] = [$inventory, $requestedMilli];
            }

            foreach ($items as $item) {
                [$inventory, $qtyMilli] = $lockedInventories[$item->id];
                $onHandMilli = $inventory->onHandMilli();
                $newOnHandMilli = $onHandMilli - $qtyMilli;

                $beforeStr = QuantityScale::toDbString($onHandMilli);
                $afterStr = QuantityScale::toDbString($newOnHandMilli);
                $qtyStr = QuantityScale::toDbString($qtyMilli);

                $inventory->update([
                    'quantity_on_hand' => $afterStr,
                    'last_movement_at' => now(),
                    'updated_by' => $actor->id,
                ]);

                $item->update([
                    'dispatched_quantity' => $qtyStr,
                ]);

                InventoryMovement::create([
                    'store_inventory_id' => $inventory->id,
                    'local_store_id' => $locked->from_store_id,
                    'product_id' => $item->product_id,
                    'movement_type' => InventoryMovementType::TransferOut->value,
                    'quantity_delta' => QuantityScale::toDbString(-$qtyMilli),
                    'balance_before' => $beforeStr,
                    'balance_after' => $afterStr,
                    'reason' => "Dispatched under transfer {$locked->transfer_code}",
                    'reference_type' => InventoryTransfer::class,
                    'reference_id' => $locked->id,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            $locked->update([
                'status' => InventoryTransferStatus::Dispatched->value,
                'dispatched_by' => $actor->id,
                'dispatched_at' => now(),
            ]);

            return $locked->fresh(['fromStore', 'toStore', 'items.product']);
        }, 5);

        $this->auditLogger->log(
            action: 'inventory_transfer.dispatched',
            subject: $updated,
            targetLabel: $updated->transfer_code,
            previousState: ['status' => InventoryTransferStatus::Approved->value],
            newState: ['status' => $updated->status->value],
        );

        return $updated;
    }

    /**
     * Record an incremental, request-idempotent physical receipt at the destination store.
     *
     * @param  list<array{inventory_transfer_item_id: int|string, quantity: string|int|float, discrepancy_reason?: ?string}>  $itemReceipts
     *
     * @throws ValidationException
     */
    public function receive(
        User $actor,
        InventoryTransfer $transfer,
        array $itemReceipts,
        string $idempotencyKey,
        ?string $notes = null,
    ): InventoryTransferOperation {
        // Authorization MUST run before idempotency lookup
        Gate::forUser($actor)->authorize('receive', $transfer);

        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '' || strlen($cleanKey) > 64) {
            throw ValidationException::withMessages(['idempotency_key' => 'A valid idempotency key (1–64 chars) is required.']);
        }

        if ($itemReceipts === []) {
            throw ValidationException::withMessages(['items' => 'At least one receipt line is required.']);
        }

        $cleanNotes = trim((string) ($notes ?? '')) ?: null;

        // Normalize & sort items deterministically before hashing
        $normalizedEntries = $this->normalizeReceiptEntries($transfer, $itemReceipts);
        $payloadHash = $this->hashPayload([
            'transfer_id' => $transfer->id,
            'operation_type' => InventoryOperationType::Receipt->value,
            'notes' => $cleanNotes,
            'items' => array_map(static fn (array $e): array => [
                'inventory_transfer_item_id' => $e['item_id'],
                'quantity_milli' => $e['qty_milli'],
                'discrepancy_reason' => $e['discrepancy_reason'],
            ], $normalizedEntries),
        ]);

        [$operation, $wasReplay, $previousStatus, $resultingStatus] = DB::transaction(function () use (
            $actor,
            $transfer,
            $normalizedEntries,
            $cleanKey,
            $payloadHash,
            $cleanNotes,
        ): array {
            $locked = InventoryTransfer::query()->with(['items.product', 'toStore'])->lockForUpdate()->findOrFail($transfer->id);

            $existingOp = InventoryTransferOperation::query()
                ->where('inventory_transfer_id', $locked->id)
                ->where('operation_type', InventoryOperationType::Receipt->value)
                ->where('idempotency_key', $cleanKey)
                ->first();

            if ($existingOp !== null) {
                if (! hash_equals($existingOp->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Idempotency key cannot be reused with a different receipt payload.',
                    ]);
                }

                return [
                    $existingOp->load(['transfer.items.product', 'receipts.movement']),
                    true,
                    $locked->status->value,
                    $existingOp->resulting_status->value,
                ];
            }

            if (! in_array($locked->status, [InventoryTransferStatus::Dispatched, InventoryTransferStatus::PartiallyReceived], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Receipts can only be recorded on dispatched or partially received transfers.',
                ]);
            }

            $itemsById = $locked->items->keyBy('id');
            $hasPositiveReceipt = false;
            $deltaByItemId = [];

            foreach ($normalizedEntries as $entry) {
                $item = $itemsById->get($entry['item_id']);
                if ($item === null) {
                    throw ValidationException::withMessages([
                        'items' => 'Receipt item does not belong to this transfer.',
                    ]);
                }

                $unresolvedMilli = $item->unresolvedInTransitMilli();
                if ($entry['qty_milli'] > $unresolvedMilli) {
                    throw ValidationException::withMessages([
                        'items' => "Receipt quantity for {$item->product->name} exceeds unresolved in-transit quantity.",
                    ]);
                }

                if ($entry['qty_milli'] > 0) {
                    $hasPositiveReceipt = true;
                }

                $deltaByItemId[$item->id] = $entry;
            }

            if (! $hasPositiveReceipt) {
                throw ValidationException::withMessages([
                    'items' => 'At least one item must have a positive received quantity.',
                ]);
            }

            // Compute final resulting_status BEFORE inserting immutable operation record
            $remainingUnresolvedMilli = 0;
            foreach ($locked->items as $item) {
                $deltaMilli = $deltaByItemId[$item->id]['qty_milli'] ?? 0;
                $remainingUnresolvedMilli += ($item->unresolvedInTransitMilli() - $deltaMilli);
            }

            $nextStatus = $remainingUnresolvedMilli === 0
                ? InventoryTransferStatus::Received
                : InventoryTransferStatus::PartiallyReceived;

            $operation = InventoryTransferOperation::create([
                'inventory_transfer_id' => $locked->id,
                'operation_type' => InventoryOperationType::Receipt->value,
                'idempotency_key' => $cleanKey,
                'payload_hash' => $payloadHash,
                'resulting_status' => $nextStatus->value,
                'notes' => $cleanNotes,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            // Lock destination inventories in deterministic product_id ASC order
            $itemsToCredit = $locked->items
                ->filter(static fn (InventoryTransferItem $item): bool => ($deltaByItemId[$item->id]['qty_milli'] ?? 0) > 0)
                ->sortBy('product_id');

            foreach ($itemsToCredit as $item) {
                $entry = $deltaByItemId[$item->id];
                $qtyMilli = $entry['qty_milli'];
                $destInventory = $this->inventoryService->lockOrCreateInventory($actor, $locked->toStore, $item->product);

                $onHandMilli = $destInventory->onHandMilli();
                $newOnHandMilli = $onHandMilli + $qtyMilli;
                $beforeStr = QuantityScale::toDbString($onHandMilli);
                $afterStr = QuantityScale::toDbString($newOnHandMilli);
                $qtyStr = QuantityScale::toDbString($qtyMilli);

                $destInventory->update([
                    'quantity_on_hand' => $afterStr,
                    'last_movement_at' => now(),
                    'updated_by' => $actor->id,
                ]);

                $newReceivedMilli = $item->receivedMilli() + $qtyMilli;
                $item->update([
                    'received_quantity' => QuantityScale::toDbString($newReceivedMilli),
                    'discrepancy_reason' => $entry['discrepancy_reason'] ?? $item->discrepancy_reason,
                ]);

                $movement = InventoryMovement::create([
                    'store_inventory_id' => $destInventory->id,
                    'local_store_id' => $locked->to_store_id,
                    'product_id' => $item->product_id,
                    'movement_type' => InventoryMovementType::TransferIn->value,
                    'quantity_delta' => $qtyStr,
                    'balance_before' => $beforeStr,
                    'balance_after' => $afterStr,
                    'reason' => "Received under transfer {$locked->transfer_code}",
                    'reference_type' => InventoryTransfer::class,
                    'reference_id' => $locked->id,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);

                InventoryTransferReceipt::create([
                    'operation_id' => $operation->id,
                    'inventory_transfer_id' => $locked->id,
                    'inventory_transfer_item_id' => $item->id,
                    'quantity' => $qtyStr,
                    'notes' => $cleanNotes,
                    'inventory_movement_id' => $movement->id,
                    'received_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            // Persist any discrepancy_reason on items with 0 receipt in this batch
            foreach ($deltaByItemId as $itemId => $entry) {
                if ($entry['qty_milli'] === 0 && $entry['discrepancy_reason'] !== null) {
                    $itemsById->get($itemId)?->update(['discrepancy_reason' => $entry['discrepancy_reason']]);
                }
            }

            $prevStatus = $locked->status->value;
            $locked->update([
                'status' => $nextStatus->value,
                'received_by' => $actor->id,
                'received_at' => now(),
            ]);

            return [
                $operation->load(['transfer.items.product', 'receipts.movement']),
                false,
                $prevStatus,
                $nextStatus->value,
            ];
        }, 5);

        if (! $wasReplay) {
            $this->auditLogger->log(
                action: $resultingStatus === InventoryTransferStatus::Received->value
                    ? 'inventory_transfer.received'
                    : 'inventory_transfer.partially_received',
                subject: $operation->transfer,
                targetLabel: $operation->transfer->transfer_code,
                previousState: ['status' => $previousStatus],
                newState: ['status' => $resultingStatus, 'operation_id' => $operation->id],
                reason: $cleanNotes,
            );
        }

        return $operation;
    }

    /**
     * Record a multi-step, request-idempotent discrepancy reconciliation on a partially_received transfer.
     *
     * @param  list<array{inventory_transfer_item_id: int|string, disposition_type: string, quantity: string|int|float, reason: string, notes?: ?string, confirm_physical_return?: bool}>  $dispositions
     *
     * @throws ValidationException
     */
    public function reconcile(
        User $actor,
        InventoryTransfer $transfer,
        array $dispositions,
        string $idempotencyKey,
        ?string $notes = null,
    ): InventoryTransferOperation {
        // Authorization MUST run before idempotency lookup
        Gate::forUser($actor)->authorize('reconcile', $transfer);

        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '' || strlen($cleanKey) > 64) {
            throw ValidationException::withMessages(['idempotency_key' => 'A valid idempotency key (1–64 chars) is required.']);
        }

        if ($dispositions === []) {
            throw ValidationException::withMessages(['dispositions' => 'At least one disposition entry is required.']);
        }

        $cleanNotes = trim((string) ($notes ?? '')) ?: null;
        $normalizedEntries = $this->normalizeReconciliationEntries($transfer, $dispositions);
        $payloadHash = $this->hashPayload([
            'transfer_id' => $transfer->id,
            'operation_type' => InventoryOperationType::Reconciliation->value,
            'notes' => $cleanNotes,
            'dispositions' => array_map(static fn (array $e): array => [
                'inventory_transfer_item_id' => $e['item_id'],
                'disposition_type' => $e['disposition']->value,
                'quantity_milli' => $e['qty_milli'],
                'reason' => $e['reason'],
                'notes' => $e['notes'],
                'confirm_physical_return' => $e['confirm_physical_return'],
            ], $normalizedEntries),
        ]);

        [$operation, $wasReplay, $resultingStatus] = DB::transaction(function () use (
            $actor,
            $transfer,
            $normalizedEntries,
            $cleanKey,
            $payloadHash,
            $cleanNotes,
        ): array {
            $locked = InventoryTransfer::query()->with(['items.product', 'fromStore'])->lockForUpdate()->findOrFail($transfer->id);

            $existingOp = InventoryTransferOperation::query()
                ->where('inventory_transfer_id', $locked->id)
                ->where('operation_type', InventoryOperationType::Reconciliation->value)
                ->where('idempotency_key', $cleanKey)
                ->first();

            if ($existingOp !== null) {
                if (! hash_equals($existingOp->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Idempotency key cannot be reused with a different reconciliation payload.',
                    ]);
                }

                return [
                    $existingOp->load(['transfer.items.product', 'reconciliations.movement']),
                    true,
                    $existingOp->resulting_status->value,
                ];
            }

            if ($locked->status !== InventoryTransferStatus::PartiallyReceived) {
                throw ValidationException::withMessages([
                    'status' => 'Reconciliation is only allowed on partially received transfers.',
                ]);
            }

            $itemsById = $locked->items->keyBy('id');
            $totalDeltaByItem = [];

            foreach ($normalizedEntries as $entry) {
                $item = $itemsById->get($entry['item_id']);
                if ($item === null) {
                    throw ValidationException::withMessages([
                        'dispositions' => 'Disposition item does not belong to this transfer.',
                    ]);
                }

                if ($entry['disposition'] === InventoryDispositionType::Returned && ! $entry['confirm_physical_return']) {
                    throw ValidationException::withMessages([
                        'dispositions' => 'Returned quantities require explicit physical return confirmation.',
                    ]);
                }

                $totalDeltaByItem[$item->id] = ($totalDeltaByItem[$item->id] ?? 0) + $entry['qty_milli'];
            }

            foreach ($totalDeltaByItem as $itemId => $deltaSumMilli) {
                $item = $itemsById->get($itemId);
                if ($deltaSumMilli > $item->unresolvedInTransitMilli()) {
                    throw ValidationException::withMessages([
                        'dispositions' => "Disposition total for {$item->product->name} exceeds unresolved in-transit quantity.",
                    ]);
                }
            }

            // Compute final resulting_status BEFORE inserting immutable operation record
            $remainingUnresolvedMilli = 0;
            foreach ($locked->items as $item) {
                $deltaMilli = $totalDeltaByItem[$item->id] ?? 0;
                $remainingUnresolvedMilli += ($item->unresolvedInTransitMilli() - $deltaMilli);
            }

            $nextStatus = $remainingUnresolvedMilli === 0
                ? InventoryTransferStatus::Reconciled
                : InventoryTransferStatus::PartiallyReceived;

            $operation = InventoryTransferOperation::create([
                'inventory_transfer_id' => $locked->id,
                'operation_type' => InventoryOperationType::Reconciliation->value,
                'idempotency_key' => $cleanKey,
                'payload_hash' => $payloadHash,
                'resulting_status' => $nextStatus->value,
                'notes' => $cleanNotes,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            // Pre-lock source inventories for returned items in deterministic product_id ASC order
            $returnedProductIds = collect($normalizedEntries)
                ->filter(static fn (array $e): bool => $e['disposition'] === InventoryDispositionType::Returned)
                ->map(static fn (array $e): int => $itemsById->get($e['item_id'])->product_id)
                ->unique()
                ->sort()
                ->values();

            $sourceInventoriesByProduct = [];
            foreach ($returnedProductIds as $productId) {
                $product = $locked->items->firstWhere('product_id', $productId)->product;
                $sourceInventoriesByProduct[$productId] = $this->inventoryService->lockOrCreateInventory($actor, $locked->fromStore, $product);
            }

            foreach ($normalizedEntries as $entry) {
                $item = $itemsById->get($entry['item_id']);
                $qtyMilli = $entry['qty_milli'];
                $qtyStr = QuantityScale::toDbString($qtyMilli);
                $movement = null;

                if ($entry['disposition'] === InventoryDispositionType::Returned) {
                    $sourceInv = $sourceInventoriesByProduct[$item->product_id];
                    $onHandMilli = $sourceInv->onHandMilli();
                    $newOnHandMilli = $onHandMilli + $qtyMilli;
                    $beforeStr = QuantityScale::toDbString($onHandMilli);
                    $afterStr = QuantityScale::toDbString($newOnHandMilli);

                    $sourceInv->update([
                        'quantity_on_hand' => $afterStr,
                        'last_movement_at' => now(),
                        'updated_by' => $actor->id,
                    ]);

                    $movement = InventoryMovement::create([
                        'store_inventory_id' => $sourceInv->id,
                        'local_store_id' => $locked->from_store_id,
                        'product_id' => $item->product_id,
                        'movement_type' => InventoryMovementType::TransferReturnIn->value,
                        'quantity_delta' => $qtyStr,
                        'balance_before' => $beforeStr,
                        'balance_after' => $afterStr,
                        'reason' => "Physical return confirmed for {$locked->transfer_code}: {$entry['reason']}",
                        'reference_type' => InventoryTransfer::class,
                        'reference_id' => $locked->id,
                        'created_by' => $actor->id,
                        'created_at' => now(),
                    ]);

                    $item->update([
                        'returned_quantity' => QuantityScale::toDbString($item->returnedMilli() + $qtyMilli),
                    ]);
                } elseif ($entry['disposition'] === InventoryDispositionType::Lost) {
                    $item->update([
                        'lost_quantity' => QuantityScale::toDbString($item->lostMilli() + $qtyMilli),
                    ]);
                } else {
                    $item->update([
                        'damaged_quantity' => QuantityScale::toDbString($item->damagedMilli() + $qtyMilli),
                    ]);
                }

                InventoryTransferReconciliation::create([
                    'operation_id' => $operation->id,
                    'inventory_transfer_id' => $locked->id,
                    'inventory_transfer_item_id' => $item->id,
                    'disposition_type' => $entry['disposition']->value,
                    'quantity' => $qtyStr,
                    'reason' => $entry['reason'],
                    'notes' => $entry['notes'],
                    'physical_return_confirmed' => $entry['confirm_physical_return'],
                    'inventory_movement_id' => $movement?->id,
                    'reconciled_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            if ($nextStatus !== $locked->status) {
                $locked->update([
                    'status' => $nextStatus->value,
                ]);
            }

            return [
                $operation->load(['transfer.items.product', 'reconciliations.movement']),
                false,
                $nextStatus->value,
            ];
        }, 5);

        if (! $wasReplay) {
            $this->auditLogger->log(
                action: $resultingStatus === InventoryTransferStatus::Reconciled->value
                    ? 'inventory_transfer.reconciled'
                    : 'inventory_transfer.reconciled_step',
                subject: $operation->transfer,
                targetLabel: $operation->transfer->transfer_code,
                previousState: ['status' => InventoryTransferStatus::PartiallyReceived->value],
                newState: ['status' => $resultingStatus, 'operation_id' => $operation->id],
                reason: $cleanNotes,
            );
        }

        return $operation;
    }

    /**
     * @throws ValidationException
     */
    private function assertSourceAvailableStock(InventoryTransfer $transfer): void
    {
        $items = $transfer->items->sortBy('product_id');

        foreach ($items as $item) {
            $inventory = StoreInventory::query()
                ->where('local_store_id', $transfer->from_store_id)
                ->where('product_id', $item->product_id)
                ->lockForUpdate()
                ->first();

            $requestedMilli = QuantityScale::fromDb($item->requested_quantity);
            $availableMilli = $inventory ? $inventory->availableMilli() : 0;

            if ($inventory === null || $availableMilli < $requestedMilli) {
                throw ValidationException::withMessages([
                    'stock' => "Insufficient available stock at {$transfer->fromStore->name} for {$item->product->name}.",
                ]);
            }
        }
    }

    /**
     * @param  list<array{inventory_transfer_item_id: int|string, quantity: string|int|float, discrepancy_reason?: ?string}>  $itemReceipts
     * @return list<array{item_id: int, qty_milli: int, discrepancy_reason: ?string}>
     *
     * @throws ValidationException
     */
    private function normalizeReceiptEntries(InventoryTransfer $transfer, array $itemReceipts): array
    {
        $transfer->loadMissing('items.product');
        $itemsById = $transfer->items->keyBy('id');
        $entries = [];
        $seenItems = [];

        foreach ($itemReceipts as $idx => $row) {
            $itemId = (int) ($row['inventory_transfer_item_id'] ?? 0);
            $item = $itemsById->get($itemId);
            if ($item === null || isset($seenItems[$itemId])) {
                throw ValidationException::withMessages([
                    "items.{$idx}.inventory_transfer_item_id" => 'Each receipt line must reference a unique item in this transfer.',
                ]);
            }
            $seenItems[$itemId] = true;

            $qtyMilli = QuantityScale::parseToMilli(
                $row['quantity'] ?? '0',
                $item->product->unit_of_measure,
                "items.{$idx}.quantity",
                allowZero: true,
            );

            $entries[] = [
                'item_id' => $itemId,
                'qty_milli' => $qtyMilli,
                'discrepancy_reason' => trim((string) ($row['discrepancy_reason'] ?? '')) ?: null,
            ];
        }

        usort($entries, static fn (array $a, array $b): int => $a['item_id'] <=> $b['item_id']);

        return $entries;
    }

    /**
     * @param  list<array{inventory_transfer_item_id: int|string, disposition_type: string, quantity: string|int|float, reason: string, notes?: ?string, confirm_physical_return?: bool}>  $dispositions
     * @return list<array{item_id: int, disposition: InventoryDispositionType, qty_milli: int, reason: string, notes: ?string, confirm_physical_return: bool}>
     *
     * @throws ValidationException
     */
    private function normalizeReconciliationEntries(InventoryTransfer $transfer, array $dispositions): array
    {
        $transfer->loadMissing('items.product');
        $itemsById = $transfer->items->keyBy('id');
        $entries = [];
        $seenKeys = [];

        foreach ($dispositions as $idx => $row) {
            $itemId = (int) ($row['inventory_transfer_item_id'] ?? 0);
            $item = $itemsById->get($itemId);
            if ($item === null) {
                throw ValidationException::withMessages([
                    "dispositions.{$idx}.inventory_transfer_item_id" => 'Disposition item does not belong to this transfer.',
                ]);
            }

            $disposition = InventoryDispositionType::tryFrom((string) ($row['disposition_type'] ?? ''));
            if ($disposition === null) {
                throw ValidationException::withMessages([
                    "dispositions.{$idx}.disposition_type" => 'Invalid disposition type.',
                ]);
            }

            $comboKey = "{$itemId}:{$disposition->value}";
            if (isset($seenKeys[$comboKey])) {
                throw ValidationException::withMessages([
                    "dispositions.{$idx}.disposition_type" => 'Duplicate disposition type for the same item in one operation.',
                ]);
            }
            $seenKeys[$comboKey] = true;

            $reason = trim((string) ($row['reason'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    "dispositions.{$idx}.reason" => 'A reason is required for every reconciliation disposition.',
                ]);
            }

            $qtyMilli = QuantityScale::parseToMilli(
                $row['quantity'] ?? '',
                $item->product->unit_of_measure,
                "dispositions.{$idx}.quantity",
            );

            $entries[] = [
                'item_id' => $itemId,
                'disposition' => $disposition,
                'qty_milli' => $qtyMilli,
                'reason' => $reason,
                'notes' => trim((string) ($row['notes'] ?? '')) ?: null,
                'confirm_physical_return' => (bool) ($row['confirm_physical_return'] ?? false),
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            $cmp = $a['item_id'] <=> $b['item_id'];

            return $cmp !== 0 ? $cmp : ($a['disposition']->value <=> $b['disposition']->value);
        });

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hashPayload(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
