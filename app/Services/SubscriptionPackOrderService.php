<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\SubscriptionStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderItem;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackResult;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Preview counts, stock summary, fair transactional order generation, waiting-for-stock
 * handling, partial order creation, retry/late-subscriber runs, and delivered completion tracking.
 */
class SubscriptionPackOrderService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly SubscriptionScheduleService $scheduleService,
        private readonly SubscriptionStatusService $statusService,
        private readonly SubscriptionStoreAssignmentService $storeAssigner,
        private readonly AssignmentEligibilityService $eligibility,
        private readonly OrderLifecycleService $lifecycle,
        private readonly InventoryService $inventoryService,
        private readonly OrderFulfillmentService $fulfillment,
    ) {}

    /**
     * Live preview counts for a delivery date.
     *
     * @return array{due: int, total_members: int, skipped_vacation: int, skipped_other: int, no_store: int}
     */
    public function previewForDate(CarbonImmutable $date): array
    {
        $day = $date->setTimezone(self::TIMEZONE)->startOfDay();
        $dateStr = $day->toDateString();

        $subscriptions = Subscription::query()
            ->with(['pauses', 'deliveries' => fn ($q) => $q->where('delivery_date', $dateStr)])
            ->whereIn('status', [
                SubscriptionStatus::Upcoming->value,
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Paused->value,
            ])
            ->get();

        $due = 0;
        $totalMembers = 0;
        $skippedVacation = 0;
        $skippedOther = 0;
        $noStore = 0;

        foreach ($subscriptions as $sub) {
            if ($sub->start_date !== null && $sub->start_date->setTimezone(self::TIMEZONE)->startOfDay()->gt($day)) {
                $skippedOther++;

                continue;
            }
            if ($sub->end_date !== null && $sub->end_date->setTimezone(self::TIMEZONE)->startOfDay()->lt($day)) {
                $skippedOther++;

                continue;
            }
            if ($this->statusService->isPausedOn($sub, $dateStr)) {
                $skippedVacation++;

                continue;
            }

            $delivery = $sub->deliveries->first();
            if ($delivery === null || $delivery->status !== SubscriptionDeliveryStatus::Scheduled) {
                $skippedOther++;

                continue;
            }

            $due++;
            $totalMembers += (int) $sub->members;
            if ($sub->local_store_id === null) {
                $noStore++;
            }
        }

        return [
            'due' => $due,
            'total_members' => $totalMembers,
            'skipped_vacation' => $skippedVacation,
            'skipped_other' => $skippedOther,
            'no_store' => $noStore,
        ];
    }

    /**
     * Compute total required stock per pack item across all due subscribers vs total available stock.
     *
     * @return list<array{product_id: ?int, name: string, unit: string, needed: float, available: float, short: bool}>
     */
    public function stockSummaryForPack(SubscriptionPack $pack): array
    {
        $pack->loadMissing('items');
        $preview = $this->previewForDate($pack->delivery_date);
        $totalMembers = max(0, (int) $preview['total_members']);

        $summary = [];
        foreach ($pack->items as $item) {
            $needed = round(((float) $item->quantity_per_person) * $totalMembers, 3);
            $available = 0.0;

            if ($item->product_id !== null) {
                $rows = StoreInventory::query()
                    ->where('product_id', $item->product_id)
                    ->where('is_active', true)
                    ->get(['quantity_on_hand', 'reserved_quantity']);

                foreach ($rows as $row) {
                    $available += max(0.0, (float) $row->quantity_on_hand - (float) $row->reserved_quantity);
                }
            }

            $summary[] = [
                'product_id' => $item->product_id,
                'name' => $item->name_snapshot,
                'unit' => (string) ($item->unit_snapshot ?? ''),
                'needed' => $needed,
                'available' => round($available, 3),
                'short' => $needed > $available,
            ];
        }

        return $summary;
    }

    public static function isPieceUnit(?string $unit): bool
    {
        $u = mb_strtolower(trim((string) $unit));

        return in_array($u, ['piece', 'pieces', 'pc', 'pcs', 'bunch', 'bunches', 'pack', 'packs', 'dozen', 'box', 'tray', 'crate', 'unit', 'units'], true);
    }

    public static function hasFractionalPieceItem(SubscriptionPack $pack): bool
    {
        $pack->loadMissing('items');
        foreach ($pack->items as $item) {
            $qty = (float) $item->quantity_per_person;
            if (self::isPieceUnit($item->unit_snapshot) && ($qty < 1 || abs($qty - round($qty)) > 0.0001)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate zero-payment subscription orders in fair order (start_date ASC, id ASC).
     * Idempotent: existing created orders are never duplicated.
     *
     * @return array{created: int, skipped: int, waiting_for_stock: int, needs_attention: int, already_created: int}
     */
    public function generateOrders(
        SubscriptionPack $pack,
        ?User $actor = null,
        bool $onlyWaitingOrFailed = false,
        bool $allowPartial = false,
        ?int $onlySubscriptionId = null,
    ): array {
        $pack->loadMissing('items');
        if ($pack->status === SubscriptionPackStatus::Cancelled) {
            throw ValidationException::withMessages([
                'pack' => 'Cannot generate orders for a cancelled pack.',
            ]);
        }
        if ($pack->items->isEmpty()) {
            throw ValidationException::withMessages([
                'pack' => 'Add at least one product before creating orders.',
            ]);
        }
        if (self::hasFractionalPieceItem($pack)) {
            throw ValidationException::withMessages([
                'pack' => 'Piece items need whole numbers. Fix pack item quantities before creating orders.',
            ]);
        }

        $day = $pack->delivery_date->setTimezone(self::TIMEZONE)->startOfDay();
        $dateStr = $day->toDateString();

        $subscriptions = Subscription::query()
            ->with(['slot', 'address', 'pauses', 'user.customerProfile', 'deliveries' => fn ($q) => $q->where('delivery_date', $dateStr)])
            ->whereIn('status', [
                SubscriptionStatus::Upcoming->value,
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Paused->value,
            ])
            ->when($onlySubscriptionId !== null, fn ($q) => $q->where('id', $onlySubscriptionId))
            ->when($onlyWaitingOrFailed && $onlySubscriptionId === null, function ($q) use ($pack): void {
                $q->whereHas('packResults', fn ($r) => $r->where('pack_id', $pack->id)->whereIn('status', [
                    SubscriptionPackResultStatus::NeedsAttention->value,
                    SubscriptionPackResultStatus::WaitingForStock->value,
                ]));
            })
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();

        $created = 0;
        $skipped = 0;
        $waitingForStock = 0;
        $needsAttention = 0;
        $alreadyCreated = 0;
        $missingNames = [];

        foreach ($subscriptions as $sub) {
            $delivery = $sub->deliveries->first();

            if ($delivery !== null && $delivery->order_id !== null) {
                $alreadyCreated++;

                continue;
            }

            if ($sub->start_date !== null && $sub->start_date->setTimezone(self::TIMEZONE)->startOfDay()->gt($day)) {
                $this->recordResult($pack, $sub, SubscriptionPackResultStatus::Skipped, 'Not started yet');
                $skipped++;

                continue;
            }
            if ($sub->end_date !== null && $sub->end_date->setTimezone(self::TIMEZONE)->startOfDay()->lt($day)) {
                $this->recordResult($pack, $sub, SubscriptionPackResultStatus::Skipped, 'Subscription ended');
                $skipped++;

                continue;
            }
            if ($this->statusService->isPausedOn($sub, $dateStr)) {
                $this->recordResult($pack, $sub, SubscriptionPackResultStatus::Skipped, 'On vacation');
                $skipped++;

                continue;
            }
            if ($delivery === null || ! $this->scheduleService->isDeliveryDue($sub, $day)) {
                $this->recordResult($pack, $sub, SubscriptionPackResultStatus::Skipped, 'Not due today');
                $skipped++;

                continue;
            }

            try {
                $outcome = $this->createOrderForDelivery($pack, $sub, $delivery, $actor, $allowPartial);
                if ($outcome['status'] === 'waiting_for_stock') {
                    foreach ($outcome['missing'] as $m) {
                        $missingNames[$m['name']] = true;
                    }
                    $this->recordResult(
                        $pack,
                        $sub,
                        SubscriptionPackResultStatus::WaitingForStock,
                        'Waiting for stock: '.implode(', ', array_column($outcome['missing'], 'name')),
                        null,
                        $outcome['missing'],
                        false,
                    );
                    $waitingForStock++;
                } else {
                    $isPartial = (bool) $outcome['partial'];
                    $this->recordResult(
                        $pack,
                        $sub,
                        $isPartial ? SubscriptionPackResultStatus::CreatedPartial : SubscriptionPackResultStatus::Created,
                        $isPartial ? 'Created without: '.implode(', ', array_column($outcome['missing'], 'name')) : null,
                        $outcome['order']->id,
                        $isPartial ? $outcome['missing'] : null,
                        $isPartial,
                    );
                    $created++;
                }
            } catch (Throwable $e) {
                $isDbError = $e instanceof QueryException;
                $reason = $isDbError
                    ? 'Order could not be created (database error). See log.'
                    : mb_substr($e->getMessage() ?: 'Order creation failed', 0, 250);
                Log::error('Subscription pack order creation failed', [
                    'pack_id' => $pack->id,
                    'subscription_id' => $sub->id,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                    'location' => $e->getFile().':'.$e->getLine(),
                ]);
                $delivery->update([
                    'generation_status' => SubscriptionDeliveryGenerationStatus::Failed,
                    'generation_error' => $reason,
                ]);
                $this->recordResult($pack, $sub, SubscriptionPackResultStatus::NeedsAttention, $reason);
                $needsAttention++;
            }
        }

        $totalCreated = $pack->results()->whereIn('status', [
            SubscriptionPackResultStatus::Created->value,
            SubscriptionPackResultStatus::CreatedPartial->value,
        ])->count();
        $totalWaiting = $pack->results()->where('status', SubscriptionPackResultStatus::WaitingForStock->value)->count();
        $totalNeeds = $pack->results()->where('status', SubscriptionPackResultStatus::NeedsAttention->value)->count();
        $totalDue = $totalCreated + $totalWaiting + $totalNeeds;

        $pack->status = ($totalWaiting > 0 || $totalNeeds > 0)
            ? ($totalCreated > 0 ? SubscriptionPackStatus::PartiallyCreated : SubscriptionPackStatus::Published)
            : ($totalCreated > 0 ? SubscriptionPackStatus::OrdersCreated : $pack->status);
        if ($totalCreated > 0 && $pack->orders_created_at === null) {
            $pack->orders_created_at = CarbonImmutable::now(self::TIMEZONE);
        }
        $pack->save();

        if ($waitingForStock > 0) {
            $this->notifyWaitingForStock($pack, $totalWaiting, array_keys($missingNames));
        }

        if ($created > 0 || $needsAttention > 0) {
            $this->notifyPackRun($pack, $totalCreated, $totalDue, $totalNeeds + $totalWaiting);
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'waiting_for_stock' => $waitingForStock,
            'needs_attention' => $needsAttention,
            'already_created' => $alreadyCreated,
        ];
    }

    /**
     * Mark past-date WaitingForStock delivery rows as missed_out_of_stock and extend plan end_date.
     */
    public function expirePastWaitingDeliveries(?CarbonImmutable $now = null): int
    {
        $today = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE)->startOfDay();
        $todayStr = $today->toDateString();

        $waitingResults = SubscriptionPackResult::query()
            ->with(['pack', 'subscription'])
            ->where('status', SubscriptionPackResultStatus::WaitingForStock->value)
            ->whereHas('pack', fn ($q) => $q->whereDate('delivery_date', '<', $todayStr))
            ->get();

        $count = 0;
        foreach ($waitingResults as $result) {
            $sub = $result->subscription;
            $pack = $result->pack;
            if ($sub === null || $pack === null) {
                continue;
            }

            $updated = SubscriptionDelivery::query()
                ->where('subscription_id', $sub->id)
                ->whereDate('delivery_date', $pack->delivery_date->toDateString())
                ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                ->update([
                    'status' => SubscriptionDeliveryStatus::MissedOutOfStock->value,
                    'seq' => null,
                ]);

            if ($updated > 0) {
                $this->scheduleService->recalculateEndDate($sub);
                $result->update([
                    'status' => SubscriptionPackResultStatus::Skipped,
                    'reason' => 'Missed (out of stock)',
                ]);
                $count++;

                try {
                    AdminOperationalAlertOccurred::dispatch(
                        type: AdminNotificationType::SubscriptionDeliveryMissedStock,
                        title: 'Subscription delivery missed (stock)',
                        message: sprintf('Delivery missed for %s on %s due to out of stock.', $sub->customer_name, $pack->delivery_date->format('D j M')),
                        severity: 'warning',
                        relatedType: 'subscription',
                        relatedId: $sub->id,
                        actionUrl: route('admin.subscriptions.show', $sub->id),
                        dedupeKey: 'sub-missed-stock-'.$result->id,
                        meta: ['subscription_id' => $sub->id, 'pack_id' => $pack->id],
                    );
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $count;
    }

    /**
     * Cancel a pack and cascade-cancel all cancellable orders created from it.
     * Blocks if any order is already out for delivery or delivered.
     *
     * @return array{cancelled_orders: int, pack: SubscriptionPack}
     *
     * @throws ValidationException
     */
    public function cancelPack(SubscriptionPack $pack, ?User $actor = null, ?string $reason = null): array
    {
        $orders = $pack->orders()->get();

        $blocking = $orders->filter(fn (Order $o): bool => in_array($o->delivery_status, [
            OrderDeliveryStatus::OutForDelivery,
            OrderDeliveryStatus::Delivered,
        ], true) || $o->order_status === OrderStatus::Completed);

        if ($blocking->isNotEmpty()) {
            $codes = $blocking->pluck('order_code')->take(5)->implode(', ');
            $count = $blocking->count();
            $noun = $count === 1 ? 'order is' : 'orders are';
            throw ValidationException::withMessages([
                'pack' => "Cannot cancel: {$count} {$noun} out for delivery or delivered ({$codes}). Handle or cancel individual orders instead.",
            ]);
        }

        $cancelActor = $actor ?? User::query()->where('is_active', true)->orderBy('id')->first();
        $baseReason = sprintf('Cancelled because daily pack %s was cancelled', $pack->name);
        $fullReason = trim((string) $reason) !== ''
            ? $baseReason.': '.trim((string) $reason)
            : $baseReason;

        $cancelledCount = 0;

        foreach ($orders as $order) {
            if ($order->order_status === OrderStatus::Cancelled) {
                continue;
            }

            if ($cancelActor !== null) {
                $this->cancelSinglePackOrder($pack, $order, $cancelActor, $fullReason);
                $cancelledCount++;
            }
        }

        $pack->status = SubscriptionPackStatus::Cancelled;
        $pack->active_delivery_date = null;
        $pack->cancelled_at = CarbonImmutable::now(self::TIMEZONE);
        $pack->save();

        try {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::OrderCancelled,
                title: "Pack cancelled: {$cancelledCount} ".($cancelledCount === 1 ? 'order' : 'orders').' cancelled',
                message: sprintf('Daily pack "%s" (%s) was cancelled. %d %s cancelled and stock released.', $pack->name, $pack->delivery_date->format('D j M'), $cancelledCount, $cancelledCount === 1 ? 'order was' : 'orders were'),
                severity: 'info',
                relatedType: 'subscription_pack',
                relatedId: $pack->id,
                actionUrl: route('admin.subscriptions.packs.show', $pack->id),
                dedupeKey: 'sub-pack-cancelled-'.$pack->id,
                meta: ['pack_id' => $pack->id, 'cancelled_orders' => $cancelledCount],
            );
        } catch (Throwable $e) {
            report($e);
        }

        return ['cancelled_orders' => $cancelledCount, 'pack' => $pack];
    }

    /**
     * Cancel a single order belonging to a pack through the normal cancel flow,
     * release reservations, clear store/partner assignment, update pack result,
     * and reset the subscription_deliveries row back to scheduled.
     */
    public function cancelSinglePackOrder(SubscriptionPack $pack, Order $order, User $actor, string $reason): void
    {
        if ($order->order_status !== OrderStatus::Cancelled) {
            $this->fulfillment->cancelOrder($actor, $order, $reason);
            $order->forceFill([
                'assigned_store_id' => null,
                'assigned_delivery_partner_id' => null,
                'store_assignment_mode' => null,
                'partner_assignment_mode' => null,
            ])->save();
        }

        SubscriptionDelivery::query()
            ->where('order_id', $order->id)
            ->update([
                'status' => SubscriptionDeliveryStatus::Scheduled->value,
                'order_id' => null,
                'generation_status' => SubscriptionDeliveryGenerationStatus::Pending->value,
                'generation_error' => null,
            ]);

        SubscriptionPackResult::query()
            ->where('pack_id', $pack->id)
            ->where('order_id', $order->id)
            ->update([
                'status' => SubscriptionPackResultStatus::Cancelled->value,
                'reason' => 'Pack cancelled',
            ]);
    }

    /**
     * Idempotent listener called from OrderDeliveryService::markDelivered().
     */
    public function markDeliveryCompletedForOrder(Order $order, ?User $actor = null): void
    {
        if (! $order->is_subscription) {
            return;
        }

        $delivery = SubscriptionDelivery::query()
            ->where('order_id', $order->id)
            ->lockForUpdate()
            ->first();

        if ($delivery === null || $delivery->status === SubscriptionDeliveryStatus::Delivered) {
            return;
        }

        $now = CarbonImmutable::now(self::TIMEZONE);
        $delivery->status = SubscriptionDeliveryStatus::Delivered;
        $delivery->delivered_at = $now;
        $delivery->delivered_by_user_id = $actor?->id;
        $delivery->save();

        $subscription = Subscription::query()->lockForUpdate()->find($delivery->subscription_id);
        if ($subscription !== null) {
            if ($subscription->first_delivered_at === null) {
                $subscription->first_delivered_at = $now;
                $subscription->save();
            }

            $this->statusService->sync($subscription, $now);
        }
    }

    /**
     * @return array{status: string, order?: Order, missing: list<array<string, mixed>>, partial: bool}
     */
    private function createOrderForDelivery(
        SubscriptionPack $pack,
        Subscription $sub,
        SubscriptionDelivery $delivery,
        ?User $actor,
        bool $allowPartial,
    ): array {
        $address = $sub->address;
        if ($address === null) {
            throw new \RuntimeException('No delivery address on subscription.');
        }
        if ($address->service_area_id === null) {
            throw new \RuntimeException('Delivery address has no service area.');
        }

        $storeId = $sub->local_store_id;
        if ($storeId === null) {
            $autoStore = $this->storeAssigner->autoAssign($sub);
            if ($autoStore === null) {
                throw new \RuntimeException('No store assigned.');
            }
            $storeId = $autoStore->id;
        }

        $profile = $sub->user?->customerProfile;
        if ($profile === null) {
            $profile = CustomerProfile::query()->create([
                'user_id' => $sub->user_id,
                'customer_code' => 'CUST-SUB-'.$sub->user_id,
            ]);
        }

        $address->loadMissing('serviceArea.area.city');
        $serviceArea = $address->serviceArea;
        $store = LocalStore::query()->find($storeId);
        if ($store === null) {
            throw new \RuntimeException('Assigned store not found.');
        }

        $reservationActor = $actor
            ?? $sub->user
            ?? User::query()->orderBy('id')->firstOrFail();

        $addressSnapshot = array_merge([
            'label' => $address->label,
            'recipient_name' => $address->recipient_name,
            'phone' => $address->recipient_mobile,
            'address_line_1' => $address->address_line_1,
            'address_line_2' => $address->address_line_2,
            'landmark' => $address->landmark,
            'pincode' => $address->pincode,
            'area_name' => $serviceArea?->area?->name,
            'city_name' => $serviceArea?->area?->city?->name,
        ], \App\Support\AddressPin::snapshotFields($address));

        $idempotencyKey = sprintf('sub-del-%d-%s-p%d', $sub->id, $pack->delivery_date->toDateString(), $pack->id);
        $orderSlot = $sub->slot?->order_slot ?: 'morning';
        $members = max(1, (int) $sub->members);

        $reserveShortages = [];

        try {
            return DB::transaction(function () use ($pack, $sub, $delivery, $address, $serviceArea, $addressSnapshot, $profile, $store, $storeId, $idempotencyKey, $orderSlot, $members, $actor, $reservationActor, $allowPartial, &$reserveShortages): array {
                $lockedDelivery = SubscriptionDelivery::query()->lockForUpdate()->findOrFail($delivery->id);
                if ($lockedDelivery->order_id !== null) {
                    return [
                        'status' => 'created',
                        'order' => Order::query()->findOrFail($lockedDelivery->order_id),
                        'missing' => [],
                        'partial' => false,
                    ];
                }

                // Reuse an existing live order for the same (customer, pack, date) idempotency key.
                $existingOrder = Order::query()
                    ->where('customer_profile_id', $profile->id)
                    ->where('placement_idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingOrder !== null && $existingOrder->order_status !== OrderStatus::Cancelled) {
                    $lockedDelivery->update([
                        'order_id' => $existingOrder->id,
                        'local_store_id' => $existingOrder->assigned_store_id ?? $storeId,
                        'generation_status' => SubscriptionDeliveryGenerationStatus::Created,
                        'generation_error' => null,
                    ]);

                    return [
                        'status' => 'created',
                        'order' => $existingOrder,
                        'missing' => [],
                        'partial' => false,
                    ];
                }

                // Read-only availability pre-check (actual reservation is performed solely by InventoryService).
                $availableItems = [];
                $missingItems = [];

                foreach ($pack->items as $item) {
                    $needed = round(((float) $item->quantity_per_person) * $members, 3);
                    if ($item->product_id === null) {
                        $availableItems[] = ['item' => $item, 'qty' => $needed];

                        continue;
                    }

                    $inv = StoreInventory::query()
                        ->where('local_store_id', $storeId)
                        ->where('product_id', $item->product_id)
                        ->lockForUpdate()
                        ->first();

                    if ($inv !== null) {
                        $available = max(0.0, (float) $inv->quantity_on_hand - (float) $inv->reserved_quantity);
                        if (! $inv->is_active || $available < $needed) {
                            $missingItems[] = [
                                'product_id' => $item->product_id,
                                'name' => $item->name_snapshot,
                                'unit' => (string) ($item->unit_snapshot ?? ''),
                                'needed' => $needed,
                                'available' => round($available, 3),
                            ];

                            continue;
                        }
                    }

                    $availableItems[] = ['item' => $item, 'qty' => $needed];
                }

                if ($missingItems !== [] && ! $allowPartial) {
                    return [
                        'status' => 'waiting_for_stock',
                        'missing' => $missingItems,
                        'partial' => false,
                    ];
                }

                if ($availableItems === []) {
                    return [
                        'status' => 'waiting_for_stock',
                        'missing' => $missingItems,
                        'partial' => false,
                    ];
                }

                $noteParts = array_filter([
                    $pack->note,
                    $missingItems !== [] ? 'Omitted (out of stock): '.implode(', ', array_column($missingItems, 'name')) : null,
                ]);

                $order = Order::query()->create([
                    'order_code' => 'NB-SUB-'.strtoupper(Str::random(6)),
                    'customer_profile_id' => $profile->id,
                    'customer_address_id' => $address->id,
                    'service_area_id' => $address->service_area_id,
                    'assigned_store_id' => $storeId,
                    'store_assignment_mode' => 'automatic',
                    'delivery_address_snapshot' => $addressSnapshot,
                    'order_status' => OrderStatus::Confirmed,
                    'payment_status' => OrderPaymentStatus::Paid,
                    'reservation_status' => \App\Enums\OrderReservationStatus::Unreserved,
                    'delivery_status' => OrderDeliveryStatus::StoreAssigned,
                    'subtotal_paise' => 0,
                    'discount_paise' => 0,
                    'delivery_charge_paise' => 0,
                    'payable_amount_paise' => 0,
                    'wallet_paise' => 0,
                    'currency' => 'INR',
                    'scheduled_delivery_date' => $pack->delivery_date->toDateString(),
                    'delivery_slot' => $orderSlot,
                    'admin_notes' => $noteParts !== [] ? implode(' | ', $noteParts) : null,
                    'source_channel' => 'subscription',
                    'is_subscription' => true,
                    'subscription_pack_id' => $pack->id,
                    'placement_idempotency_key' => $idempotencyKey,
                    'placed_at' => CarbonImmutable::now(self::TIMEZONE),
                    'confirmed_at' => CarbonImmutable::now(self::TIMEZONE),
                    'created_by' => $actor?->id,
                ]);

                foreach ($availableItems as $entry) {
                    $item = $entry['item'];
                    OrderItem::query()->create([
                        'order_id' => $order->id,
                        'line_type' => OrderItemLineType::LegacyProduct->value,
                        'product_id' => $item->product_id,
                        'product_package_id' => $item->product_package_id,
                        'product_name_snapshot' => $item->name_snapshot,
                        'package_label_snapshot' => $item->variant_label_snapshot,
                        'unit_quantity_snapshot' => 1,
                        'unit_of_measure_snapshot' => $item->unit_snapshot ?: 'unit',
                        'unit_price_paise' => 0,
                        'mrp_paise_snapshot' => (int) $item->mrp_paise_snapshot,
                        'selling_price_paise_snapshot' => 0,
                        'regular_unit_price_paise' => (int) $item->unit_price_paise_snapshot,
                        'net_line_paise' => 0,
                        'quantity' => $entry['qty'],
                        'line_subtotal_paise' => 0,
                    ]);
                }

                // Reserve stock strictly through InventoryService and sync reservation_status.
                $reserveRes = $this->inventoryService->reserveOrderInventory(
                    $reservationActor,
                    $order,
                    $store,
                    sprintf('Daily pack %s', $pack->name),
                );
                if (! $reserveRes['success']) {
                    $reserveShortages = array_map(static fn (array $s): array => [
                        'product_id' => $s['product_id'] ?? null,
                        'name' => (string) ($s['product_name'] ?? 'Item'),
                        'unit' => '',
                        'needed' => round(((int) ($s['requested_milli'] ?? 0)) / 1000, 3),
                        'available' => round(((int) ($s['available_milli'] ?? 0)) / 1000, 3),
                    ], $reserveRes['shortages'] ?? []);

                    throw new \RuntimeException('__SUB_WAIT_STOCK__');
                }

                $this->lifecycle->syncReservationStatus($order, $reservationActor, sprintf('Daily pack %s reserved', $pack->name));

                $this->autoAssignPartner($order, $store, $serviceArea, $actor);

                $lockedDelivery->update([
                    'order_id' => $order->id,
                    'local_store_id' => $storeId,
                    'generation_status' => SubscriptionDeliveryGenerationStatus::Created,
                    'generation_error' => null,
                ]);

                return [
                    'status' => 'created',
                    'order' => $order->fresh(),
                    'missing' => $missingItems,
                    'partial' => $missingItems !== [],
                ];
            }, 5);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                $existingOrder = Order::query()
                    ->where('customer_profile_id', $profile->id)
                    ->where('placement_idempotency_key', $idempotencyKey)
                    ->first();
                if ($existingOrder !== null) {
                    return [
                        'status' => 'created',
                        'order' => $existingOrder,
                        'missing' => [],
                        'partial' => false,
                    ];
                }
            }

            throw $e;
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === '__SUB_WAIT_STOCK__') {
                return [
                    'status' => 'waiting_for_stock',
                    'missing' => $reserveShortages,
                    'partial' => false,
                ];
            }

            throw $e;
        }
    }

    /**
     * Idempotently auto-assign an eligible store-linked delivery partner to a subscription pack order.
     * Reuses AssignmentEligibilityService; when multiple partners are eligible, picks the partner
     * with the fewest active orders on the scheduled delivery date, then lowest id.
     */
    public function autoAssignPartner(
        Order $order,
        LocalStore $store,
        ?ServiceArea $serviceArea,
        ?User $actor = null,
    ): ?DeliveryPartner {
        if ($order->assigned_delivery_partner_id !== null || $serviceArea === null) {
            return null;
        }

        $candidates = $this->eligibility->eligiblePartnersForStore($store, $serviceArea);
        if ($candidates->isEmpty()) {
            return null;
        }

        if ($candidates->count() === 1) {
            $selected = $candidates->first();
        } else {
            $dateStr = $order->scheduled_delivery_date?->toDateString()
                ?? CarbonImmutable::now(self::TIMEZONE)->toDateString();

            $candidateIds = $candidates->pluck('id')->all();
            $counts = Order::query()
                ->selectRaw('assigned_delivery_partner_id, COUNT(*) as active_count')
                ->whereIn('assigned_delivery_partner_id', $candidateIds)
                ->whereDate('scheduled_delivery_date', $dateStr)
                ->whereNotIn('order_status', [
                    OrderStatus::Cancelled->value,
                    OrderStatus::Completed->value,
                    OrderStatus::ReturnedToStore->value,
                ])
                ->groupBy('assigned_delivery_partner_id')
                ->pluck('active_count', 'assigned_delivery_partner_id');

            $selected = $candidates
                ->sortBy(fn (DeliveryPartner $p): array => [
                    (int) ($counts->get($p->id, 0)),
                    (int) $p->id,
                ])
                ->first();
        }

        if ($selected === null) {
            return null;
        }

        $previousDeliveryStatus = $order->delivery_status?->value ?? OrderDeliveryStatus::StoreAssigned->value;

        $order->update([
            'assigned_delivery_partner_id' => $selected->id,
            'partner_assignment_mode' => 'automatic',
            'delivery_status' => OrderDeliveryStatus::PartnerAssigned,
            'updated_by' => $actor?->id,
        ]);

        $this->lifecycle->recordTransition(
            $order,
            'delivery',
            $previousDeliveryStatus,
            OrderDeliveryStatus::PartnerAssigned->value,
            $actor,
            'Auto-assigned delivery partner for daily pack',
        );

        OrderAssignmentHistory::query()->create([
            'order_id' => $order->id,
            'assignment_type' => 'partner',
            'previous_partner_id' => null,
            'new_partner_id' => $selected->id,
            'selection_mode' => 'automatic',
            'reason' => 'Auto-assigned delivery partner for daily pack',
            'actor_user_id' => $actor?->id,
        ]);

        $partnerUserId = (int) ($selected->user_id ?? $selected->user?->id ?? 0);
        if ($partnerUserId > 0) {
            $area = (string) ($order->delivery_address_snapshot['area_name'] ?? $serviceArea->area?->name ?? '');
            $slot = $order->delivery_slot instanceof \App\Enums\DeliverySlot
                ? $order->delivery_slot
                : (is_string($order->delivery_slot) ? \App\Enums\DeliverySlot::tryFrom($order->delivery_slot) : null);
            $slotText = $slot !== null ? trim($slot->label().($slot->window() !== '' ? ' ('.$slot->window().')' : '')) : '';
            $parts = array_filter([
                "Order {$order->order_code}",
                $area !== '' ? $area : null,
                $slotText !== '' ? $slotText : null,
            ]);

            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::DeliveryAssigned,
                title: 'New delivery assigned',
                message: implode(' · ', $parts),
                actionUrl: route('admin.partner.deliveries.show', $order),
                relatedType: Order::class,
                relatedId: $order->id,
                meta: [
                    'order_code' => $order->order_code,
                    'partner_id' => $selected->id,
                    'assignment_mode' => 'automatic',
                    'source' => 'subscription_pack',
                    'assigned_at' => now()->toIso8601String(),
                    'delivery_slot' => $slot?->value,
                    'scheduled_delivery_date' => $order->scheduled_delivery_date?->toDateString(),
                ],
                dedupeKey: 'delivery.assigned:'.$order->id.':'.$selected->id,
                recipientUserIds: [$partnerUserId],
            );
        }

        return $selected;
    }

    /**
     * @param  ?list<array<string, mixed>>  $missingItems
     */
    private function recordResult(
        SubscriptionPack $pack,
        Subscription $sub,
        SubscriptionPackResultStatus $status,
        ?string $reason = null,
        ?int $orderId = null,
        ?array $missingItems = null,
        bool $isPartial = false,
    ): void {
        $existing = SubscriptionPackResult::query()
            ->where('pack_id', $pack->id)
            ->where('subscription_id', $sub->id)
            ->first();

        if ($existing !== null) {
            $existing->update([
                'status' => $status,
                'reason' => $reason,
                'missing_items' => $missingItems,
                'is_partial' => $isPartial,
                'order_id' => $orderId ?? $existing->order_id,
                'attempts' => $existing->attempts + 1,
            ]);

            return;
        }

        SubscriptionPackResult::query()->create([
            'pack_id' => $pack->id,
            'subscription_id' => $sub->id,
            'status' => $status,
            'reason' => $reason,
            'missing_items' => $missingItems,
            'is_partial' => $isPartial,
            'order_id' => $orderId,
            'attempts' => 1,
        ]);
    }

    /**
     * @param  list<string>  $missingNames
     */
    private function notifyWaitingForStock(SubscriptionPack $pack, int $waitingCount, array $missingNames): void
    {
        try {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::SubscriptionWaitingForStock,
                title: 'Subscription orders waiting for stock',
                message: sprintf(
                    '%d subscription orders waiting for stock (%s) for %s.',
                    $waitingCount,
                    implode(', ', array_slice($missingNames, 0, 5)),
                    $pack->delivery_date->format('D j M'),
                ),
                severity: 'warning',
                relatedType: 'subscription_pack',
                relatedId: $pack->id,
                actionUrl: route('admin.subscriptions.packs.show', $pack->id),
                dedupeKey: 'sub-pack-wait-'.$pack->id.'-'.$waitingCount,
                meta: ['pack_id' => $pack->id, 'waiting' => $waitingCount],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function notifyPackRun(SubscriptionPack $pack, int $created, int $due, int $attention): void
    {
        try {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::SubscriptionPackOrdersCreated,
                title: 'Daily pack orders created',
                message: sprintf('Daily pack orders created: %d of %d (%d need attention).', $created, $due, $attention),
                severity: $attention > 0 ? 'warning' : 'info',
                relatedType: 'subscription_pack',
                relatedId: $pack->id,
                actionUrl: route('admin.subscriptions.packs.show', $pack->id),
                dedupeKey: 'sub-pack-run-'.$pack->id.'-'.$created.'-'.$attention,
                meta: ['pack_id' => $pack->id, 'created' => $created, 'attention' => $attention],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
