<?php

namespace App\Livewire\Admin\ServiceAreas;

use App\Models\Area;
use App\Models\City;
use App\Services\AreaService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class AreasIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $cityFilter = '';

    public string $statusFilter = '';

    public ?int $editingAreaId = null;

    public ?int $city_id = null;

    public string $name = '';

    public string $name_kn = '';

    public bool $is_active = true;

    public ?int $pendingDeactivateId = null;

    public string $pendingDeactivateLabel = '';

    public int $affectedServiceAreasCount = 0;

    public int $affectedAddressesCount = 0;

    public string $deactivateReason = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Area::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCityFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        Gate::authorize('create', Area::class);

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'area-form-modal');
    }

    public function openEditModal(int $areaId): void
    {
        $area = Area::findOrFail($areaId);
        Gate::authorize('update', $area);

        $this->resetValidation();
        $this->editingAreaId = $area->id;
        $this->city_id = $area->city_id;
        $this->name = $area->name;
        $this->name_kn = (string) ($area->name_kn ?? '');
        $this->is_active = $area->is_active;

        $this->dispatch('open-modal', name: 'area-form-modal');
    }

    public function save(AreaService $service): void
    {
        $validated = $this->validate([
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'name' => ['required', 'string', 'max:120'],
            'name_kn' => ['nullable', 'string', 'max:150'],
            'is_active' => ['boolean'],
        ]);

        $city = City::findOrFail((int) $validated['city_id']);

        if ($this->editingAreaId) {
            $area = Area::findOrFail($this->editingAreaId);
            $service->update(auth()->user(), $area, $city, $validated['name'], $validated['name_kn'] ?? null);
            $message = 'Area updated successfully.';
        } else {
            $service->create(auth()->user(), $city, $validated['name'], $validated['name_kn'] ?? null, (bool) $validated['is_active']);
            $message = 'Area created successfully.';
        }

        $this->resetForm();
        $this->resetValidation();
        $this->dispatch('close-modal', name: 'area-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Area Saved', message: $message);
    }

    public function activateArea(int $areaId, AreaService $service): void
    {
        $area = Area::with('city')->findOrFail($areaId);
        $service->activate(auth()->user(), $area);

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Area Activated',
            message: "{$area->name} is now active.",
        );
    }

    public function prepareDeactivate(int $areaId, AreaService $service): void
    {
        $area = Area::with('city')->findOrFail($areaId);
        Gate::authorize('deactivate', $area);

        $impact = $service->deactivationImpact($area);

        $this->pendingDeactivateId = $area->id;
        $this->pendingDeactivateLabel = "{$area->city?->name} — {$area->name}";
        $this->affectedServiceAreasCount = $impact['affected_service_areas_count'];
        $this->affectedAddressesCount = $impact['affected_customer_addresses_count'];
        $this->deactivateReason = '';

        $this->dispatch('open-modal', name: 'confirm-area-deactivation');
    }

    public function confirmDeactivate(AreaService $service): void
    {
        if (! $this->pendingDeactivateId) {
            return;
        }

        $area = Area::with('city')->findOrFail($this->pendingDeactivateId);
        $service->deactivate(auth()->user(), $area, $this->deactivateReason);

        $this->reset(['pendingDeactivateId', 'pendingDeactivateLabel', 'affectedServiceAreasCount', 'affectedAddressesCount', 'deactivateReason']);
        $this->dispatch('close-modal', name: 'confirm-area-deactivation');
        $this->dispatch('naati-toast',
            type: 'warning',
            title: 'Area Deactivated',
            message: "{$area->name} and its pincodes are no longer serviceable.",
        );
    }

    public function render(): View
    {
        $areas = Area::query()
            ->with('city')
            ->withCount('serviceAreas')
            ->when(trim($this->search) !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(function ($sub) use ($term): void {
                    $sub->where('areas.name', 'like', $term)
                        ->orWhere('areas.name_kn', 'like', $term)
                        ->orWhereHas('city', fn ($c) => $c->where('name', 'like', $term));
                });
            })
            ->when($this->cityFilter !== '', fn ($q) => $q->where('city_id', (int) $this->cityFilter))
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15);

        $cityOptions = City::query()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (City $c): array => [$c->id => $c->is_active ? $c->name : "{$c->name} (Inactive)"])
            ->all();

        return view('livewire.admin.service-areas.areas-index', [
            'areas' => $areas,
            'cityOptions' => $cityOptions,
        ])->layout('layouts.admin', [
            'title' => 'Areas — Service Areas',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Service Areas', 'url' => route('admin.service-areas.index')],
                ['label' => 'Areas'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->editingAreaId = null;
        $this->city_id = null;
        $this->name = '';
        $this->name_kn = '';
        $this->is_active = true;
    }
}
