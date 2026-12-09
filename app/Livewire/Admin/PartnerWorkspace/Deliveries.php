<?php

namespace App\Livewire\Admin\PartnerWorkspace;

use App\Models\DeliveryPartner;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Deliveries extends Component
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
        $orders = $this->partner !== null
            ? Order::query()
                ->with(['customerProfile.user', 'assignedStore', 'serviceArea.area'])
                ->where('assigned_delivery_partner_id', $this->partner->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get()
            : collect();

        return view('livewire.admin.partner-workspace.deliveries', [
            'partner' => $this->partner?->fresh(['user', 'activeStoreLink.localStore']),
            'orders' => $orders,
        ])->layout('layouts.admin', [
            'title' => 'Assigned Deliveries',
            'breadcrumbs' => [
                ['label' => 'Partner Workspace', 'url' => route('admin.partner.dashboard')],
                ['label' => 'Deliveries'],
            ],
        ]);
    }
}
