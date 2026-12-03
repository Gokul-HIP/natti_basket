<?php

namespace App\Livewire\Admin\LocalStores;

use App\Models\LocalStore;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Orders extends Component
{
    public LocalStore $store;

    public function mount(LocalStore $store): void
    {
        Gate::authorize('viewOrdersWorkspace', $store);
        $this->store = $store;
    }

    public function render(): View
    {
        $store = $this->store->fresh([
            'city',
            'area',
            'serviceAreas',
            'activePartnerLinks.deliveryPartner.user',
            'activePartnerLinks.deliveryPartner.serviceAreas',
        ]);

        return view('livewire.admin.local-stores.orders', [
            'store' => $store,
        ])->layout('layouts.admin', [
            'title' => "Orders Workspace — {$store->name}",
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Local Stores', 'url' => route('admin.local-stores.index')],
                ['label' => $store->store_code, 'url' => route('admin.local-stores.show', $store)],
                ['label' => 'Orders Workspace'],
            ],
        ]);
    }
}
