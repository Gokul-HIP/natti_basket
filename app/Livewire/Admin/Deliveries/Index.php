<?php

namespace App\Livewire\Admin\Deliveries;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $deliveryStatus = '';

    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Order::class);
    }

    public function render(): View
    {
        $user = auth()->user();
        $query = Order::query()
            ->with(['customerProfile.user', 'assignedStore', 'assignedDeliveryPartner.user', 'serviceArea.area'])
            ->orderByDesc('id');

        if (
            $user !== null
            && $user->hasRole(AdminRole::DeliveryPartner->value)
            && ! $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::DeliveryManager->value])
        ) {
            $query->where('assigned_delivery_partner_id', $user->deliveryPartnerProfile?->id ?? 0);
        } elseif (
            $user !== null
            && $user->hasRole(AdminRole::LocalStoreManager->value)
            && ! $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::DeliveryManager->value])
        ) {
            $query->where('assigned_store_id', $user->staffProfile?->assigned_store_id ?? 0);
        }

        if ($this->deliveryStatus !== '') {
            $query->where('delivery_status', $this->deliveryStatus);
        }

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where('order_code', 'like', $term);
        }

        return view('livewire.admin.deliveries.index', [
            'orders' => $query->paginate(15),
            'deliveryStatuses' => OrderDeliveryStatus::options(),
            'isDeliveryPartner' => $user !== null && $user->hasRole(AdminRole::DeliveryPartner->value)
                && ! $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::DeliveryManager->value]),
        ])->layout('layouts.admin', [
            'title' => 'Delivery Management',
            'breadcrumbs' => [
                ['label' => 'Delivery Management'],
            ],
        ]);
    }
}
