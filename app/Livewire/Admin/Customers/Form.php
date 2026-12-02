<?php

namespace App\Livewire\Admin\Customers;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\ContactChannel;
use App\Enums\CustomerType;
use App\Enums\RegistrationSource;
use App\Enums\ServiceAreaMatchType;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\CustomerManagementService;
use App\Support\ServiceabilityQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Form extends Component
{
    public ?CustomerProfile $customerProfile = null;

    public bool $isEditing = false;

    public string $name = '';

    public string $email = '';

    public string $mobile_number = '';

    public string $alternate_mobile_number = '';

    public string $date_of_birth = '';

    public string $customer_type = '';

    public string $registration_source = '';

    public string $preferred_contact_method = '';

    public string $account_status = '';

    public bool $addInitialAddress = false;

    public string $address_type = 'home';

    public string $address_label = '';

    public string $recipient_name = '';

    public string $recipient_mobile = '';

    public string $address_alternate_mobile = '';

    public string $address_line_1 = '';

    public string $address_line_2 = '';

    public string $landmark = '';

    public ?int $address_city_id = null;

    public ?int $address_area_id = null;

    public ?int $address_service_area_id = null;

    public string $delivery_instructions = '';

    public function mount(?CustomerProfile $customer = null): void
    {
        if ($customer && $customer->exists) {
            Gate::authorize('update', $customer);
            $this->customerProfile = $customer->load('user');
            $this->isEditing = true;

            $user = $this->customerProfile->user;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->mobile_number = (string) ($user->mobile_number ?? '');
            $this->alternate_mobile_number = (string) ($this->customerProfile->alternate_mobile_number ?? '');
            $this->date_of_birth = $this->customerProfile->date_of_birth?->format('Y-m-d') ?? '';
            $this->customer_type = $this->customerProfile->customer_type?->value ?? CustomerType::Retail->value;
            $this->registration_source = $this->customerProfile->registration_source?->value ?? RegistrationSource::Admin->value;
            $this->preferred_contact_method = $this->customerProfile->preferred_contact_method?->value ?? ContactChannel::Whatsapp->value;
            $this->account_status = $user->resolvedStatus()->value;
        } else {
            Gate::authorize('create', CustomerProfile::class);
            $this->customer_type = CustomerType::Retail->value;
            $this->registration_source = RegistrationSource::Admin->value;
            $this->preferred_contact_method = ContactChannel::Whatsapp->value;
            $this->account_status = AccountStatus::PendingActivation->value;
        }
    }

    public function updatedAddInitialAddress(bool $value): void
    {
        if (! $value) {
            return;
        }

        if (trim($this->recipient_name) === '' && trim($this->name) !== '') {
            $this->recipient_name = trim($this->name);
        }

        if (trim($this->recipient_mobile) === '' && trim($this->mobile_number) !== '') {
            $this->recipient_mobile = trim($this->mobile_number);
        }
    }

    public function updatedAddressCityId(): void
    {
        $this->address_area_id = null;
        $this->address_service_area_id = null;
    }

    public function updatedAddressAreaId(): void
    {
        $this->address_service_area_id = null;
    }

    public function save(CustomerManagementService $service): mixed
    {
        $userId = $this->customerProfile?->user_id;

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($userId),
            ],
            'mobile_number' => [
                'required',
                'string',
                'max:20',
                'regex:/^[0-9+\-\s]{10,20}$/',
                Rule::unique(User::class, 'mobile_number')->ignore($userId),
            ],
            'alternate_mobile_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{10,20}$/'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'customer_type' => ['required', Rule::in(CustomerType::values())],
            'registration_source' => ['required', Rule::in(RegistrationSource::values())],
            'preferred_contact_method' => ['required', Rule::in(ContactChannel::values())],
            'account_status' => ['required', Rule::in(AccountStatus::values())],
        ];

        if (! $this->isEditing && $this->addInitialAddress) {
            $rules = [
                ...$rules,
                'address_type' => ['required', Rule::in(AddressType::values())],
                'address_label' => ['nullable', 'string', 'max:60'],
                'recipient_name' => ['required', 'string', 'max:120'],
                'recipient_mobile' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{10,20}$/'],
                'address_alternate_mobile' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{10,20}$/'],
                'address_line_1' => ['required', 'string', 'max:255'],
                'address_line_2' => ['nullable', 'string', 'max:255'],
                'landmark' => ['nullable', 'string', 'max:150'],
                'address_city_id' => ['required', 'integer', 'exists:cities,id'],
                'address_area_id' => ['required', 'integer', 'exists:areas,id'],
                'address_service_area_id' => ['required', 'integer', 'exists:service_areas,id'],
                'delivery_instructions' => ['nullable', 'string', 'max:500'],
            ];
        }

        $validated = $this->validate($rules);

        if ($this->isEditing && $this->customerProfile) {
            $updated = $service->updateCustomer(auth()->user(), $this->customerProfile, $validated);

            session()->flash('toast', [
                'type' => 'success',
                'title' => 'Customer Updated',
                'message' => "{$updated->user->name} ({$updated->customer_code}) has been updated.",
            ]);

            return $this->redirectRoute('admin.customers.show', $updated, navigate: true);
        }

        $initialAddress = $this->addInitialAddress ? [
            'address_type' => $validated['address_type'],
            'address_label' => $validated['address_label'] ?? null,
            'recipient_name' => $validated['recipient_name'],
            'recipient_mobile' => $validated['recipient_mobile'],
            'alternate_mobile' => $validated['address_alternate_mobile'] ?? null,
            'address_line_1' => $validated['address_line_1'],
            'address_line_2' => $validated['address_line_2'] ?? null,
            'landmark' => $validated['landmark'] ?? null,
            'city_id' => (int) $validated['address_city_id'],
            'area_id' => (int) $validated['address_area_id'],
            'service_area_id' => (int) $validated['address_service_area_id'],
            'service_area_match_type' => ServiceAreaMatchType::StaffSelected->value,
            'delivery_instructions' => $validated['delivery_instructions'] ?? null,
        ] : null;

        $result = $service->createCustomer(auth()->user(), $validated, $initialAddress);
        $created = $result['profile'];

        if ($result['setup_url'] && app()->environment('local') && config('mail.default') === 'log') {
            session()->flash('customer_setup_url', $result['setup_url']);
            session()->flash('customer_setup_email', $created->user->email);
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'Customer Created',
            'message' => "Created {$created->customer_code} ({$created->user->name}).",
        ]);

        return $this->redirectRoute('admin.customers.index', navigate: true);
    }

    public function render(): View
    {
        $serviceableCities = ServiceabilityQuery::serviceableCities()
            ->pluck('name', 'id')
            ->all();

        $serviceableAreas = $this->address_city_id
            ? ServiceabilityQuery::serviceableAreasForCity($this->address_city_id)
                ->pluck('name', 'id')
                ->all()
            : [];

        $serviceablePincodes = $this->address_area_id
            ? ServiceabilityQuery::serviceableServiceAreas($this->address_area_id)
                ->get()
                ->mapWithKeys(static fn ($sa): array => [$sa->id => $sa->pincode.' — '.$sa->resolvedDeliveryCharge()['label']])
                ->all()
            : [];

        return view('livewire.admin.customers.form', [
            'typeOptions' => CustomerType::options(),
            'sourceOptions' => RegistrationSource::options(),
            'channelOptions' => ContactChannel::options(),
            'statusOptions' => AccountStatus::options(),
            'addressTypeOptions' => AddressType::options(),
            'serviceableCities' => $serviceableCities,
            'serviceableAreas' => $serviceableAreas,
            'serviceablePincodes' => $serviceablePincodes,
        ])->layout('layouts.admin', [
            'title' => $this->isEditing ? 'Edit Customer' : 'Add Customer',
            'breadcrumbs' => [
                ['label' => 'Sales Management'],
                ['label' => 'Customers', 'url' => route('admin.customers.index')],
                ['label' => $this->isEditing ? 'Edit Customer' : 'Add Customer'],
            ],
        ]);
    }
}
