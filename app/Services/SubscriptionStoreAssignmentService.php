<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\LocalStore;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deterministic auto-assignment and audited manual reassignment of local stores for subscriptions.
 */
class SubscriptionStoreAssignmentService
{
    /**
     * Find active local stores covering the given service_area_id.
     *
     * @return Collection<int, LocalStore>
     */
    public function coveringStoresForServiceArea(?int $serviceAreaId): Collection
    {
        if ($serviceAreaId === null) {
            return collect();
        }

        return LocalStore::query()
            ->where('is_active', true)
            ->whereHas('serviceAreas', fn ($q) => $q->where('service_areas.id', $serviceAreaId))
            ->withCount([
                'subscriptions as active_subscriptions_count' => fn ($q) => $q->whereIn('status', [
                    SubscriptionStatus::Upcoming->value,
                    SubscriptionStatus::Active->value,
                    SubscriptionStatus::Paused->value,
                ]),
            ])
            ->orderBy('active_subscriptions_count')
            ->orderBy('id')
            ->get();
    }

    /**
     * Pick the covering store with the lowest active subscription count (tie-break: lowest id).
     * If none covers the address, leaves local_store_id null and notifies admins.
     */
    public function autoAssign(Subscription $subscription): ?LocalStore
    {
        $subscription->loadMissing('address');
        $serviceAreaId = $subscription->address?->service_area_id;

        /** @var LocalStore|null $store */
        $store = $this->coveringStoresForServiceArea($serviceAreaId)->first();

        DB::transaction(function () use ($subscription, $store): void {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $locked->local_store_id = $store?->id;
            $locked->assignment_mode = 'auto';
            $locked->save();

            if ($store !== null) {
                $locked->deliveries()
                    ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                    ->update(['local_store_id' => $store->id]);
            }
        }, 5);

        if ($store === null) {
            $this->notifyNeedsStore($subscription);
        }

        return $store;
    }

    /**
     * Manually reassign a subscription's store. Updates only scheduled delivery rows (never delivered).
     *
     * @throws ValidationException
     */
    public function manualAssign(
        Subscription $subscription,
        LocalStore $store,
        User $actor,
        bool $overrideAnyStore = false,
    ): Subscription {
        if (! $actor->can('subscriptions.manage')) {
            abort(403);
        }

        $subscription->loadMissing('address');
        $serviceAreaId = $subscription->address?->service_area_id;

        if (! $overrideAnyStore && $serviceAreaId !== null) {
            $covers = $store->serviceAreas()->where('service_areas.id', $serviceAreaId)->exists();
            if (! $covers) {
                throw ValidationException::withMessages([
                    'store' => 'This store does not cover the subscription address. Enable override to assign any store.',
                ]);
            }
        }

        $previousStoreId = $subscription->local_store_id;
        $previousMode = $subscription->assignment_mode;

        $updated = DB::transaction(function () use ($subscription, $store): Subscription {
            /** @var Subscription $locked */
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $locked->local_store_id = $store->id;
            $locked->assignment_mode = 'manual';
            $locked->save();

            $locked->deliveries()
                ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                ->update(['local_store_id' => $store->id]);

            return $locked->fresh();
        }, 5);

        app(AuditLogger::class)->log(
            action: 'subscription.store_reassigned',
            targetLabel: "subscription:{$updated->id}",
            previousState: [
                'local_store_id' => $previousStoreId,
                'assignment_mode' => $previousMode,
            ],
            newState: [
                'local_store_id' => $store->id,
                'store_name' => $store->name,
                'assignment_mode' => 'manual',
                'override_any_store' => $overrideAnyStore,
            ],
        );

        return $updated;
    }

    /**
     * Re-run auto-assignment for all live subscriptions without a local store.
     */
    public function assignUnassigned(): int
    {
        $unassigned = Subscription::query()
            ->with('address')
            ->whereNull('local_store_id')
            ->whereIn('status', [
                SubscriptionStatus::Upcoming->value,
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Paused->value,
            ])
            ->orderBy('id')
            ->get();

        $assignedCount = 0;
        foreach ($unassigned as $subscription) {
            if ($this->autoAssign($subscription) !== null) {
                $assignedCount++;
            }
        }

        return $assignedCount;
    }

    private function notifyNeedsStore(Subscription $subscription): void
    {
        try {
            AdminOperationalAlertOccurred::dispatch(
                type: AdminNotificationType::SubscriptionNeedsStore,
                title: 'Subscription needs a store',
                message: sprintf(
                    'Subscription #%d (%s) could not be auto-assigned to a local store.',
                    $subscription->id,
                    $subscription->customer_name,
                ),
                severity: 'warning',
                relatedType: 'subscription',
                relatedId: $subscription->id,
                actionUrl: route('admin.subscriptions.show', $subscription->id),
                dedupeKey: 'subscription-needs-store-'.$subscription->id,
                meta: ['subscription_id' => $subscription->id],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
