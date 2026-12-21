<?php

namespace App\Livewire\Admin\DeliveryPartners;

use App\Enums\PartnerAvailabilityStatus;
use App\Enums\VehicleType;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\ServiceArea;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\DeliveryPartnerService;
use App\Services\PartnerMediaService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $storeFilter = '';

    public string $serviceAreaFilter = '';

    public string $vehicleFilter = '';

    public string $availabilityFilter = '';

    public string $statusFilter = 'all';

    public function mount(): void
    {
        Gate::authorize('viewAny', DeliveryPartner::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStoreFilter(): void
    {
        $this->resetPage();
    }

    public function updatedServiceAreaFilter(): void
    {
        $this->resetPage();
    }

    public function updatedVehicleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedAvailabilityFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->storeFilter = '';
        $this->serviceAreaFilter = '';
        $this->vehicleFilter = '';
        $this->availabilityFilter = '';
        $this->statusFilter = 'all';
        $this->resetPage();
    }

    public function toggleStatus(int $partnerId, DeliveryPartnerService $service): void
    {
        $partner = DeliveryPartner::query()->findOrFail($partnerId);
        $updated = $service->toggleStatus(auth()->user(), $partner);
        $label = $updated->is_active ? 'activated' : 'deactivated';

        $this->dispatch('naati-toast', type: $updated->is_active ? 'success' : 'warning', title: 'Partner Status Updated', message: "{$updated->partner_code} {$label} (global user account unchanged).");
    }

    public function render(PartnerMediaService $media): View
    {
        $actor = auth()->user();

        $partners = DeliveryPartner::query()
            ->accessibleTo($actor)
            ->with(['user:id,name,email,mobile_number,account_status', 'activeStoreLink.localStore:id,name,store_code', 'serviceAreas:id,pincode'])
            ->when($this->statusFilter === 'active', static fn (Builder $q): Builder => $q->where('delivery_partners.is_active', true))
            ->when($this->statusFilter === 'inactive', static fn (Builder $q): Builder => $q->where('delivery_partners.is_active', false))
            ->when($this->vehicleFilter !== '', fn (Builder $q): Builder => $q->where('delivery_partners.vehicle_type', $this->vehicleFilter))
            ->when($this->availabilityFilter !== '', fn (Builder $q): Builder => $q->where('delivery_partners.availability_status', $this->availabilityFilter))
            ->when($this->storeFilter !== '', function (Builder $q): void {
                if ($this->storeFilter === 'independent') {
                    $q->whereDoesntHave('activeStoreLink');
                } else {
                    $storeId = (int) $this->storeFilter;
                    $q->whereHas('activeStoreLink', static fn (Builder $sub): Builder => $sub->where('local_store_id', $storeId));
                }
            })
            ->when($this->serviceAreaFilter !== '', function (Builder $q): void {
                $saId = (int) $this->serviceAreaFilter;
                $q->whereHas('serviceAreas', static fn (Builder $sub): Builder => $sub->where('service_areas.id', $saId));
            })
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%'.trim($this->search).'%';
                $mobilePattern = app(MobileNumberNormalizer::class)->searchPattern($this->search);
                $q->where(static function (Builder $sub) use ($term, $mobilePattern): void {
                    $sub->where('delivery_partners.partner_code', 'like', $term)
                        ->orWhere('delivery_partners.vehicle_registration_number', 'like', $term)
                        ->orWhereHas('user', static function (Builder $u) use ($term, $mobilePattern): void {
                            $u->where('users.name', 'like', $term)
                                ->orWhere('users.mobile_number', 'like', $term)
                                ->when($mobilePattern !== null, static fn (Builder $mobile) => $mobile->orWhere('users.mobile_number', 'like', $mobilePattern))
                                ->orWhere('users.email', 'like', $term);
                        });
                });
            })
            ->orderByDesc('delivery_partners.id')
            ->paginate(10);

        $storeOptions = ['independent' => 'Independent (No Store)'];
        foreach (LocalStore::query()->accessibleTo($actor)->orderBy('name')->get() as $st) {
            $storeOptions[(string) $st->id] = "{$st->name} ({$st->store_code})";
        }

        $serviceAreaOptions = ServiceArea::query()
            ->with('area:id,name')
            ->orderBy('pincode')
            ->get()
            ->mapWithKeys(static fn (ServiceArea $sa): array => [(string) $sa->id => "{$sa->pincode} — {$sa->area?->name}"])
            ->all();

        $baseQuery = DeliveryPartner::query()->accessibleTo($actor);
        $totalPartners = (clone $baseQuery)->count();
        $activePartners = (clone $baseQuery)->where('is_active', true)->count();
        $availablePartners = (clone $baseQuery)->where('is_active', true)->where('availability_status', PartnerAvailabilityStatus::Available->value)->count();
        $independentAuto = (clone $baseQuery)->where('auto_assign_enabled', true)->whereDoesntHave('activeStoreLink')->count();

        return view('livewire.admin.delivery-partners.index', [
            'partners' => $partners,
            'storeOptions' => $storeOptions,
            'serviceAreaOptions' => $serviceAreaOptions,
            'vehicleOptions' => VehicleType::options(),
            'availabilityOptions' => PartnerAvailabilityStatus::options(),
            'stats' => [
                'total' => $totalPartners,
                'active' => $activePartners,
                'available' => $availablePartners,
                'independent_auto' => $independentAuto,
            ],
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => 'Delivery Partners',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Delivery Partners'],
            ],
        ]);
    }
}
