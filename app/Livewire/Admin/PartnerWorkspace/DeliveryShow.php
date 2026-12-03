<?php

namespace App\Livewire\Admin\PartnerWorkspace;

use App\Models\DeliveryPartner;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class DeliveryShow extends Component
{
    public ?DeliveryPartner $partner = null;

    public string $delivery;

    public function mount(string $delivery): void
    {
        $partner = auth()->user()?->deliveryPartnerProfile;

        if ($partner !== null) {
            Gate::authorize('accessWorkspace', $partner);
        } else {
            Gate::authorize('viewWorkspace', DeliveryPartner::class);
        }

        $this->partner = $partner;
        $this->delivery = $delivery;
    }

    public function render(): View
    {
        return view('livewire.admin.partner-workspace.delivery-show', [
            'partner' => $this->partner?->fresh(['user']),
            'deliveryReference' => $this->delivery,
        ])->layout('layouts.admin', [
            'title' => 'Delivery Details',
            'breadcrumbs' => [
                ['label' => 'Partner Workspace', 'url' => route('admin.partner.dashboard')],
                ['label' => 'Deliveries', 'url' => route('admin.partner.deliveries')],
                ['label' => 'Details'],
            ],
        ]);
    }
}
