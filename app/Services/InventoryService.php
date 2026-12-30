<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryReservationStatus;
use App\Enums\OrderItemLineType;
use App\Models\InventoryMovement;
use App\Models\InventoryReservation;
use App\Models\InventoryReservationEvent;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\ProductPackage;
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

        if ((float) $newOnHand > (float) $previousOnHand) {
            \App\Events\ProductStockIncreased::dispatch((int) $product->id, (int) $store->id);
        }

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

    /**
     * Route reservation to storefront milli-demand or legacy product-UOM based on order source and line types.
     *
     * @return array{success: bool, shortages: array<int, array<string, mixed>>}
     */
    public function reserveOrderInventory(User $actor, Order $order, LocalStore $store, string $reason = 'Order confirmed'): array
    {
        if ($this->orderRequiresStorefrontReservation($order)) {
            return $this->reserveStorefrontOrder($actor, $order, $store, $reason);
        }

        return $this->reserveForOrder($actor, $order, $store, $reason);
    }

    public function orderRequiresStorefrontReservation(Order $order): bool
    {
        $order->loadMissing('items');

        if ($order->source_channel === 'storefront') {
            return true;
        }

        return $order->items->contains(
            static fn (OrderItem $item): bool => $item->line_type?->isStorefront() === true
        );
    }

    /**
     * Atomically reserve all order items at the assigned store.
     * On shortage, rolls back all reservations and logs reservation_failed events.
     *
     * @return array{success: bool, shortages: array<int, array<string, mixed>>}
     */
    public function reserveForOrder(User $actor, Order $order, LocalStore $store, string $reason = 'Order confirmed'): array
    {
        $items = $order->items()->with('product')->orderBy('product_id')->get();
        $shortages = [];

        $succeeded = DB::transaction(function () use ($actor, $order, $store, $items, $reason, &$shortages): bool {
            $existingActive = InventoryReservation::query()
                ->where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('status', InventoryReservationStatus::Active)
                ->lockForUpdate()
                ->count();

            if ($existingActive > 0) {
                return true;
            }

            $lockedInventories = [];
            $itemMilliMap = [];

            foreach ($items as $item) {
                $product = $item->product;
                $inv = $this->lockOrCreateInventory($actor, $store, $product);
                $needMilli = QuantityScale::parseToMilli((string) $item->quantity, $product->unit_of_measure, 'quantity');
                $onHandMilli = QuantityScale::fromDb($inv->quantity_on_hand);
                $reservedMilli = QuantityScale::fromDb($inv->reserved_quantity);
                $availableMilli = $onHandMilli - $reservedMilli;

                $lockedInventories[$product->id] = $inv;
                $itemMilliMap[$product->id] = $needMilli;

                if (! $inv->is_active || $availableMilli < $needMilli) {
                    $shortages[] = [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'requested_milli' => $needMilli,
                        'available_milli' => max(0, $availableMilli),
                    ];
                }
            }

            if ($shortages !== []) {
                return false;
            }

            foreach ($items as $item) {
                $product = $item->product;
                $inv = $lockedInventories[$product->id];
                $needMilli = $itemMilliMap[$product->id];
                $newReservedMilli = QuantityScale::fromDb($inv->reserved_quantity) + $needMilli;
                $qtyStr = QuantityScale::toDbString($needMilli);

                $inv->update([
                    'reserved_quantity' => QuantityScale::toDbString($newReservedMilli),
                    'updated_by' => $actor->id,
                ]);

                $reservation = InventoryReservation::query()->create([
                    'store_inventory_id' => $inv->id,
                    'local_store_id' => $store->id,
                    'product_id' => $product->id,
                    'quantity' => $qtyStr,
                    'status' => InventoryReservationStatus::Active,
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'reason' => $reason,
                    'reserved_by' => $actor->id,
                ]);

                InventoryReservationEvent::query()->create([
                    'order_id' => $order->id,
                    'inventory_reservation_id' => $reservation->id,
                    'local_store_id' => $store->id,
                    'product_id' => $product->id,
                    'event_type' => 'reserved',
                    'quantity' => $qtyStr,
                    'reason' => $reason,
                    'actor_user_id' => $actor->id,
                ]);
            }

            return true;
        }, 5);

        if (! $succeeded) {
            foreach ($shortages as $shortage) {
                InventoryReservationEvent::query()->create([
                    'order_id' => $order->id,
                    'inventory_reservation_id' => null,
                    'local_store_id' => $store->id,
                    'product_id' => $shortage['product_id'],
                    'event_type' => 'reservation_failed',
                    'quantity' => QuantityScale::toDbString($shortage['requested_milli']),
                    'reason' => 'Insufficient available stock (available: '.QuantityScale::toDbString($shortage['available_milli']).').',
                    'actor_user_id' => $actor->id,
                ]);
            }
        }

        return [
            'success' => $succeeded,
            'shortages' => $shortages,
        ];
    }

    /**
     * Reserve merged milli-unit demand for storefront package, basket, and gift lines.
     * Does not interpret order item quantity as product UOM. Legacy admin orders stay on reserveForOrder.
     *
     * @return array{success: bool, shortages: array<int, array<string, mixed>>}
     */
    public function reserveStorefrontOrder(User $actor, Order $order, LocalStore $store, string $reason = 'Order confirmed'): array
    {
        $items = $order->items()->orderBy('id')->get();
        $shortages = [];

        $succeeded = DB::transaction(function () use ($actor, $order, $store, $items, $reason, &$shortages): bool {
            $existingActive = InventoryReservation::query()
                ->where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('status', InventoryReservationStatus::Active)
                ->lockForUpdate()
                ->count();

            if ($existingActive > 0) {
                return true;
            }

            $demand = $this->storefrontDemandMilliByProduct($items);
            if ($demand === []) {
                return true;
            }

            ksort($demand);

            $lockedInventories = [];

            foreach ($demand as $productId => $needMilli) {
                $product = Product::query()->whereKey($productId)->first();
                if ($product === null) {
                    $shortages[] = [
                        'product_id' => $productId,
                        'product_name' => 'Product '.$productId,
                        'requested_milli' => $needMilli,
                        'available_milli' => 0,
                    ];

                    continue;
                }

                $inv = $this->lockOrCreateInventory($actor, $store, $product);
                $onHandMilli = QuantityScale::fromDb($inv->quantity_on_hand);
                $reservedMilli = QuantityScale::fromDb($inv->reserved_quantity);
                $availableMilli = $onHandMilli - $reservedMilli;
                $lockedInventories[$productId] = [$inv, $product, $needMilli];

                if (! $inv->is_active || $availableMilli < $needMilli) {
                    $shortages[] = [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'requested_milli' => $needMilli,
                        'available_milli' => max(0, $availableMilli),
                    ];
                }
            }

            if ($shortages !== []) {
                return false;
            }

            foreach ($lockedInventories as $productId => [$inv, $product, $needMilli]) {
                $newReservedMilli = QuantityScale::fromDb($inv->reserved_quantity) + $needMilli;
                $qtyStr = QuantityScale::toDbString($needMilli);

                $inv->update([
                    'reserved_quantity' => QuantityScale::toDbString($newReservedMilli),
                    'updated_by' => $actor->id,
                ]);

                $reservation = InventoryReservation::query()->create([
                    'store_inventory_id' => $inv->id,
                    'local_store_id' => $store->id,
                    'product_id' => $productId,
                    'quantity' => $qtyStr,
                    'status' => InventoryReservationStatus::Active,
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'reason' => $reason,
                    'reserved_by' => $actor->id,
                ]);

                InventoryReservationEvent::query()->create([
                    'order_id' => $order->id,
                    'inventory_reservation_id' => $reservation->id,
                    'local_store_id' => $store->id,
                    'product_id' => $productId,
                    'event_type' => 'reserved',
                    'quantity' => $qtyStr,
                    'reason' => $reason,
                    'actor_user_id' => $actor->id,
                ]);
            }

            return true;
        }, 5);

        if (! $succeeded) {
            foreach ($shortages as $shortage) {
                InventoryReservationEvent::query()->create([
                    'order_id' => $order->id,
                    'inventory_reservation_id' => null,
                    'local_store_id' => $store->id,
                    'product_id' => $shortage['product_id'],
                    'event_type' => 'reservation_failed',
                    'quantity' => QuantityScale::toDbString($shortage['requested_milli']),
                    'reason' => 'Insufficient available stock (available: '.QuantityScale::toDbString($shortage['available_milli']).').',
                    'actor_user_id' => $actor->id,
                ]);
            }
        }

        return [
            'success' => $succeeded,
            'shortages' => $shortages,
        ];
    }

    /**
     * @param  iterable<int, OrderItem>  $items
     * @return array<int, int>
     */
    private function storefrontDemandMilliByProduct(iterable $items): array
    {
        $demand = [];

        foreach ($items as $item) {
            $lineType = $item->line_type;

            if ($lineType === OrderItemLineType::WeeklyBasket) {
                $baskets = $this->commercialCount($item->quantity);
                $components = is_array($item->components_snapshot) ? $item->components_snapshot : [];

                foreach ($components as $component) {
                    if (! is_array($component)) {
                        continue;
                    }

                    $productId = (int) ($component['product_id'] ?? 0);
                    $packageMilli = (int) ($component['package_quantity_milli'] ?? 0);
                    if ($packageMilli < 1 && ! empty($component['product_package_id'])) {
                        $package = ProductPackage::query()->find((int) $component['product_package_id']);
                        $packageMilli = $package !== null ? QuantityScale::fromDb($package->quantity) : 0;
                    }

                    $packs = (int) ($component['quantity'] ?? 0);
                    $this->addStorefrontDemand($demand, $productId, $packageMilli * $packs * $baskets);
                }

                continue;
            }

            if ($lineType !== OrderItemLineType::ProductPackage && $lineType !== OrderItemLineType::FreeGift) {
                continue;
            }

            $productId = (int) ($item->product_id ?? 0);
            $packageMilli = (int) ($item->package_quantity_milli_snapshot ?? 0);
            if ($packageMilli < 1 && $item->product_package_id !== null) {
                $package = $item->relationLoaded('package') ? $item->package : ProductPackage::query()->find($item->product_package_id);
                $packageMilli = $package !== null ? QuantityScale::fromDb($package->quantity) : 0;
            }

            $this->addStorefrontDemand($demand, $productId, $packageMilli * $this->commercialCount($item->quantity));
        }

        return $demand;
    }

    /**
     * Storefront order item quantity is a whole commercial count stored at scale 1000.
     */
    private function commercialCount(mixed $quantity): int
    {
        if ($quantity === null) {
            return 0;
        }

        $milli = QuantityScale::fromDb((string) $quantity);
        if ($milli <= 0) {
            return 0;
        }

        return intdiv($milli, QuantityScale::SCALE);
    }

    /**
     * @param  array<int, int>  $demand
     */
    private function addStorefrontDemand(array &$demand, int $productId, int $milli): void
    {
        if ($productId < 1 || $milli <= 0) {
            return;
        }

        $demand[$productId] = ($demand[$productId] ?? 0) + $milli;
    }

    public function releaseOrderReservations(User $actor, Order $order, string $reason): int
    {
        return DB::transaction(function () use ($actor, $order, $reason): int {
            $reservations = InventoryReservation::query()
                ->where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('status', InventoryReservationStatus::Active)
                ->orderBy('local_store_id')
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                return 0;
            }

            $releasedCount = 0;

            foreach ($reservations as $reservation) {
                $inv = StoreInventory::query()
                    ->whereKey($reservation->store_inventory_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $qtyMilli = QuantityScale::fromDb($reservation->quantity);
                $reservedMilli = QuantityScale::fromDb($inv->reserved_quantity);
                $afterReservedMilli = max(0, $reservedMilli - $qtyMilli);

                $inv->update([
                    'reserved_quantity' => QuantityScale::toDbString($afterReservedMilli),
                    'updated_by' => $actor->id,
                ]);

                $reservation->update([
                    'status' => InventoryReservationStatus::Released,
                    'released_by' => $actor->id,
                    'released_at' => now(),
                    'release_reason' => $reason,
                ]);

                InventoryReservationEvent::query()->create([
                    'order_id' => $order->id,
                    'inventory_reservation_id' => $reservation->id,
                    'local_store_id' => $reservation->local_store_id,
                    'product_id' => $reservation->product_id,
                    'event_type' => 'released',
                    'quantity' => $reservation->quantity,
                    'reason' => $reason,
                    'actor_user_id' => $actor->id,
                ]);

                $releasedCount++;
            }

            return $releasedCount;
        }, 5);
    }

    public function consumeAndDeductForOrder(User $actor, Order $order): void
    {
        DB::transaction(function () use ($actor, $order): void {
            $reservations = InventoryReservation::query()
                ->where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('status', InventoryReservationStatus::Active)
                ->orderBy('local_store_id')
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'Cannot dispatch order without active inventory reservations.',
                ]);
            }

            foreach ($reservations as $reservation) {
                $inv = StoreInventory::query()
                    ->whereKey($reservation->store_inventory_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $qtyMilli = QuantityScale::fromDb($reservation->quantity);
                $beforeOnHandMilli = QuantityScale::fromDb($inv->quantity_on_hand);
                $beforeReservedMilli = QuantityScale::fromDb($inv->reserved_quantity);

                if ($beforeOnHandMilli < $qtyMilli || $beforeReservedMilli < $qtyMilli) {
                    throw ValidationException::withMessages([
                        'order' => 'Store inventory or reservation balance is insufficient to dispatch.',
                    ]);
                }

                $afterOnHandStr = QuantityScale::toDbString($beforeOnHandMilli - $qtyMilli);
                $afterReservedStr = QuantityScale::toDbString($beforeReservedMilli - $qtyMilli);

                $inv->update([
                    'quantity_on_hand' => $afterOnHandStr,
                    'reserved_quantity' => $afterReservedStr,
                    'updated_by' => $actor->id,
                ]);

                $reservation->update([
                    'status' => InventoryReservationStatus::Consumed,
                    'consumed_at' => now(),
                ]);

                InventoryMovement::query()->create([
                    'store_inventory_id' => $inv->id,
                    'local_store_id' => $inv->local_store_id,
                    'product_id' => $inv->product_id,
                    'movement_type' => InventoryMovementType::OrderDeduction->value,
                    'quantity_delta' => QuantityScale::toDbString(-$qtyMilli),
                    'balance_before' => QuantityScale::toDbString($beforeOnHandMilli),
                    'balance_after' => $afterOnHandStr,
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'reason' => "Dispatched order {$order->order_code}",
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);

                InventoryReservationEvent::query()->create([
                    'order_id' => $order->id,
                    'inventory_reservation_id' => $reservation->id,
                    'local_store_id' => $reservation->local_store_id,
                    'product_id' => $reservation->product_id,
                    'event_type' => 'consumed',
                    'quantity' => $reservation->quantity,
                    'reason' => "Dispatched order {$order->order_code}",
                    'actor_user_id' => $actor->id,
                ]);
            }
        }, 5);
    }

    public function restockReturnedOrderItem(
        User $actor,
        LocalStore $store,
        Product $product,
        OrderReturn $orderReturn,
        int $sellableMilli,
        ?string $notes = null,
    ): InventoryMovement {
        if ($sellableMilli <= 0) {
            throw ValidationException::withMessages([
                'sellable_quantity' => 'Sellable restock quantity must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($actor, $store, $product, $orderReturn, $sellableMilli, $notes): InventoryMovement {
            $inv = $this->lockOrCreateInventory($actor, $store, $product);
            $beforeMilli = QuantityScale::fromDb($inv->quantity_on_hand);
            $afterMilli = $beforeMilli + $sellableMilli;
            $afterStr = QuantityScale::toDbString($afterMilli);

            $inv->update([
                'quantity_on_hand' => $afterStr,
                'last_movement_at' => now(),
                'updated_by' => $actor->id,
            ]);

            return InventoryMovement::query()->create([
                'store_inventory_id' => $inv->id,
                'local_store_id' => $store->id,
                'product_id' => $product->id,
                'movement_type' => InventoryMovementType::OrderRestock->value,
                'quantity_delta' => QuantityScale::toDbString($sellableMilli),
                'balance_before' => QuantityScale::toDbString($beforeMilli),
                'balance_after' => $afterStr,
                'reference_type' => OrderReturn::class,
                'reference_id' => $orderReturn->id,
                'reason' => $notes !== null && trim($notes) !== '' ? trim($notes) : "Sellable return restock ({$orderReturn->return_code})",
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
        }, 5);
    }
}
