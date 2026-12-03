<?php

namespace App\Livewire\Admin\LocalStores;

use App\Models\City;
use App\Models\LocalStore;
use App\Models\ServiceArea;
use App\Services\LocalStoreService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $cityFilter = '';

    public string $serviceAreaFilter = '';

    public string $statusFilter = 'all';

    public function mount(): void
    {
        Gate::authorize('viewAny', LocalStore::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCityFilter(): void
    {
        $this->resetPage();
    }

    public function updatedServiceAreaFilter(): void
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
        $this->cityFilter = '';
        $this->serviceAreaFilter = '';
        $this->statusFilter = 'all';
        $this->resetPage();
    }

    public function toggleStatus(int $storeId, LocalStoreService $service): void
    {
        $store = LocalStore::query()->findOrFail($storeId);
        $updated = $service->toggleStatus(auth()->user(), $store);
        $state = $updated->is_active ? 'activated' : 'deactivated';

        $this->dispatch('naati-toast', type: $updated->is_active ? 'success' : 'warning', title: 'Store Status Updated', message: "{$updated->name} {$state}.");
    }

    public function render(): View
    {
        $actor = auth()->user();

        $stores = LocalStore::query()
            ->accessibleTo($actor)
            ->with(['city:id,name', 'area:id,name', 'serviceAreas:id,pincode'])
            ->withCount(['activeDeliveryPartners', 'staffProfiles'])
            ->when($this->statusFilter === 'active', static fn (Builder $q): Builder => $q->where('local_stores.is_active', true))
            ->when($this->statusFilter === 'inactive', static fn (Builder $q): Builder => $q->where('local_stores.is_active', false))
            ->when($this->cityFilter !== '', fn (Builder $q): Builder => $q->where('local_stores.city_id', (int) $this->cityFilter))
            ->when($this->serviceAreaFilter !== '', function (Builder $q): void {
                $saId = (int) $this->serviceAreaFilter;
                $q->whereHas('serviceAreas', static fn (Builder $sub): Builder => $sub->where('service_areas.id', $saId));
            })
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(static function (Builder $sub) use ($term): void {
                    $sub->where('local_stores.name', 'like', $term)
                        ->orWhere('local_stores.store_code', 'like', $term)
                        ->orWhere('local_stores.contact_person', 'like', $term)
                        ->orWhere('local_stores.mobile_number', 'like', $term);
                });
            })
            ->orderByDesc('local_stores.id')
            ->paginate(10);

        $cityOptions = City::query()->orderBy('name')->pluck('name', 'id')->all();
        $serviceAreaOptions = ServiceArea::query()
            ->with('area:id,name')
            ->orderBy('pincode')
            ->get()
            ->mapWithKeys(static fn (ServiceArea $sa): array => [(string) $sa->id => "{$sa->pincode} — {$sa->area?->name}"])
            ->all();

        $baseQuery = LocalStore::query()->accessibleTo($actor);
        $totalStores = (clone $baseQuery)->count();
        $activeStores = (clone $baseQuery)->where('is_active', true)->count();
        $autoAssignStores = (clone $baseQuery)->where('auto_assign_enabled', true)->count();

        return view('livewire.admin.local-stores.index', [
            'stores' => $stores,
            'cityOptions' => $cityOptions,
            'serviceAreaOptions' => $serviceAreaOptions,
            'stats' => [
                'total' => $totalStores,
                'active' => $activeStores,
                'inactive' => $totalStores - $activeStores,
                'auto_assign' => $autoAssignStores,
            ],
        ])->layout('layouts.admin', [
            'title' => 'Local Stores',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Local Stores'],
            ],
        ]);
    }
}
