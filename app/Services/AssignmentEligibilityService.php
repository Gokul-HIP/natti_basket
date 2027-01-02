<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\PartnerAvailabilityStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\ServiceArea;
use App\Support\ServiceabilityQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AssignmentEligibilityService
{
    /**
     * Workflow A: Independent delivery partner auto-assignment candidates for an active service area.
     *
     * @return Collection<int, DeliveryPartner>
     */
    public function eligibleIndependentPartnersForAutoAssign(ServiceArea $serviceArea): Collection
    {
        if (! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            return collect();
        }

        return DeliveryPartner::query()
            ->with('user')
            ->eligibleProfile()
            ->where('delivery_partners.auto_assign_enabled', true)
            ->whereDoesntHave('activeStoreLink')
            ->whereHas('serviceAreas', static fn (Builder $q): Builder => $q->where('service_areas.id', $serviceArea->id))
            ->orderBy('delivery_partners.id')
            ->get();
    }

    /**
     * Manual order creation: Active, available independent partners covering an active service area.
     *
     * @return Collection<int, DeliveryPartner>
     */
    public function eligibleIndependentPartnersForManual(ServiceArea $serviceArea): Collection
    {
        if (! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            return collect();
        }

        return DeliveryPartner::query()
            ->with('user')
            ->eligibleProfile()
            ->whereDoesntHave('activeStoreLink')
            ->whereHas('serviceAreas', static fn (Builder $q): Builder => $q->where('service_areas.id', $serviceArea->id))
            ->orderBy('delivery_partners.id')
            ->get();
    }

    /**
     * Active stores covering an active service area (ordered deterministically: auto-assign enabled first, then ID).
     *
     * @return Collection<int, LocalStore>
     */
    public function eligibleStoresForServiceArea(ServiceArea $serviceArea): Collection
    {
        if (! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            return collect();
        }

        return LocalStore::query()
            ->active()
            ->whereHas('serviceAreas', static fn (Builder $q): Builder => $q->where('service_areas.id', $serviceArea->id))
            ->orderByDesc('local_stores.auto_assign_enabled')
            ->orderBy('local_stores.id')
            ->get();
    }

    /**
     * Workflow B & C: Eligible local stores for auto-assignment in an active service area.
     *
     * @return Collection<int, LocalStore>
     */
    public function eligibleStoresForAutoAssign(ServiceArea $serviceArea): Collection
    {
        if (! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            return collect();
        }

        return LocalStore::query()
            ->active()
            ->where('local_stores.auto_assign_enabled', true)
            ->whereHas('serviceAreas', static fn (Builder $q): Builder => $q->where('service_areas.id', $serviceArea->id))
            ->orderBy('local_stores.id')
            ->get();
    }

    /**
     * Workflows B, C & D2: Eligible linked delivery partners for a store in an active service area.
     * Requires the service area to be serviceable AND covered by BOTH the store and the partner.
     *
     * @return Collection<int, DeliveryPartner>
     */
    public function eligiblePartnersForStore(LocalStore $store, ServiceArea $serviceArea): Collection
    {
        if (! $store->is_active || ! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            return collect();
        }

        $storeCoversArea = $store->serviceAreas()->where('service_areas.id', $serviceArea->id)->exists();
        if (! $storeCoversArea) {
            return collect();
        }

        return DeliveryPartner::query()
            ->with('user')
            ->eligibleProfile()
            ->whereHas('activeStoreLink', static fn (Builder $q): Builder => $q->where('local_store_id', $store->id))
            ->whereHas('serviceAreas', static fn (Builder $q): Builder => $q->where('service_areas.id', $serviceArea->id))
            ->orderBy('delivery_partners.id')
            ->get();
    }

    /**
     * Workflow B vs C helper: Resolve automatic store partner selection if store is in `automatic` mode.
     */
    public function selectAutomaticPartnerForStore(LocalStore $store, ServiceArea $serviceArea): ?DeliveryPartner
    {
        if ($store->partner_assignment_mode !== StorePartnerAssignmentMode::Automatic) {
            return null;
        }

        $candidates = $this->eligiblePartnersForStore($store, $serviceArea);
        $picked = app(DeliveryPartnerAssignmentService::class)->pickFromCandidates($candidates);

        return $picked['partner'] ?? null;
    }

    /**
     * Workflow D1 & D2: Check whether an administrator can manually assign an order to a partner.
     * Store-linked partners must be assigned through their active linked store (never independently).
     */
    public function isPartnerEligibleForManualAssignment(
        DeliveryPartner $partner,
        ServiceArea $serviceArea,
        ?LocalStore $throughStore = null,
    ): bool {
        if (! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            return false;
        }

        $partner->loadMissing(['user', 'activeStoreLink.localStore']);

        if (
            ! $partner->is_active
            || $partner->user?->account_status !== AccountStatus::Active
            || $partner->availability_status !== PartnerAvailabilityStatus::Available
        ) {
            return false;
        }

        $partnerCovers = $partner->serviceAreas()->where('service_areas.id', $serviceArea->id)->exists();
        if (! $partnerCovers) {
            return false;
        }

        $activeLink = $partner->activeStoreLink;

        if ($throughStore !== null) {
            if (! $throughStore->is_active || $activeLink === null || $activeLink->local_store_id !== $throughStore->id) {
                return false;
            }

            return $throughStore->serviceAreas()->where('service_areas.id', $serviceArea->id)->exists();
        }

        // Independent manual assignment is only allowed when partner has NO active store link
        return $activeLink === null;
    }
}
