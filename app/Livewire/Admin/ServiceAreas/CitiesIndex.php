<?php

namespace App\Livewire\Admin\ServiceAreas;

use App\Models\City;
use App\Services\CityService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class CitiesIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public ?int $editingCityId = null;

    public string $name = '';

    public bool $is_active = true;

    public ?int $pendingDeactivateId = null;

    public string $pendingDeactivateName = '';

    public int $affectedAreasCount = 0;

    public int $affectedServiceAreasCount = 0;

    public int $affectedAddressesCount = 0;

    public string $deactivateReason = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', City::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        Gate::authorize('create', City::class);

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'city-form-modal');
    }

    public function openEditModal(int $cityId): void
    {
        $city = City::findOrFail($cityId);
        Gate::authorize('update', $city);

        $this->resetValidation();
        $this->editingCityId = $city->id;
        $this->name = $city->name;
        $this->is_active = $city->is_active;

        $this->dispatch('open-modal', name: 'city-form-modal');
    }

    public function save(CityService $service): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        if ($this->editingCityId) {
            $city = City::findOrFail($this->editingCityId);
            $service->update(auth()->user(), $city, $validated['name']);
            $message = 'City updated successfully.';
        } else {
            $service->create(auth()->user(), $validated['name'], (bool) $validated['is_active']);
            $message = 'City created successfully.';
        }

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('close-modal', name: 'city-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'City Saved', message: $message);
    }

    public function activateCity(int $cityId, CityService $service): void
    {
        $city = City::findOrFail($cityId);
        $service->activate(auth()->user(), $city);

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'City Activated',
            message: "{$city->name} is now active.",
        );
    }

    public function prepareDeactivate(int $cityId, CityService $service): void
    {
        $city = City::findOrFail($cityId);
        Gate::authorize('deactivate', $city);

        $impact = $service->deactivationImpact($city);

        $this->pendingDeactivateId = $city->id;
        $this->pendingDeactivateName = $city->name;
        $this->affectedAreasCount = $impact['affected_areas_count'];
        $this->affectedServiceAreasCount = $impact['affected_service_areas_count'];
        $this->affectedAddressesCount = $impact['affected_customer_addresses_count'];
        $this->deactivateReason = '';

        $this->dispatch('open-modal', name: 'confirm-city-deactivation');
    }

    public function confirmDeactivate(CityService $service): void
    {
        if (! $this->pendingDeactivateId) {
            return;
        }

        $city = City::findOrFail($this->pendingDeactivateId);
        $service->deactivate(auth()->user(), $city, $this->deactivateReason);

        $this->reset(['pendingDeactivateId', 'pendingDeactivateName', 'affectedAreasCount', 'affectedServiceAreasCount', 'affectedAddressesCount', 'deactivateReason']);
        $this->dispatch('close-modal', name: 'confirm-city-deactivation');
        $this->dispatch('naati-toast',
            type: 'warning',
            title: 'City Deactivated',
            message: "{$city->name} and its downstream service areas are no longer serviceable.",
        );
    }

    public function render(): View
    {
        $cities = City::query()
            ->withCount(['areas', 'serviceAreas'])
            ->when(trim($this->search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.admin.service-areas.cities-index', [
            'cities' => $cities,
        ])->layout('layouts.admin', [
            'title' => 'Cities — Service Areas',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Service Areas', 'url' => route('admin.service-areas.index')],
                ['label' => 'Cities'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->editingCityId = null;
        $this->name = '';
        $this->is_active = true;
    }
}
