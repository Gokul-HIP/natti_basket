<?php

namespace App\Livewire\Admin\Orders;

use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\Product;
use App\Services\AssignmentEligibilityService;
use App\Services\OrderService;
use App\Services\SystemSettingService;
use App\Support\QuantityScale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Create extends Component
{
    public ?int $customerProfileId = null;

    public ?int $customerAddressId = null;

    public string $assignmentMode = '';

    public ?int $assignedStoreId = null;

    public ?int $assignedPartnerId = null;

    public string $discountRupees = '0';

    public string $deliveryChargeRupees = '0';

    public string $scheduledDeliveryDate = '';

    public string $deliverySlot = 'Morning (7 AM - 10 AM)';

    public string $deliveryInstructions = '';

    public string $adminNotes = '';

    /**
     * @var array<int, array{product_id: string, quantity: string}>
     */
    public array $items = [
        ['product_id' => '', 'quantity' => '1'],
    ];

    public function mount(): void
    {
        Gate::authorize('create', Order::class);
        $this->scheduledDeliveryDate = now()->addDay()->toDateString();
    }

    public function updatedCustomerProfileId(): void
    {
        $this->customerAddressId = null;
        $this->assignedStoreId = null;
        $this->assignedPartnerId = null;
        if ($this->customerProfileId !== null) {
            $default = CustomerAddress::query()
                ->where('customer_profile_id', $this->customerProfileId)
                ->whereNotNull('service_area_id')
                ->orderByDesc('is_default')
                ->first();
            $this->customerAddressId = $default?->id;
        }
    }

    public function updatedCustomerAddressId(): void
    {
        $this->assignedStoreId = null;
        $this->assignedPartnerId = null;
        $this->assignmentMode = '';
    }

    public function updatedAssignedStoreId(mixed $value): void
    {
        if ($value === null || $value === '') {
            $this->assignedStoreId = null;
            $this->assignmentMode = '';
        } else {
            $this->assignedStoreId = (int) $value;
            $this->assignmentMode = 'store';
        }
        $this->assignedPartnerId = null;
    }

    public function selectAssignmentMode(string $mode): void
    {
        if (! in_array($mode, ['store', 'independent_partner'], true)) {
            $this->assignmentMode = '';
            $this->assignedStoreId = null;
            $this->assignedPartnerId = null;

            return;
        }

        if ($this->assignmentMode === $mode) {
            $this->assignmentMode = '';
            $this->assignedStoreId = null;
            $this->assignedPartnerId = null;

            return;
        }

        $this->assignmentMode = $mode;
        if ($mode === 'store') {
            $this->assignedPartnerId = null;
        } else {
            $this->assignedStoreId = null;
        }
    }

    public function addItem(): void
    {
        $this->items[] = ['product_id' => '', 'quantity' => '1'];
    }

    public function removeItem(int $index): void
    {
        if (count($this->items) <= 1) {
            return;
        }
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function submit(OrderService $orderService): void
    {
        try {
            $rules = [
                'customerProfileId' => ['required', 'integer', 'exists:customer_profiles,id'],
                'customerAddressId' => ['required', 'integer', 'exists:customer_addresses,id'],
                'assignedStoreId' => ['nullable', 'integer', 'exists:local_stores,id'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
                'items.*.quantity' => ['required', 'string'],
            ];

            $this->validate($rules);

            $discountPaise = (int) round(((float) ($this->discountRupees ?: 0)) * 100);
            $deliveryPaise = (int) round(((float) ($this->deliveryChargeRupees ?: 0)) * 100);
            $hasStore = $this->assignedStoreId !== null;

            $payload = [
                'customer_profile_id' => (int) $this->customerProfileId,
                'customer_address_id' => (int) $this->customerAddressId,
                'items' => array_map(fn (array $row): array => [
                    'product_id' => (int) $row['product_id'],
                    'quantity' => $row['quantity'],
                ], $this->items),
                'discount_paise' => $discountPaise,
                'delivery_charge_paise' => $deliveryPaise,
                'assignment_mode' => $hasStore ? 'store' : 'none',
                'scheduled_delivery_date' => $this->scheduledDeliveryDate ?: null,
                'delivery_slot' => $this->deliverySlot ?: null,
                'delivery_instructions' => $this->deliveryInstructions ?: null,
                'admin_notes' => $this->adminNotes ?: null,
                'source_channel' => 'admin',
            ];

            if ($hasStore) {
                $payload['assigned_store_id'] = (int) $this->assignedStoreId;
            }

            $order = $orderService->createManualOrder(auth()->user(), $payload);
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first();
            $this->dispatch(
                'naati-toast',
                type: 'error',
                title: 'Order Creation Failed',
                message: is_string($firstError) && $firstError !== '' ? $firstError : 'Please fix the highlighted validation errors.',
            );

            throw $e;
        }

        session()->flash('naati_toast', [
            'type' => 'success',
            'title' => 'Order Created',
            'message' => "Order {$order->order_code} created.",
        ]);
        $this->redirectRoute('admin.orders.show', ['order' => $order->id]);
    }

    public function render(SystemSettingService $settings, AssignmentEligibilityService $eligibility): View
    {
        $customers = CustomerProfile::query()->with('user')->orderBy('id')->get();
        $addresses = $this->customerProfileId !== null
            ? CustomerAddress::query()->with('serviceArea.area')->where('customer_profile_id', $this->customerProfileId)->get()
            : collect();
        $selectedAddress = $this->customerAddressId !== null
            ? $addresses->firstWhere('id', $this->customerAddressId)
            : null;
        $serviceArea = $selectedAddress?->serviceArea;

        $products = Product::query()->where('is_active', true)->orderBy('name')->get();
        $stores = $serviceArea !== null ? $eligibility->eligibleStoresForServiceArea($serviceArea) : collect();

        $selectedStore = $this->assignedStoreId !== null
            ? $stores->firstWhere('id', $this->assignedStoreId)
            : null;

        $estimatedSubtotalPaise = 0;
        $productMap = $products->keyBy('id');
        foreach ($this->items as $row) {
            $product = $productMap->get((int) ($row['product_id'] ?? 0));
            if ($product !== null && is_numeric($row['quantity'] ?? null) && (float) $row['quantity'] > 0) {
                try {
                    $qtyMilli = QuantityScale::parseToMilli((string) $row['quantity'], $product->unit_of_measure, 'quantity');
                    $estimatedSubtotalPaise += intdiv(($qtyMilli * (int) $product->selling_price_paise) + 500, 1000);
                } catch (\Throwable) {
                }
            }
        }

        $discountPaise = max(0, (int) round(((float) ($this->discountRupees ?: 0)) * 100));
        $deliveryPaise = max(0, (int) round(((float) ($this->deliveryChargeRupees ?: 0)) * 100));
        $discountedSubtotal = max(0, $estimatedSubtotalPaise - $discountPaise);
        $payablePaise = $discountedSubtotal + $deliveryPaise;

        $minimumOrderValuePaise = $settings->minimumOrderValuePaise();

        return view('livewire.admin.orders.create', [
            'customers' => $customers,
            'addresses' => $addresses,
            'products' => $products,
            'stores' => $stores,
            'selectedStore' => $selectedStore,
            'hasServiceArea' => $serviceArea !== null,
            'estimatedSubtotalPaise' => $estimatedSubtotalPaise,
            'discountedSubtotalPaise' => $discountedSubtotal,
            'payablePaise' => $payablePaise,
            'minimumOrderValuePaise' => $minimumOrderValuePaise,
        ])->layout('layouts.admin', [
            'title' => 'Create Manual Order',
            'breadcrumbs' => [
                ['label' => 'Orders', 'url' => route('admin.orders.index')],
                ['label' => 'Create Manual Order'],
            ],
        ]);
    }
}
