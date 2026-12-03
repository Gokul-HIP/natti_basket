<?php

namespace App\Livewire\Admin\DeliveryPartners;

use App\Enums\PartnerAvailabilityStatus;
use App\Models\AdminAuditLog;
use App\Models\DeliveryPartner;
use App\Services\DeliveryPartnerService;
use App\Services\PartnerMediaService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Show extends Component
{
    public DeliveryPartner $partner;

    public string $availability_status = 'unavailable';

    public bool $auto_assign_enabled = false;

    public function mount(DeliveryPartner $partner): void
    {
        Gate::authorize('view', $partner);
        $this->partner = $partner;
        $this->availability_status = $partner->availability_status?->value ?? PartnerAvailabilityStatus::Unavailable->value;
        $this->auto_assign_enabled = $partner->auto_assign_enabled;
    }

    public function toggleStatus(DeliveryPartnerService $service): void
    {
        $this->partner = $service->toggleStatus(auth()->user(), $this->partner);
        $this->availability_status = $this->partner->availability_status?->value ?? PartnerAvailabilityStatus::Unavailable->value;
        $state = $this->partner->is_active ? 'activated' : 'deactivated';

        $this->dispatch('naati-toast', type: $this->partner->is_active ? 'success' : 'warning', title: 'Partner Status Updated', message: "{$this->partner->partner_code} {$state} (global user account unchanged).");
    }

    public function updateAvailability(DeliveryPartnerService $service): void
    {
        try {
            $this->partner = $service->updateAvailability(auth()->user(), $this->partner, $this->availability_status);
            $this->dispatch('naati-toast', type: 'success', title: 'Availability Updated', message: "Status set to {$this->partner->availability_status?->label()}.");
        } catch (ValidationException $e) {
            $this->addError('availability_status', collect($e->errors())->flatten()->first() ?? 'Cannot update availability.');
        }
    }

    public function toggleAutoAssign(DeliveryPartnerService $service): void
    {
        $this->partner = $service->updateAssignmentSettings(auth()->user(), $this->partner, ! $this->partner->auto_assign_enabled);
        $this->auto_assign_enabled = $this->partner->auto_assign_enabled;

        $this->dispatch('naati-toast', type: 'success', title: 'Auto-Assign Updated', message: $this->auto_assign_enabled ? 'Independent auto-assignment enabled.' : 'Independent auto-assignment disabled.');
    }

    public function render(PartnerMediaService $media): View
    {
        $partner = $this->partner->fresh([
            'user',
            'serviceAreas.area.city',
            'activeStoreLink.localStore',
            'storeLinks.localStore',
        ]);

        $auditLogs = AdminAuditLog::query()
            ->where('subject_type', DeliveryPartner::class)
            ->where('subject_id', $partner->id)
            ->with('actor:id,name')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        return view('livewire.admin.delivery-partners.show', [
            'partner' => $partner,
            'auditLogs' => $auditLogs,
            'availabilityOptions' => PartnerAvailabilityStatus::options(),
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => $partner->user->name,
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Delivery Partners', 'url' => route('admin.delivery-partners.index')],
                ['label' => $partner->partner_code],
            ],
        ]);
    }
}
