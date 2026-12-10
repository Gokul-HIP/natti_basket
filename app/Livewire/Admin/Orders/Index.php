<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\SystemSettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $orderStatus = '';

    public string $paymentStatus = '';

    public string $deliveryStatus = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Order::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedOrderStatus(): void
    {
        $this->resetPage();
    }

    public function updatedPaymentStatus(): void
    {
        $this->resetPage();
    }

    public function updatedDeliveryStatus(): void
    {
        $this->resetPage();
    }

    public function toggleAutoAssignStore(SystemSettingService $settings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);
        $next = ! $settings->isAutoAssignStoreEnabled();
        $settings->updateAutoAssignStore(auth()->user(), $next);
        $this->dispatch(
            'naati-toast',
            type: $next ? 'success' : 'info',
            title: 'Auto-Assignment Updated',
            message: $next ? 'Automatic store assignment enabled for future eligible orders.' : 'Automatic store assignment disabled.',
        );
    }

    public function toggleAutoAssignDeliveryPartner(SystemSettingService $settings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);
        $next = ! $settings->isAutoAssignDeliveryPartnerEnabled();
        $settings->updateAutoAssignDeliveryPartner(auth()->user(), $next);
        $this->dispatch(
            'naati-toast',
            type: $next ? 'success' : 'info',
            title: 'Auto-Assignment Updated',
            message: $next ? 'Automatic delivery partner assignment enabled for future eligible orders.' : 'Automatic delivery partner assignment disabled.',
        );
    }

    public function render(SystemSettingService $settings): View
    {
        $user = auth()->user();
        $query = Order::query()
            ->with(['customerProfile.user', 'assignedStore', 'assignedDeliveryPartner.user', 'serviceArea.area'])
            ->orderByDesc('id');

        if (
            $user !== null
            && $user->hasAnyRole([AdminRole::LocalStoreManager->value, AdminRole::PackingStaff->value])
            && ! $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::DeliveryManager->value, AdminRole::AccountsStaff->value])
        ) {
            $storeId = $user->staffProfile?->assigned_store_id ?? 0;
            $query->where('assigned_store_id', $storeId);
        }

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($q) use ($term): void {
                $q->where('order_code', 'like', $term)
                    ->orWhereHas('customerProfile.user', fn ($uq) => $uq->where('name', 'like', $term)->orWhere('mobile_number', 'like', $term));
            });
        }

        if ($this->orderStatus !== '') {
            $query->where('order_status', $this->orderStatus);
        }

        if ($this->paymentStatus !== '') {
            $query->where('payment_status', $this->paymentStatus);
        }

        if ($this->deliveryStatus !== '') {
            $query->where('delivery_status', $this->deliveryStatus);
        }

        $autoSettings = $settings->autoAssignmentSettings();

        return view('livewire.admin.orders.index', [
            'orders' => $query->paginate(15),
            'orderStatusOptions' => OrderStatus::options(),
            'paymentStatusOptions' => OrderPaymentStatus::options(),
            'deliveryStatusOptions' => OrderDeliveryStatus::options(),
            'autoAssignStoreEnabled' => $autoSettings['auto_assign_store_enabled'],
            'autoAssignDeliveryPartnerEnabled' => $autoSettings['auto_assign_delivery_partner_enabled'],
        ])->layout('layouts.admin', [
            'title' => 'Orders',
            'breadcrumbs' => [
                ['label' => 'Orders'],
            ],
        ]);
    }
}
