<?php

namespace App\Livewire\Admin\LocalStores;

use App\Enums\StorePartnerAssignmentMode;
use App\Models\AdminAuditLog;
use App\Models\LocalStore;
use App\Services\LocalStoreService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Show extends Component
{
    public LocalStore $store;

    public bool $auto_assign_enabled = false;

    public string $partner_assignment_mode = 'manual';

    public function mount(LocalStore $store): void
    {
        Gate::authorize('view', $store);

        $this->store = $store;
        $this->auto_assign_enabled = $store->auto_assign_enabled;
        $this->partner_assignment_mode = $store->partner_assignment_mode?->value ?? StorePartnerAssignmentMode::Manual->value;
    }

    public function toggleStatus(LocalStoreService $service): void
    {
        $this->store = $service->toggleStatus(auth()->user(), $this->store);
        $state = $this->store->is_active ? 'activated' : 'deactivated';

        $this->dispatch('naati-toast', type: $this->store->is_active ? 'success' : 'warning', title: 'Store Status Updated', message: "{$this->store->name} {$state}.");
    }

    public function saveAssignmentSettings(LocalStoreService $service): void
    {
        $this->store = $service->updateAssignmentSettings(
            auth()->user(),
            $this->store,
            $this->auto_assign_enabled,
            $this->partner_assignment_mode,
        );

        $this->dispatch('naati-toast', type: 'success', title: 'Assignment Settings Saved', message: 'Store auto-assignment & partner selection mode updated.');
    }

    public function render(): View
    {
        $store = $this->store->fresh([
            'city',
            'area',
            'serviceAreas.area.city',
            'activePartnerLinks.deliveryPartner.user',
            'activePartnerLinks.deliveryPartner.serviceAreas',
            'staffProfiles.user',
        ]);

        $auditLogs = AdminAuditLog::query()
            ->where('subject_type', LocalStore::class)
            ->where('subject_id', $store->id)
            ->with('actor:id,name')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        return view('livewire.admin.local-stores.show', [
            'store' => $store,
            'auditLogs' => $auditLogs,
            'modeOptions' => StorePartnerAssignmentMode::options(),
        ])->layout('layouts.admin', [
            'title' => $store->name,
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Local Stores', 'url' => route('admin.local-stores.index')],
                ['label' => $store->store_code],
            ],
        ]);
    }
}
