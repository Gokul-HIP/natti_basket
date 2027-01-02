<?php

namespace App\Services;

use App\Enums\OrderItemLineType;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Manages adding, updating quantity, and removing items on pre-dispatch subscription orders.
 * Reuses InventoryService atomically; keeps payable_amount_paise = 0 (covered by subscription).
 */
class SubscriptionOrderItemService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly OrderLifecycleService $lifecycle,
        private readonly AuditLogger $auditLogger,
    ) {}

    public static function isEditable(Order $order): bool
    {
        return (bool) $order->is_subscription
            && in_array($order->order_status, [
                OrderStatus::Confirmed,
                OrderStatus::Packing,
                OrderStatus::ReadyForDispatch,
            ], true)
            && ! in_array($order->delivery_status, [
                \App\Enums\OrderDeliveryStatus::OutForDelivery,
                \App\Enums\OrderDeliveryStatus::Delivered,
                \App\Enums\OrderDeliveryStatus::DeliveryFailed,
                \App\Enums\OrderDeliveryStatus::ReturnToStore,
                \App\Enums\OrderDeliveryStatus::ReturnedToStore,
                \App\Enums\OrderDeliveryStatus::Cancelled,
            ], true);
    }

    public function addItem(
        User $actor,
        Order $order,
        int $productId,
        ?int $packageId,
        float $quantity,
    ): Order {
        Gate::forUser($actor)->authorize('update', $order);

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }

        $updated = DB::transaction(function () use ($actor, $order, $productId, $packageId, $quantity): Order {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEditableSubscriptionOrder($locked);

            $store = $this->resolveStore($locked);
            $product = Product::query()->where('is_active', true)->findOrFail($productId);

            $package = null;
            if ($packageId !== null && $packageId > 0) {
                $package = ProductPackage::query()
                    ->where('product_id', $product->id)
                    ->findOrFail($packageId);
            }

            $unitPricePaise = $package !== null
                ? (int) ($package->selling_price_paise ?? $product->selling_price_paise ?? 0)
                : (int) ($product->selling_price_paise ?? 0);
            $mrpPaise = $package !== null
                ? (int) ($package->actual_price_paise ?? $unitPricePaise)
                : (int) ($product->actual_price_paise ?? $unitPricePaise);
            $lineSubtotalPaise = (int) round($unitPricePaise * $quantity);

            $unitQty = $package !== null ? (float) ($package->quantity ?? 1) : 1.0;
            $unitMeasure = (string) ($product->unit_of_measure instanceof \BackedEnum ? $product->unit_of_measure->value : ($product->unit_of_measure ?? 'unit'));
            $pkgLabel = $package !== null ? $package->label() : ($unitQty.' '.$unitMeasure);

            $existingItem = OrderItem::query()
                ->where('order_id', $locked->id)
                ->where('product_id', $product->id)
                ->when(
                    $package !== null,
                    fn ($q) => $q->where('product_package_id', $package->id),
                    fn ($q) => $q->whereNull('product_package_id'),
                )
                ->lockForUpdate()
                ->first();

            if ($existingItem !== null) {
                $newQty = round(((float) $existingItem->quantity) + $quantity, 3);
                $newSubtotalPaise = (int) round(((int) $existingItem->unit_price_paise) * $newQty);
                $existingItem->update([
                    'quantity' => $newQty,
                    'net_line_paise' => $newSubtotalPaise,
                    'line_subtotal_paise' => $newSubtotalPaise,
                ]);
                $auditAction = 'orders.subscription_item_updated';
                $auditQty = $newQty;
            } else {
                OrderItem::query()->create([
                    'order_id' => $locked->id,
                    'line_type' => OrderItemLineType::LegacyProduct->value,
                    'product_id' => $product->id,
                    'product_package_id' => $package?->id,
                    'product_name_snapshot' => $product->name,
                    'package_label_snapshot' => $pkgLabel,
                    'unit_quantity_snapshot' => $unitQty,
                    'unit_of_measure_snapshot' => $unitMeasure,
                    'unit_price_paise' => $unitPricePaise,
                    'mrp_paise_snapshot' => $mrpPaise,
                    'selling_price_paise_snapshot' => $unitPricePaise,
                    'regular_unit_price_paise' => $unitPricePaise,
                    'net_line_paise' => $lineSubtotalPaise,
                    'quantity' => $quantity,
                    'line_subtotal_paise' => $lineSubtotalPaise,
                ]);
                $auditAction = 'orders.subscription_item_added';
                $auditQty = $quantity;
            }

            $this->reReserveAndSyncTotals($actor, $locked, $store, 'Subscription order item added');

            $this->auditLogger->log(
                action: $auditAction,
                subject: $locked,
                targetLabel: $locked->order_code,
                newState: [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $auditQty,
                    'actor_id' => $actor->id,
                ],
            );

            return $locked->fresh(['items.product', 'assignedStore']);
        }, 5);

        return $updated;
    }

    public function updateItemQuantity(
        User $actor,
        Order $order,
        int $orderItemId,
        float $quantity,
    ): Order {
        Gate::forUser($actor)->authorize('update', $order);

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }

        return DB::transaction(function () use ($actor, $order, $orderItemId, $quantity): Order {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEditableSubscriptionOrder($locked);

            $store = $this->resolveStore($locked);
            $item = OrderItem::query()->where('order_id', $locked->id)->findOrFail($orderItemId);
            $oldQty = (float) $item->quantity;
            $lineSubtotalPaise = (int) round(((int) $item->unit_price_paise) * $quantity);

            $item->update([
                'quantity' => $quantity,
                'net_line_paise' => $lineSubtotalPaise,
                'line_subtotal_paise' => $lineSubtotalPaise,
            ]);

            $this->reReserveAndSyncTotals($actor, $locked, $store, 'Subscription order item quantity updated');

            $this->auditLogger->log(
                action: 'orders.subscription_item_updated',
                subject: $locked,
                targetLabel: $locked->order_code,
                newState: [
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name_snapshot,
                    'from_quantity' => $oldQty,
                    'to_quantity' => $quantity,
                    'actor_id' => $actor->id,
                ],
            );

            return $locked->fresh(['items.product', 'assignedStore']);
        }, 5);
    }

    public function removeItem(User $actor, Order $order, int $orderItemId): Order
    {
        Gate::forUser($actor)->authorize('update', $order);

        return DB::transaction(function () use ($actor, $order, $orderItemId): Order {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEditableSubscriptionOrder($locked);

            $item = OrderItem::query()->where('order_id', $locked->id)->findOrFail($orderItemId);
            $meta = [
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name_snapshot,
                'quantity' => (float) $item->quantity,
                'actor_id' => $actor->id,
            ];
            $item->delete();

            $this->inventoryService->releaseOrderReservations($actor, $locked, 'Subscription order item removed');

            if ($locked->items()->count() > 0 && $locked->assigned_store_id !== null) {
                $store = $this->resolveStore($locked);
                $this->reReserveAndSyncTotals($actor, $locked, $store, 'Subscription order re-reserved after item removal');
            } else {
                $locked->update([
                    'subtotal_paise' => 0,
                    'payable_amount_paise' => 0,
                    'delivery_charge_paise' => 0,
                    'discount_paise' => 0,
                    'wallet_paise' => 0,
                    'reservation_status' => OrderReservationStatus::Unreserved,
                    'updated_by' => $actor->id,
                ]);
            }

            $this->auditLogger->log(
                action: 'orders.subscription_item_removed',
                subject: $locked,
                targetLabel: $locked->order_code,
                newState: $meta,
            );

            return $locked->fresh(['items.product', 'assignedStore']);
        }, 5);
    }

    private function assertEditableSubscriptionOrder(Order $order): void
    {
        if (! $order->is_subscription) {
            throw ValidationException::withMessages(['order' => 'Products can only be edited on subscription orders.']);
        }

        if (! self::isEditable($order)) {
            throw ValidationException::withMessages(['order' => 'Products cannot be changed after the order is dispatched.']);
        }
    }

    private function resolveStore(Order $order): LocalStore
    {
        if ($order->assigned_store_id === null) {
            throw ValidationException::withMessages(['order' => 'Assign a local store before adding products.']);
        }

        $store = LocalStore::query()->find($order->assigned_store_id);
        if ($store === null) {
            throw ValidationException::withMessages(['order' => 'Assigned local store not found.']);
        }

        return $store;
    }

    private function reReserveAndSyncTotals(User $actor, Order $order, LocalStore $store, string $reason): void
    {
        // Release any prior reservation inside this transaction, then atomically reserve all current items.
        $this->inventoryService->releaseOrderReservations($actor, $order, $reason);

        $res = $this->inventoryService->reserveOrderInventory($actor, $order, $store, $reason);
        if (! $res['success']) {
            $first = $res['shortages'][0] ?? null;
            $availQty = $first !== null ? rtrim(rtrim(number_format(((int) ($first['available_milli'] ?? 0)) / 1000, 3, '.', ''), '0'), '.') : '0';
            $availLabel = $availQty === '' ? '0' : $availQty;

            throw ValidationException::withMessages([
                'quantity' => "Only {$availLabel} left at {$store->name}.",
            ]);
        }

        // Keep order header totals at 0 to satisfy the DB chk_orders_payable constraint
        // (customer is not charged; line items retain unit_price_paise & line_subtotal_paise for reporting).
        $order->update([
            'subtotal_paise' => 0,
            'discount_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 0,
            'wallet_paise' => 0,
            'updated_by' => $actor->id,
        ]);

        $this->lifecycle->syncReservationStatus($order, $actor, $reason);
    }
}
