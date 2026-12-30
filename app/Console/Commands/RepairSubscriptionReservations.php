<?php

namespace App\Console\Commands;

use App\Enums\InventoryReservationStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionPackStatus;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\OrderLifecycleService;
use App\Services\SubscriptionPackOrderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairSubscriptionReservations extends Command
{
    protected $signature = 'subscriptions:repair-reservations {--apply : Write changes (default is dry-run)}';

    protected $description = 'Repair unreserved subscription orders (reconciling stray reserved_quantity) and cancel orphan orders of cancelled packs.';

    public function handle(
        InventoryService $inventoryService,
        OrderLifecycleService $lifecycle,
        SubscriptionPackOrderService $packOrderService,
    ): int {
        $apply = (bool) $this->option('apply');
        $actor = User::query()->orderBy('id')->first();

        if ($actor === null) {
            $this->error('No user found to attribute repair actions.');

            return self::FAILURE;
        }

        $rows = [];

        // (a) Active subscription orders with no active InventoryReservation records.
        $activeReservedOrderIds = InventoryReservation::query()
            ->where('reference_type', Order::class)
            ->where('status', InventoryReservationStatus::Active->value)
            ->pluck('reference_id')
            ->all();

        $unreservedOrders = Order::query()
            ->with(['items.product', 'assignedStore'])
            ->where('is_subscription', true)
            ->whereNotIn('order_status', [OrderStatus::Cancelled->value, OrderStatus::Completed->value])
            ->when($activeReservedOrderIds !== [], fn ($q) => $q->whereNotIn('id', $activeReservedOrderIds))
            ->get();

        foreach ($unreservedOrders as $order) {
            if ($order->assignedStore === null) {
                $rows[] = ['reserve', $order->order_code, 'SKIP (no assigned store)'];

                continue;
            }

            $rows[] = ['reserve', $order->order_code, $apply ? 'REPAIRING' : 'WOULD RECONCILE & RESERVE'];

            if ($apply) {
                DB::transaction(function () use ($order, $actor, $inventoryService, $lifecycle): void {
                    // Subtract any stray reserved_quantity (where reserved_quantity > sum of active reservation records).
                    foreach ($order->items as $item) {
                        if ($item->product_id === null) {
                            continue;
                        }
                        $inv = StoreInventory::query()
                            ->where('local_store_id', $order->assigned_store_id)
                            ->where('product_id', $item->product_id)
                            ->lockForUpdate()
                            ->first();
                        if ($inv === null) {
                            continue;
                        }

                        $activeSum = (float) InventoryReservation::query()
                            ->where('store_inventory_id', $inv->id)
                            ->where('status', InventoryReservationStatus::Active->value)
                            ->sum('quantity');

                        $stray = max(0.0, (float) $inv->reserved_quantity - $activeSum);
                        if ($stray > 0) {
                            $inv->update([
                                'reserved_quantity' => number_format(max(0.0, (float) $inv->reserved_quantity - $stray), 3, '.', ''),
                                'updated_by' => $actor->id,
                            ]);
                        }
                    }

                    $res = $inventoryService->reserveOrderInventory($actor, $order, $order->assignedStore, 'Repair subscription order reservation');
                    if ($res['success']) {
                        $lifecycle->syncReservationStatus($order, $actor, 'Repaired reservation');
                    }
                }, 5);
            }
        }

        // (b) Subscription orders whose pack is Cancelled but order is still active.
        $orphanOrders = Order::query()
            ->with('subscriptionPack')
            ->where('is_subscription', true)
            ->whereNotIn('order_status', [OrderStatus::Cancelled->value, OrderStatus::Completed->value])
            ->whereNotIn('delivery_status', [OrderDeliveryStatus::OutForDelivery->value, OrderDeliveryStatus::Delivered->value])
            ->whereHas('subscriptionPack', fn ($q) => $q->where('status', SubscriptionPackStatus::Cancelled->value))
            ->get();

        foreach ($orphanOrders as $order) {
            $pack = $order->subscriptionPack;
            $rows[] = ['cancel_orphan', $order->order_code, $apply ? 'CANCELLING' : 'WOULD CANCEL (pack cancelled)'];

            if ($apply && $pack !== null) {
                $packOrderService->cancelSinglePackOrder(
                    $pack,
                    $order,
                    $actor,
                    sprintf('Cancelled because daily pack %s was cancelled', $pack->name),
                );
            }
        }

        // (c) Cancelled subscription orders still holding legacy idempotency key "sub-del-{sub}-{date}".
        $legacyKeyOrders = Order::query()
            ->where('is_subscription', true)
            ->where('order_status', OrderStatus::Cancelled->value)
            ->where('placement_idempotency_key', 'like', 'sub-del-%')
            ->where('placement_idempotency_key', 'not like', '%-cancelled-%')
            ->get(['id', 'order_code', 'placement_idempotency_key']);

        foreach ($legacyKeyOrders as $order) {
            $oldKey = (string) $order->placement_idempotency_key;
            if (preg_match('/^sub-del-\d+-\d{4}-\d{2}-\d{2}$/', $oldKey) !== 1) {
                continue;
            }

            $newKey = $oldKey.'-cancelled-'.$order->id;
            $rows[] = ['rename_key', $order->order_code, $apply ? "RENAMED -> {$newKey}" : "WOULD RENAME -> {$newKey}"];

            if ($apply) {
                Order::query()->whereKey($order->id)->update(['placement_idempotency_key' => $newKey]);
            }
        }

        if ($rows === []) {
            $this->info('No subscription orders need reservation repair or orphan cancellation.');

            return self::SUCCESS;
        }

        $this->table(['Action', 'Order', 'Status'], $rows);
        if (! $apply) {
            $this->comment('Dry-run only. Re-run with --apply to write changes.');
        }

        return self::SUCCESS;
    }
}
