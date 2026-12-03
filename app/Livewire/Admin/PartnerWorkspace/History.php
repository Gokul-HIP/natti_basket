<?php

namespace App\Livewire\Admin\PartnerWorkspace;

use App\Models\DeliveryPartner;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class History extends Component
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

    public function render(): View
    {
        $partner = $this->partner?->fresh([
            'user',
            'storeLinks.localStore',
        ]);

        return view('livewire.admin.partner-workspace.history', [
            'partner' => $partner,
        ])->layout('layouts.admin', [
            'title' => 'Partner History',
            'breadcrumbs' => [
                ['label' => 'Partner Workspace', 'url' => route('admin.partner.dashboard')],
                ['label' => 'History'],
            ],
        ]);
    }
}
