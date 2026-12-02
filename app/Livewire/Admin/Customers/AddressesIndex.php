<?php

namespace App\Livewire\Admin\Customers;

use App\Enums\AddressType;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Services\CustomerAddressService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class AddressesIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $typeFilter = '';

    public string $cityFilter = '';

    public string $statusFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', CustomerProfile::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCityFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function setDefault(int $addressId, CustomerAddressService $service): void
    {
        $address = CustomerAddress::with('customerProfile')->findOrFail($addressId);
        $service->setDefault(auth()->user(), $address);

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Default Address Updated',
            message: "{$address->displayLabel()} set as primary address.",
        );
    }

    public function render(): View
    {
        $addresses = CustomerAddress::query()
            ->with(['customerProfile.user', 'serviceArea.area.city'])
            ->when($this->search !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(function ($sub) use ($term): void {
                    $sub->where('recipient_name', 'like', $term)
                        ->orWhere('recipient_mobile', 'like', $term)
                        ->orWhere('address_line_1', 'like', $term)
                        ->orWhere('city', 'like', $term)
                        ->orWhere('area', 'like', $term)
                        ->orWhere('pincode', 'like', $term)
                        ->orWhereHas('customerProfile', function ($profileQuery) use ($term): void {
                            $profileQuery->where('customer_code', 'like', $term)
                                ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $term));
                        });
                });
            })
            ->when($this->typeFilter !== '', fn ($q) => $q->where('address_type', $this->typeFilter))
            ->when($this->cityFilter !== '', fn ($q) => $q->where('city', $this->cityFilter))
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($this->statusFilter === 'default', fn ($q) => $q->where('is_default', true))
            ->orderByDesc('is_default')
            ->latest('id')
            ->paginate(15);

        $cityOptions = CustomerAddress::query()
            ->distinct()
            ->orderBy('city')
            ->pluck('city', 'city')
            ->all();

        return view('livewire.admin.customers.addresses-index', [
            'addresses' => $addresses,
            'typeOptions' => AddressType::options(),
            'cityOptions' => $cityOptions,
            'totalAddresses' => CustomerAddress::count(),
            'activeAddresses' => CustomerAddress::where('is_active', true)->count(),
            'defaultAddresses' => CustomerAddress::where('is_default', true)->count(),
        ])->layout('layouts.admin', [
            'title' => 'Customer Addresses',
            'breadcrumbs' => [
                ['label' => 'Sales Management'],
                ['label' => 'Customer Addresses'],
            ],
        ]);
    }
}
