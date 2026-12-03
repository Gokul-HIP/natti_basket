<?php

namespace App\Livewire\Admin\PartnerWorkspace;

use App\Models\DeliveryPartner;
use App\Services\PartnerMediaService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Profile extends Component
{
    public ?DeliveryPartner $partner = null;

    public function mount(): void
    {
        $partner = auth()->user()?->deliveryPartnerProfile;

        if ($partner !== null) {
            Gate::authorize('accessWorkspace', $partner);
        } else {
            Gate::authorize('viewWorkspace', DeliveryPartner::class);
        }

        $this->partner = $partner;
    }

    public function render(PartnerMediaService $media): View
    {
        $partner = $this->partner?->fresh([
            'user',
            'activeStoreLink.localStore',
            'serviceAreas.area.city',
        ]);

        return view('livewire.admin.partner-workspace.profile', [
            'partner' => $partner,
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => 'My Partner Profile',
            'breadcrumbs' => [
                ['label' => 'Partner Workspace', 'url' => route('admin.partner.dashboard')],
                ['label' => 'Profile'],
            ],
        ]);
    }
}
