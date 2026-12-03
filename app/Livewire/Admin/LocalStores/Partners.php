<?php

namespace App\Livewire\Admin\LocalStores;

use App\Enums\AccountStatus;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Services\DeliveryPartnerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Partners extends Component
{
    public LocalStore $store;

    public string $selectedPartnerId = '';

    public ?int $pendingUnlinkPartnerId = null;

    public string $pendingUnlinkPartnerName = '';

    public string $unlinkReason = '';

    public function mount(LocalStore $store): void
    {
        Gate::authorize('managePartners', $store);
        $this->store = $store;
    }

    public function linkPartner(DeliveryPartnerService $service): void
    {
        $this->validate([
            'selectedPartnerId' => ['required', 'integer', 'exists:delivery_partners,id'],
        ]);

        $partner = DeliveryPartner::query()->findOrFail((int) $this->selectedPartnerId);

        try {
            $service->linkToStore(auth()->user(), $this->store, $partner);
            $this->selectedPartnerId = '';
            $this->dispatch('naati-toast', type: 'success', title: 'Partner Linked', message: "{$partner->partner_code} linked to {$this->store->name}.");
        } catch (ValidationException $e) {
            $this->addError('selectedPartnerId', collect($e->errors())->flatten()->first() ?? 'Cannot link partner.');
        }
    }

    public function prepareUnlink(int $partnerId): void
    {
        Gate::authorize('managePartners', $this->store);
        $partner = DeliveryPartner::query()->with('user')->findOrFail($partnerId);

        $this->pendingUnlinkPartnerId = $partner->id;
        $this->pendingUnlinkPartnerName = "{$partner->user->name} ({$partner->partner_code})";
        $this->unlinkReason = '';
        $this->dispatch('open-modal', name: 'unlink-partner-modal');
    }

    public function confirmUnlink(DeliveryPartnerService $service): void
    {
        if (! $this->pendingUnlinkPartnerId) {
            return;
        }

        $partner = DeliveryPartner::query()->findOrFail($this->pendingUnlinkPartnerId);

        try {
            $service->unlinkFromStore(auth()->user(), $this->store, $partner, trim($this->unlinkReason) ?: null);
            $this->dispatch('naati-toast', type: 'warning', title: 'Partner Unlinked', message: "{$partner->partner_code} unlinked from {$this->store->name}. Historical records preserved.");
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Unlink Failed', message: collect($e->errors())->flatten()->first() ?? 'Unable to unlink.');
        }

        $this->pendingUnlinkPartnerId = null;
        $this->dispatch('close-modal', name: 'unlink-partner-modal');
    }

    public function render(): View
    {
        $store = $this->store->fresh(['serviceAreas:id,pincode']);
        $storeAreaIds = $store->serviceAreas->pluck('id')->all();

        $activeLinks = $store->activePartnerLinks()
            ->with(['deliveryPartner.user', 'deliveryPartner.serviceAreas'])
            ->orderByDesc('linked_at')
            ->get();

        $historicalLinks = $store->partnerLinks()
            ->where('is_active', false)
            ->with(['deliveryPartner.user', 'unlinkedByUser:id,name'])
            ->orderByDesc('unlinked_at')
            ->limit(15)
            ->get();

        // Only active, unlinked partners with active user accounts can be selected
        $eligiblePartners = DeliveryPartner::query()
            ->with('user:id,name,mobile_number,account_status')
            ->where('is_active', true)
            ->whereHas('user', static fn ($q) => $q->where('account_status', AccountStatus::Active->value))
            ->whereDoesntHave('activeStoreLink')
            ->orderBy('partner_code')
            ->get()
            ->mapWithKeys(static fn (DeliveryPartner $p): array => [
                (string) $p->id => "{$p->partner_code} — {$p->user->name} ({$p->vehicle_type?->label()})",
            ])
            ->all();

        return view('livewire.admin.local-stores.partners', [
            'store' => $store,
            'storeAreaIds' => $storeAreaIds,
            'activeLinks' => $activeLinks,
            'historicalLinks' => $historicalLinks,
            'eligiblePartnerOptions' => $eligiblePartners,
        ])->layout('layouts.admin', [
            'title' => "Partners — {$store->name}",
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Local Stores', 'url' => route('admin.local-stores.index')],
                ['label' => $store->store_code, 'url' => route('admin.local-stores.show', $store)],
                ['label' => 'Delivery Partners'],
            ],
        ]);
    }
}
