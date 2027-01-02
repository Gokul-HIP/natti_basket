<?php

namespace App\Livewire\Admin\Deliveries;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $deliveryStatus = '';

    public string $dateFilter = 'all';

    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Order::class);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingDeliveryStatus(): void
    {
        $this->resetPage();
    }

    public function updatingDateFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $user = auth()->user();
        $isDeliveryPartner = $user !== null
            && $user->hasRole(AdminRole::DeliveryPartner->value)
            && ! $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::DeliveryManager->value]);

        $today = Carbon::now('Asia/Kolkata')->toDateString();

        $query = Order::query()
            ->with(['customerProfile.user', 'assignedStore', 'assignedDeliveryPartner.user', 'serviceArea.area'])
            ->withCount('items');

        if ($isDeliveryPartner) {
            $query->where('assigned_delivery_partner_id', $user->deliveryPartnerProfile?->id ?? 0);
            $query->orderByRaw(
                "CASE WHEN delivery_status != ? AND scheduled_delivery_date >= ? THEN 0 ELSE 1 END ASC",
                [OrderDeliveryStatus::Delivered->value, $today],
            )->orderBy('scheduled_delivery_date')->orderByDesc('id');
        } elseif (
            $user !== null
            && $user->hasRole(AdminRole::LocalStoreManager->value)
            && ! $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::DeliveryManager->value])
        ) {
            $query->where('assigned_store_id', $user->staffProfile?->assigned_store_id ?? 0)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        if ($this->deliveryStatus !== '') {
            $query->where('delivery_status', $this->deliveryStatus);
        }

        if ($this->dateFilter === 'today') {
            $query->whereDate('scheduled_delivery_date', $today);
        } elseif ($this->dateFilter === 'tomorrow') {
            $query->whereDate('scheduled_delivery_date', Carbon::now('Asia/Kolkata')->addDay()->toDateString());
        }

        if ($this->search !== '') {
            $term = '%'.addcslashes(trim($this->search), '\\%_').'%';
            $query->where('order_code', 'like', $term);
        }

        return view('livewire.admin.deliveries.index', [
            'orders' => $query->paginate(15),
            'deliveryStatuses' => OrderDeliveryStatus::options(),
            'isDeliveryPartner' => $isDeliveryPartner,
        ])->layout('layouts.admin', [
            'title' => 'Delivery Management',
            'breadcrumbs' => [
                ['label' => 'Delivery Management'],
            ],
        ]);
    }
}
