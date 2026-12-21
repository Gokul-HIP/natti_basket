<?php

namespace App\Livewire\Admin\Customers;

use App\Enums\AccountStatus;
use App\Enums\CustomerType;
use App\Enums\RegistrationSource;
use App\Models\CustomerProfile;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\CustomerManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $sourceFilter = '';

    public string $typeFilter = '';

    public string $registeredFrom = '';

    public string $registeredTo = '';

    public string $sortField = 'created_at';

    public string $sortDirection = 'desc';

    public ?int $pendingStatusProfileId = null;

    public string $pendingStatusAction = '';

    public string $statusReason = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', CustomerProfile::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSourceFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedRegisteredFrom(): void
    {
        $this->resetPage();
    }

    public function updatedRegisteredTo(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'sourceFilter', 'typeFilter', 'registeredFrom', 'registeredTo']);
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        $allowed = ['customer_code', 'created_at', 'name', 'last_login_at'];

        if (! in_array($field, $allowed, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function prepareStatusChange(int $profileId, string $statusValue): void
    {
        $profile = CustomerProfile::with('user')->findOrFail($profileId);
        $status = AccountStatus::from($statusValue);

        Gate::authorize('changeStatus', [$profile, $status]);

        $this->pendingStatusProfileId = $profileId;
        $this->pendingStatusAction = $statusValue;
        $this->statusReason = '';

        $this->dispatch('open-modal', 'confirm-customer-status');
    }

    public function confirmStatusChange(CustomerManagementService $service): void
    {
        if (! $this->pendingStatusProfileId || $this->pendingStatusAction === '') {
            return;
        }

        $profile = CustomerProfile::with('user')->findOrFail($this->pendingStatusProfileId);
        $newStatus = AccountStatus::from($this->pendingStatusAction);

        $service->changeStatus(auth()->user(), $profile, $newStatus, $this->statusReason ?: null);

        $this->pendingStatusProfileId = null;
        $this->pendingStatusAction = '';
        $this->statusReason = '';

        $this->dispatch('close-modal', 'confirm-customer-status');
        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Customer Status Updated',
            message: "{$profile->user->name} is now {$newStatus->label()}.",
        );
    }

    public function render(): View
    {
        $query = CustomerProfile::query()
            ->select('customer_profiles.*')
            ->join('users', 'users.id', '=', 'customer_profiles.user_id')
            ->with(['user', 'defaultAddress'])
            ->withCount('addresses')
            ->when($this->search !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $mobilePattern = app(MobileNumberNormalizer::class)->searchPattern($this->search);
                $q->where(function ($sub) use ($term, $mobilePattern): void {
                    $sub->where('customer_profiles.customer_code', 'like', $term)
                        ->orWhere('users.name', 'like', $term)
                        ->orWhere('users.email', 'like', $term)
                        ->orWhere('users.mobile_number', 'like', $term)
                        ->when($mobilePattern !== null, fn ($mobile) => $mobile->orWhere('users.mobile_number', 'like', $mobilePattern));
                });
            })
            ->when($this->statusFilter !== '', fn ($q) => $q->where('users.account_status', $this->statusFilter))
            ->when($this->sourceFilter !== '', fn ($q) => $q->where('customer_profiles.registration_source', $this->sourceFilter))
            ->when($this->typeFilter !== '', fn ($q) => $q->where('customer_profiles.customer_type', $this->typeFilter))
            ->when($this->registeredFrom !== '', fn ($q) => $q->whereDate('customer_profiles.created_at', '>=', $this->registeredFrom))
            ->when($this->registeredTo !== '', fn ($q) => $q->whereDate('customer_profiles.created_at', '<=', $this->registeredTo));

        $sortColumn = match ($this->sortField) {
            'name' => 'users.name',
            'last_login_at' => 'users.last_login_at',
            'customer_code' => 'customer_profiles.customer_code',
            default => 'customer_profiles.created_at',
        };

        $customers = $query->orderBy($sortColumn, $this->sortDirection)->paginate(12);

        $totalCustomers = CustomerProfile::count();
        $activeCustomers = CustomerProfile::whereHas('user', fn ($q) => $q->where('account_status', AccountStatus::Active->value))->count();
        $pendingCustomers = CustomerProfile::whereHas('user', fn ($q) => $q->where('account_status', AccountStatus::PendingActivation->value))->count();
        $restrictedCustomers = CustomerProfile::whereHas('user', fn ($q) => $q->whereIn('account_status', [
            AccountStatus::Inactive->value,
            AccountStatus::Suspended->value,
        ]))->count();

        return view('livewire.admin.customers.index', [
            'customers' => $customers,
            'statusOptions' => AccountStatus::options(),
            'sourceOptions' => RegistrationSource::options(),
            'typeOptions' => CustomerType::options(),
            'stats' => [
                'total' => $totalCustomers,
                'active' => $activeCustomers,
                'pending' => $pendingCustomers,
                'restricted' => $restrictedCustomers,
            ],
        ])->layout('layouts.admin', [
            'title' => 'Customer Directory',
            'breadcrumbs' => [
                ['label' => 'Sales Management'],
                ['label' => 'Customers'],
            ],
        ]);
    }
}
