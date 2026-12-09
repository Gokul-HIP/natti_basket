<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryReservationStatus;
use App\Models\InventoryMovement;
use App\Models\InventoryReservation;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Models\User;
use App\Support\QuantityScale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Adjust stock on a store inventory record using exact milli-unit arithmetic.
     *
     * @throws ValidationException
     */
    public function adjustStock(
        User $actor,
        LocalStore $store,
        Product $product,
        string $movementTypeValue,
        string|int|float $quantityInput,
        string $reason,
        ?string $thresholdInput = null,
        ?bool $isActive = null,
    ): StoreInventory {
        Gate::forUser($actor)->authorize('adjustStore', [StoreInventory::class, $store]);

        $movementType = InventoryMovementType::tryFrom($movementTypeValue);
        $allowedTypes = [
            InventoryMovementType::OpeningStock,
            InventoryMovementType::StockIn,
            InventoryMovementType::ManualDeduction,
            InventoryMovementType::AdjustmentIncrease,
            InventoryMovementType::AdjustmentDecrease,
            InventoryMovementType::Wastage,
            InventoryMovementType::Damage,
        ];

        if ($movementType === null || ! in_array($movementType, $allowedTypes, true)) {
            throw ValidationException::withMessages([
                'movement_type' => 'Select a valid manual inventory movement type.',
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required for all stock movements.',
            ]);
        }

        $qtyMilli = QuantityScale::parseToMilli($quantityInput, $product->unit_of_measure, 'quantity');

        $thresholdMilli = null;
        if ($thresholdInput !== null && trim($thresholdInput) !== '') {
            $thresholdMilli = QuantityScale::parseToMilli($thresholdInput, $product->unit_of_measure, 'low_stock_threshold', allowZero: true);
        }

        [$updated, $previousOnHand, $newOnHand] = DB::transaction(function () use (
            $actor,
            $store,
            $product,
            $movementType,
            $qtyMilli,
            $cleanReason,
            $thresholdMilli,
            $isActive,
        ): array {
            $inventory = $this->lockOrCreateInventory($actor, $store, $product);

            $onHandMilli = $inventory->onHandMilli();
            $reservedMilli = $inventory->reservedMilli();
            $availableMilli = $onHandMilli - $reservedMilli;

            if ($movementType->isAddition()) {
                $newOnHandMilli = $onHandMilli + $qtyMilli;
                $deltaMilli = $qtyMilli;
            } else {
                if ($availableMilli < $qtyMilli) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Insufficient available stock. Available: '.QuantityScale::formatDisplay($availableMilli, $product->unit_of_measure).' '.$product->unit_of_measure->shortLabel().'.',
                    ]);
                }
                $newOnHandMilli = $onHandMilli - $qtyMilli;
                $deltaMilli = -$qtyMilli;
            }

            $beforeStr = QuantityScale::toDbString($onHandMilli);
            $afterStr = QuantityScale::toDbString($newOnHandMilli);

            $updatePayload = [
                'quantity_on_hand' => $afterStr,
                'last_movement_at' => now(),
                'updated_by' => $actor->id,
            ];

            if ($thresholdMilli !== null) {
                $updatePayload['low_stock_threshold'] = QuantityScale::toDbString($thresholdMilli);
            }

            if ($isActive !== null) {
                $updatePayload['is_active'] = $isActive;
            }

            $inventory->update($updatePayload);

            InventoryMovement::create([
                'store_inventory_id' => $inventory->id,
                'local_store_id' => $store->id,
                'product_id' => $product->id,
                'movement_type' => $movementType->value,
                'quantity_delta' => QuantityScale::toDbString($deltaMilli),
                'balance_before' => $beforeStr,
                'balance_after' => $afterStr,
                'reason' => $cleanReason,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            return [$inventory->fresh(['localStore', 'product']), $beforeStr, $afterStr];
        }, 5);

        $this->auditLogger->log(
            action: 'inventory.stock_adjusted',
            subject: $updated,
            targetLabel: "{$store->store_code} / {$product->sku}",
            previousState: ['quantity_on_hand' => $previousOnHand],
            newState: ['quantity_on_hand' => $newOnHand, 'movement_type' => $movementType->value],
            reason: $cleanReason,
        );

        return $updated;
    }

    /**
     * Reconcile physical count against system on-hand quantity.
     *
     * @throws ValidationException
     */
    public function reconcilePhysicalCount(
        User $actor,
        LocalStore $store,
        Product $product,
        string|int|float $countedInput,
        string $reason,
    ): StoreInventory {
        Gate::forUser($actor)->authorize('adjustStore', [StoreInventory::class, $store]);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required for physical stock reconciliation.',
            ]);
        }

        $countedMilli = QuantityScale::parseToMilli($countedInput, $product->unit_of_measure, 'counted_quantity', allowZero: true);

        [$updated, $previousOnHand, $newOnHand, $changed] = DB::transaction(function () use ($actor, $store, $product, $countedMilli, $cleanReason): array {
            $inventory = $this->lockOrCreateInventory($actor, $store, $product);

            $onHandMilli = $inventory->onHandMilli();
            $reservedMilli = $inventory->reservedMilli();

            if ($countedMilli < $reservedMilli) {
                throw ValidationException::withMessages([
                    'counted_quantity' => 'Physical count cannot be less than currently reserved quantity ('.QuantityScale::formatDisplay($reservedMilli, $product->unit_of_measure).').',
                ]);
            }

            if ($countedMilli === $onHandMilli) {
                $str = QuantityScale::toDbString($onHandMilli);

                return [$inventory->fresh(['localStore', 'product']), $str, $str, false];
            }

            $deltaMilli = $countedMilli - $onHandMilli;
            $type = $deltaMilli > 0 ? InventoryMovementType::AdjustmentIncrease : InventoryMovementType::AdjustmentDecrease;
            $beforeStr = QuantityScale::toDbString($onHandMilli);
            $afterStr = QuantityScale::toDbString($countedMilli);

            $inventory->update([
                'quantity_on_hand' => $afterStr,
                'last_movement_at' => now(),
                'updated_by' => $actor->id,
            ]);

            InventoryMovement::create([
                'store_inventory_id' => $inventory->id,
                'local_store_id' => $store->id,
                'product_id' => $product->id,
                'movement_type' => $type->value,
                'quantity_delta' => QuantityScale::toDbString($deltaMilli),
                'balance_before' => $beforeStr,
                'balance_after' => $afterStr,
                'reason' => $cleanReason,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            return [$inventory->fresh(['localStore', 'product']), $beforeStr, $afterStr, true];
        }, 5);

        if ($changed) {
            $this->auditLogger->log(
                action: 'inventory.physical_reconciled',
                subject: $updated,
                targetLabel: "{$store->store_code} / {$product->sku}",
                previousState: ['quantity_on_hand' => $previousOnHand],
                newState: ['quantity_on_hand' => $newOnHand],
                reason: $cleanReason,
            );
        }

        return $updated;
    }

    /**
     * Update low-stock threshold and active status for a store SKU.
     *
     * @throws ValidationException
     */
    public function updateSettings(
        User $actor,
        StoreInventory $inventory,
        ?string $thresholdInput,
        bool $isActive,
    ): StoreInventory {
        $inventory->loadMissing(['localStore', 'product']);
        Gate::forUser($actor)->authorize('adjustStore', [StoreInventory::class, $inventory->localStore]);

        $thresholdValue = null;
        if ($thresholdInput !== null && trim($thresholdInput) !== '') {
            $milli = QuantityScale::parseToMilli($thresholdInput, $inventory->product->unit_of_measure, 'low_stock_threshold', allowZero: true);
            $thresholdValue = QuantityScale::toDbString($milli);
        }

        $previous = [
            'low_stock_threshold' => $inventory->low_stock_threshold,
            'is_active' => $inventory->is_active,
        ];

        $updated = DB::transaction(function () use ($actor, $inventory, $thresholdValue, $isActive): StoreInventory {
            $locked = StoreInventory::query()->lockForUpdate()->findOrFail($inventory->id);
            $locked->update([
                'low_stock_threshold' => $thresholdValue,
                'is_active' => $isActive,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh(['localStore', 'product']);
        }, 5);

        $this->auditLogger->log(
            action: 'inventory.settings_updated',
            subject: $updated,
            targetLabel: "{$updated->localStore->store_code} / {$updated->product->sku}",
            previousState: $previous,
            newState: [
                'low_stock_threshold' => $updated->low_stock_threshold,
                'is_active' => $updated->is_active,
            ],
        );

        return $updated;
    }

    /**
     * Update low-stock threshold for a store-product pair independently of any stock movement.
     *
     * @throws ValidationException
     */
    public function updateThresholdForStoreProduct(
        User $actor,
        LocalStore $store,
        Product $product,
        ?string $thresholdInput,
    ): StoreInventory {
        Gate::forUser($actor)->authorize('adjustStore', [StoreInventory::class, $store]);

        $thresholdValue = null;
        if ($thresholdInput !== null && trim($thresholdInput) !== '') {
            $milli = QuantityScale::parseToMilli($thresholdInput, $product->unit_of_measure, 'low_stock_threshold', allowZero: true);
            $thresholdValue = QuantityScale::toDbString($milli);
        }

        [$updated, $previousThreshold] = DB::transaction(function () use ($actor, $store, $product, $thresholdValue): array {
            $locked = $this->lockOrCreateInventory($actor, $store, $product);
            $prev = $locked->low_stock_threshold;

            $locked->update([
                'low_stock_threshold' => $thresholdValue,
                'updated_by' => $actor->id,
            ]);

            return [$locked->fresh(['localStore', 'product']), $prev];
        }, 5);

        $this->auditLogger->log(
            action: 'inventory.settings_updated',
            subject: $updated,
            targetLabel: "{$store->store_code} / {$product->sku}",
            previousState: ['low_stock_threshold' => $previousThreshold],
            newState: ['low_stock_threshold' => $updated->low_stock_threshold],
        );

        return $updated;
    }

    /**
     * Reserve available stock (Phase 8 order readiness & manual holds) with audit record.
     *
     * @throws ValidationException
     */
    public function reserve(
        User $actor,
        LocalStore $store,
        Product $product,
        string|int|float $quantityInput,
        string $reason,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): InventoryReservation {
        Gate::forUser($actor)->authorize('adjustStore', [StoreInventory::class, $store]);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required when reserving stock.']);
        }

        $qtyMilli = QuantityScale::parseToMilli($quantityInput, $product->unit_of_measure, 'quantity');

        [$reservation, $beforeReserved, $afterReserved] = DB::transaction(function () use (
            $actor,
            $store,
            $product,
            $qtyMilli,
            $cleanReason,
            $referenceType,
            $referenceId,
        ): array {
            $inventory = $this->lockOrCreateInventory($actor, $store, $product);

            $onHandMilli = $inventory->onHandMilli();
            $reservedMilli = $inventory->reservedMilli();
            $availableMilli = $onHandMilli - $reservedMilli;

            if ($availableMilli < $qtyMilli) {
                throw ValidationException::withMessages([
                    'quantity' => 'Insufficient unreserved stock to reserve.',
                ]);
            }

            $newReservedMilli = $reservedMilli + $qtyMilli;
            $beforeStr = QuantityScale::toDbString($reservedMilli);
            $afterStr = QuantityScale::toDbString($newReservedMilli);

            $inventory->update([
                'reserved_quantity' => $afterStr,
                'updated_by' => $actor->id,
            ]);

            $reservation = InventoryReservation::create([
                'store_inventory_id' => $inventory->id,
                'local_store_id' => $store->id,
                'product_id' => $product->id,
                'quantity' => QuantityScale::toDbString($qtyMilli),
                'status' => InventoryReservationStatus::Active->value,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => $cleanReason,
                'reserved_by' => $actor->id,
            ]);

            return [$reservation->fresh(['storeInventory', 'localStore', 'product']), $beforeStr, $afterStr];
        }, 5);

        $this->auditLogger->log(
            action: 'inventory.stock_reserved',
            subject: $reservation,
            targetLabel: "{$store->store_code} / {$product->sku}",
            previousState: ['reserved_quantity' => $beforeReserved],
            newState: ['reserved_quantity' => $afterReserved, 'reservation_id' => $reservation->id],
            reason: $cleanReason,
        );

        return $reservation;
    }

    /**
     * Release an active stock reservation and audit the release.
     *
     * @throws ValidationException
     */
    public function releaseReservation(User $actor, InventoryReservation $reservation, string $reason): InventoryReservation
    {
        $reservation->loadMissing(['localStore', 'product']);
        Gate::forUser($actor)->authorize('adjustStore', [StoreInventory::class, $reservation->localStore]);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required to release a reservation.']);
        }

        [$updated, $beforeReserved, $afterReserved] = DB::transaction(function () use ($actor, $reservation, $cleanReason): array {
            $lockedReservation = InventoryReservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($lockedReservation->status !== InventoryReservationStatus::Active) {
                throw ValidationException::withMessages([
                    'reservation' => 'Only active reservations can be released.',
                ]);
            }

            $inventory = StoreInventory::query()->lockForUpdate()->findOrFail($lockedReservation->store_inventory_id);

            $reservedMilli = $inventory->reservedMilli();
            $releaseMilli = QuantityScale::fromDb($lockedReservation->quantity);
            $newReservedMilli = max(0, $reservedMilli - $releaseMilli);

            $beforeStr = QuantityScale::toDbString($reservedMilli);
            $afterStr = QuantityScale::toDbString($newReservedMilli);

            $inventory->update([
                'reserved_quantity' => $afterStr,
                'updated_by' => $actor->id,
            ]);

            $lockedReservation->update([
                'status' => InventoryReservationStatus::Released->value,
                'released_by' => $actor->id,
                'released_at' => now(),
                'release_reason' => $cleanReason,
            ]);

            return [$lockedReservation->fresh(['storeInventory', 'localStore', 'product']), $beforeStr, $afterStr];
        }, 5);

        $this->auditLogger->log(
            action: 'inventory.reservation_released',
            subject: $updated,
            targetLabel: "{$updated->localStore->store_code} / {$updated->product->sku}",
            previousState: ['reserved_quantity' => $beforeReserved],
            newState: ['reserved_quantity' => $afterReserved, 'reservation_id' => $updated->id],
            reason: $cleanReason,
        );

        return $updated;
    }

    public function lockOrCreateInventory(User $actor, LocalStore $store, Product $product): StoreInventory
    {
        $locked = StoreInventory::query()
            ->where('local_store_id', $store->id)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->first();

        if ($locked !== null) {
            return $locked;
        }

        DB::table('store_inventories')->insertOrIgnore([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => '0.000',
            'reserved_quantity' => '0.000',
            'is_active' => true,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return StoreInventory::query()
            ->where('local_store_id', $store->id)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
