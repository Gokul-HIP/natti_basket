<?php

namespace App\Livewire\Admin\ServiceAreas;

use App\Models\Area;
use App\Models\City;
use App\Models\ServiceArea;
use App\Services\ServiceAreaService;
use App\Support\ServiceabilityQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $cityFilter = '';

    public string $areaFilter = '';

    public string $statusFilter = '';

    public string $serviceableFilter = '';

    public ?int $editingServiceAreaId = null;

    public ?int $selectedCityId = null;

    public ?int $area_id = null;

    public string $pincode = '';

    public string $charge_rupees = '';

    public string $daily_capacity = '';

    public bool $is_active = true;

    public ?int $pendingDeactivateId = null;

    public string $pendingDeactivateLabel = '';

    public int $affectedAddressesCount = 0;

    public string $deactivateReason = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', ServiceArea::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCityFilter(): void
    {
        $this->areaFilter = '';
        $this->resetPage();
    }

    public function updatedAreaFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedServiceableFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSelectedCityId(): void
    {
        $this->area_id = null;
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'cityFilter', 'areaFilter', 'statusFilter', 'serviceableFilter']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        Gate::authorize('create', ServiceArea::class);

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'service-area-form-modal');
    }

    public function openEditModal(int $serviceAreaId): void
    {
        $serviceArea = ServiceArea::with('area.city')->findOrFail($serviceAreaId);
        Gate::authorize('update', $serviceArea);

        $this->resetValidation();
        $this->editingServiceAreaId = $serviceArea->id;
        $this->selectedCityId = $serviceArea->area?->city_id;
        $this->area_id = $serviceArea->area_id;
        $this->pincode = $serviceArea->pincode;
        $this->charge_rupees = $serviceArea->delivery_charge_paise !== null
            ? number_format($serviceArea->delivery_charge_paise / 100, 2, '.', '')
            : '';
        $this->daily_capacity = $serviceArea->daily_capacity !== null
            ? (string) $serviceArea->daily_capacity
            : '';
        $this->is_active = $serviceArea->is_active;

        $this->dispatch('open-modal', name: 'service-area-form-modal');
    }

    public function save(ServiceAreaService $service): void
    {
        $validated = $this->validate([
            'selectedCityId' => ['required', 'integer', 'exists:cities,id'],
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'pincode' => ['required', 'string', 'regex:'.ServiceabilityQuery::PINCODE_REGEX],
            'charge_rupees' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'daily_capacity' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ], [
            'pincode.regex' => 'Pincode must be a 6-digit string not starting with 0.',
            'charge_rupees.regex' => 'Delivery charge must be a non-negative amount with up to 2 decimals.',
            'daily_capacity.min' => 'Daily capacity cannot be zero. Leave blank for unlimited capacity or enter at least 1.',
        ]);

        $area = Area::where('city_id', (int) $validated['selectedCityId'])->findOrFail((int) $validated['area_id']);

        $chargePaise = ($validated['charge_rupees'] !== null && $validated['charge_rupees'] !== '')
            ? (int) round((float) $validated['charge_rupees'] * 100)
            : null;

        $capacity = ($validated['daily_capacity'] !== null && $validated['daily_capacity'] !== '')
            ? (int) $validated['daily_capacity']
            : null;

        $payload = [
            'pincode' => trim($validated['pincode']),
            'delivery_charge_paise' => $chargePaise,
            'daily_capacity' => $capacity,
            'is_active' => (bool) $validated['is_active'],
        ];

        if ($this->editingServiceAreaId) {
            $serviceArea = ServiceArea::findOrFail($this->editingServiceAreaId);
            $service->update(auth()->user(), $serviceArea, $area, $payload);
            $message = 'Service area updated successfully.';
        } else {
            $service->create(auth()->user(), $area, $payload);
            $message = 'Service area added successfully.';
        }

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('close-modal', name: 'service-area-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Service Area Saved', message: $message);
    }

    public function activateServiceArea(int $serviceAreaId, ServiceAreaService $service): void
    {
        $serviceArea = ServiceArea::with('area.city')->findOrFail($serviceAreaId);
        $service->activate(auth()->user(), $serviceArea);

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Service Area Activated',
            message: "Pincode {$serviceArea->pincode} ({$serviceArea->area?->name}) activated.",
        );
    }

    public function prepareDeactivate(int $serviceAreaId, ServiceAreaService $service): void
    {
        $serviceArea = ServiceArea::with('area.city')->findOrFail($serviceAreaId);
        Gate::authorize('deactivate', $serviceArea);

        $impact = $service->deactivationImpact($serviceArea);

        $this->pendingDeactivateId = $serviceArea->id;
        $this->pendingDeactivateLabel = "{$serviceArea->area?->city?->name} — {$serviceArea->area?->name} ({$serviceArea->pincode})";
        $this->affectedAddressesCount = $impact['affected_customer_addresses_count'];
        $this->deactivateReason = '';

        $this->dispatch('open-modal', name: 'confirm-service-area-deactivation');
    }

    public function confirmDeactivate(ServiceAreaService $service): void
    {
        if (! $this->pendingDeactivateId) {
            return;
        }

        $serviceArea = ServiceArea::with('area.city')->findOrFail($this->pendingDeactivateId);
        $service->deactivate(auth()->user(), $serviceArea, $this->deactivateReason);

        $this->reset(['pendingDeactivateId', 'pendingDeactivateLabel', 'affectedAddressesCount', 'deactivateReason']);
        $this->dispatch('close-modal', name: 'confirm-service-area-deactivation');
        $this->dispatch('naati-toast',
            type: 'warning',
            title: 'Service Area Deactivated',
            message: "Pincode {$serviceArea->pincode} ({$serviceArea->area?->name}) is now inactive.",
        );
    }

    public function render(): View
    {
        $serviceAreas = ServiceArea::query()
            ->with('area.city')
            ->when(trim($this->search) !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(function ($sub) use ($term): void {
                    $sub->where('service_areas.pincode', 'like', $term)
                        ->orWhereHas('area', function ($areaQ) use ($term): void {
                            $areaQ->where('areas.name', 'like', $term)
                                ->orWhere('areas.name_kn', 'like', $term)
                                ->orWhereHas('city', fn ($c) => $c->where('cities.name', 'like', $term));
                        });
                });
            })
            ->when($this->cityFilter !== '', fn ($q) => $q->whereHas('area', fn ($a) => $a->where('city_id', (int) $this->cityFilter)))
            ->when($this->areaFilter !== '', fn ($q) => $q->where('area_id', (int) $this->areaFilter))
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($this->serviceableFilter === 'yes', fn ($q) => ServiceabilityQuery::applyServiceableFilter($q))
            ->when($this->serviceableFilter === 'no', function ($q): void {
                $q->where(function ($sub): void {
                    $sub->where('service_areas.is_active', false)
                        ->orWhereHas('area', function ($areaQ): void {
                            $areaQ->where('areas.is_active', false)
                                ->orWhereHas('city', fn ($c) => $c->where('cities.is_active', false));
                        });
                });
            })
            ->latest('id')
            ->paginate(15);

        $cityOptions = City::query()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (City $c): array => [$c->id => $c->is_active ? $c->name : "{$c->name} (Inactive)"])
            ->all();

        $filterAreaOptions = Area::query()
            ->when($this->cityFilter !== '', fn ($q) => $q->where('city_id', (int) $this->cityFilter))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $modalAreaOptions = $this->selectedCityId
            ? Area::query()
                ->where('city_id', $this->selectedCityId)
                ->orderBy('name')
                ->get()
                ->mapWithKeys(fn (Area $a): array => [$a->id => $a->is_active ? $a->name : "{$a->name} (Inactive)"])
                ->all()
            : [];

        $stats = [
            'total' => ServiceArea::count(),
            'serviceable' => ServiceabilityQuery::applyServiceableFilter(ServiceArea::query())->count(),
            'cities_active' => City::where('is_active', true)->count(),
            'areas_active' => Area::where('is_active', true)->count(),
        ];

        return view('livewire.admin.service-areas.index', [
            'serviceAreas' => $serviceAreas,
            'cityOptions' => $cityOptions,
            'filterAreaOptions' => $filterAreaOptions,
            'modalAreaOptions' => $modalAreaOptions,
            'stats' => $stats,
        ])->layout('layouts.admin', [
            'title' => 'Service Areas & Pincodes',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Service Areas'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->editingServiceAreaId = null;
        $this->selectedCityId = null;
        $this->area_id = null;
        $this->pincode = '';
        $this->charge_rupees = '';
        $this->daily_capacity = '';
        $this->is_active = true;
    }
}
