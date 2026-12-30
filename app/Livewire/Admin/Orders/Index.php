<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\AdminRole;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Auth\MobileNumberNormalizer;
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

    public string $orderType = '';

    /** @var array<string, mixed>|null */
    public ?array $inspectedStore = null;

    /** @var array<string, mixed>|null */
    public ?array $inspectedPartner = null;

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

    public function filterByOrderStatus(string $status = ''): void
    {
        $this->orderStatus = ($status !== '' && $this->orderStatus === $status) ? '' : $status;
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
            message: $next ? 'Automatic independent delivery partner assignment enabled for future eligible orders.' : 'Automatic independent delivery partner assignment disabled.',
        );
    }

    public function inspectStore(int $orderId): void
    {
        $this->inspectedPartner = null;
        $order = $this->authorizeAndLoadOrder($orderId);
        $store = $order->assignedStore;

        if ($store === null) {
            $this->inspectedStore = null;
            $this->dispatch('naati-toast', type: 'warning', title: 'Store Unavailable', message: 'No store is currently assigned to this order.');

            return;
        }

        $store->loadMissing(['city', 'area', 'staffProfiles.user.roles', 'serviceAreas.area']);

        $managers = $store->staffProfiles
            ->filter(fn ($sp): bool => $sp->user?->hasRole(AdminRole::LocalStoreManager->value) ?? false)
            ->map(fn ($sp): string => $sp->user->name)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $serviceAreas = $store->serviceAreas
            ->where('is_active', true)
            ->map(fn ($sa): string => trim(($sa->area?->name ? $sa->area->name.' — ' : '').$sa->name.' ('.$sa->pincode.')'))
            ->values()
            ->all();

        $otherOrders = Order::query()
            ->where('assigned_store_id', $store->id)
            ->where('id', '!=', $order->id)
            ->latest('id')
            ->limit(5)
            ->get(['id', 'order_code', 'order_status', 'delivery_status'])
            ->map(fn (Order $other): array => [
                'id' => $other->id,
                'order_code' => $other->order_code,
                'order_status' => $other->order_status->label(),
                'delivery_status' => $other->delivery_status->label(),
            ])
            ->all();

        $assignedPartner = $order->assignedDeliveryPartner;
        $assignedPartnerLabel = 'Unassigned';
        if ($assignedPartner !== null) {
            $assignedPartner->loadMissing('activeStoreLink');
            $partnerBaseName = $assignedPartner->user?->name ?? $assignedPartner->partner_code;
            $isIndependent = $assignedPartner->activeStoreLink === null;
            $assignedPartnerLabel = $partnerBaseName.($isIndependent ? ' (Independent Partner)' : ' (Linked to Store)');
        }

        $this->inspectedStore = [
            'name' => $store->name,
            'store_code' => $store->store_code,
            'is_active' => $store->is_active,
            'contact_person' => $store->contact_person,
            'mobile_number' => $store->mobile_number,
            'email' => $store->email,
            'address' => collect([$store->address, $store->area?->name, $store->city?->name])->filter()->implode(', '),
            'managers' => $managers,
            'service_areas' => $serviceAreas,
            'partner_assignment_mode' => $store->partner_assignment_mode?->label() ?? 'Manual',
            'auto_assign_enabled' => $store->auto_assign_enabled,
            'order' => [
                'id' => $order->id,
                'order_code' => $order->order_code,
                'customer_name' => $order->customerProfile?->user?->name ?? 'Customer',
                'payable_amount' => '₹'.number_format($order->payable_amount_paise / 100, 2),
                'order_status' => $order->order_status->label(),
                'payment_status' => $order->payment_status->label(),
                'delivery_status' => $order->delivery_status->label(),
                'assigned_partner' => $assignedPartnerLabel,
            ],
            'other_orders' => $otherOrders,
        ];

        $this->dispatch('open-modal', name: 'order-store-details-modal');
    }

    public function inspectPartner(int $orderId): void
    {
        $this->inspectedStore = null;
        $order = $this->authorizeAndLoadOrder($orderId);
        $partner = $order->assignedDeliveryPartner;

        if ($partner === null) {
            $this->inspectedPartner = null;
            $this->dispatch('naati-toast', type: 'warning', title: 'Partner Unavailable', message: 'No delivery partner is currently assigned to this order.');

            return;
        }

        $partner->loadMissing(['user', 'activeStoreLink.localStore', 'serviceAreas.area']);
        $linkedStore = $partner->activeStoreLink?->localStore;

        $serviceAreas = $partner->serviceAreas
            ->where('is_active', true)
            ->map(fn ($sa): string => trim(($sa->area?->name ? $sa->area->name.' — ' : '').$sa->name.' ('.$sa->pincode.')'))
            ->values()
            ->all();

        $otherOrders = Order::query()
            ->where('assigned_delivery_partner_id', $partner->id)
            ->where('id', '!=', $order->id)
            ->latest('id')
            ->limit(5)
            ->get(['id', 'order_code', 'order_status', 'delivery_status'])
            ->map(fn (Order $other): array => [
                'id' => $other->id,
                'order_code' => $other->order_code,
                'order_status' => $other->order_status->label(),
                'delivery_status' => $other->delivery_status->label(),
            ])
            ->all();

        $this->inspectedPartner = [
            'name' => $partner->user?->name ?? $partner->partner_code,
            'partner_code' => $partner->partner_code,
            'mobile_number' => $partner->user?->mobile_number ?? 'N/A',
            'is_active' => $partner->is_active,
            'availability_status' => $partner->availability_status?->label() ?? 'Unknown',
            'linked_store' => $linkedStore !== null ? "{$linkedStore->name} ({$linkedStore->store_code})" : null,
            'auto_assign_enabled' => $linkedStore === null ? $partner->auto_assign_enabled : null,
            'service_areas' => $serviceAreas,
            'order' => [
                'id' => $order->id,
                'order_code' => $order->order_code,
                'customer_name' => $order->customerProfile?->user?->name ?? 'Customer',
                'payable_amount' => '₹'.number_format($order->payable_amount_paise / 100, 2),
                'order_status' => $order->order_status->label(),
                'payment_status' => $order->payment_status->label(),
                'delivery_status' => $order->delivery_status->label(),
                'assigned_store' => $order->assignedStore?->name ?? 'Unassigned',
            ],
            'other_orders' => $otherOrders,
        ];

        $this->dispatch('open-modal', name: 'order-partner-details-modal');
    }

    public function closeDetailsModal(): void
    {
        $this->inspectedStore = null;
        $this->inspectedPartner = null;
        $this->dispatch('close-modal');
    }

    private function authorizeAndLoadOrder(int $orderId): Order
    {
        $order = Order::query()
            ->with(['customerProfile.user', 'assignedStore', 'assignedDeliveryPartner.user'])
            ->findOrFail($orderId);

        Gate::authorize('view', $order);

        return $order;
    }

    public function render(SystemSettingService $settings): View
    {
        $user = auth()->user();
        $query = Order::query()
            ->with(['customerProfile.user', 'assignedStore', 'assignedDeliveryPartner.user', 'assignedDeliveryPartner.activeStoreLink', 'serviceArea.area'])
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
            $mobilePattern = app(MobileNumberNormalizer::class)->searchPattern($this->search);
            $query->where(function ($q) use ($term, $mobilePattern): void {
                $q->where('order_code', 'like', $term)
                    ->orWhereHas('customerProfile.user', fn ($uq) => $uq->where('name', 'like', $term)
                        ->orWhere('mobile_number', 'like', $term)
                        ->when($mobilePattern !== null, fn ($mobile) => $mobile->orWhere('mobile_number', 'like', $mobilePattern)));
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

        if ($this->orderType === 'subscription') {
            $query->where('is_subscription', true);
        } elseif ($this->orderType === 'normal') {
            $query->where('is_subscription', false);
        }

        $statusCountsQuery = Order::query();
        if (
            $user !== null
            && $user->hasAnyRole([AdminRole::LocalStoreManager->value, AdminRole::PackingStaff->value])
            && ! $user->hasAnyRole([AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::DeliveryManager->value, AdminRole::AccountsStaff->value])
        ) {
            $statusCountsQuery->where('assigned_store_id', $user->staffProfile?->assigned_store_id ?? 0);
        }

        /** @var array<string, int> $groupedCounts */
        $groupedCounts = $statusCountsQuery
            ->selectRaw('order_status, COUNT(*) as aggregate')
            ->groupBy('order_status')
            ->pluck('aggregate', 'order_status')
            ->map(fn ($count): int => (int) $count)
            ->all();

        $orderStatusCounts = [];
        $totalOrders = 0;
        foreach (OrderStatus::cases() as $status) {
            $count = $groupedCounts[$status->value] ?? 0;
            $orderStatusCounts[$status->value] = $count;
            $totalOrders += $count;
        }

        $autoSettings = $settings->autoAssignmentSettings();

        return view('livewire.admin.orders.index', [
            'orders' => $query->paginate(15),
            'orderStatusOptions' => OrderStatus::options(),
            'paymentStatusOptions' => OrderPaymentStatus::options(),
            'deliveryStatusOptions' => OrderDeliveryStatus::options(),
            'orderStatusCounts' => $orderStatusCounts,
            'totalOrders' => $totalOrders,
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
