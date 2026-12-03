<?php

namespace App\Livewire\Admin\PartnerWorkspace;

use App\Enums\PartnerAvailabilityStatus;
use App\Models\DeliveryPartner;
use App\Services\DeliveryPartnerService;
use App\Services\PartnerMediaService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Dashboard extends Component
{
    public ?DeliveryPartner $partner = null;

    public string $availability_status = 'unavailable';

    public function mount(): void
    {
        $partner = auth()->user()?->deliveryPartnerProfile;

        if ($partner !== null) {
            Gate::authorize('accessWorkspace', $partner);
        } else {
            Gate::authorize('viewWorkspace', DeliveryPartner::class);
        }

        $this->partner = $partner;
        $this->availability_status = $partner?->availability_status?->value ?? PartnerAvailabilityStatus::Unavailable->value;
    }

    public function updateAvailability(DeliveryPartnerService $service): void
    {
        abort_if($this->partner === null, 403);

        try {
            $this->partner = $service->updateAvailability(auth()->user(), $this->partner, $this->availability_status);
            $this->dispatch('naati-toast', type: 'success', title: 'Availability Updated', message: "Status set to {$this->partner->availability_status?->label()}.");
        } catch (ValidationException $e) {
            $this->addError('availability_status', collect($e->errors())->flatten()->first() ?? 'Cannot update availability.');
        }
    }

    public function render(PartnerMediaService $media): View
    {
        $partner = $this->partner?->fresh([
            'user',
            'activeStoreLink.localStore',
            'serviceAreas.area.city',
        ]);

        return view('livewire.admin.partner-workspace.dashboard', [
            'partner' => $partner,
            'availabilityOptions' => PartnerAvailabilityStatus::options(),
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => 'Partner Workspace',
            'breadcrumbs' => [
                ['label' => 'Partner Workspace'],
                ['label' => 'Dashboard'],
            ],
        ]);
    }
}
