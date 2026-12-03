<?php

namespace App\Livewire\Admin\LocalStores;

use App\Enums\StorePartnerAssignmentMode;
use App\Models\Area;
use App\Models\City;
use App\Models\LocalStore;
use App\Models\ServiceArea;
use App\Services\LocalStoreService;
use App\Services\StoreStaffService;
use App\Support\ServiceabilityQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Form extends Component
{
    public ?int $storeId = null;

    public string $store_code = '';

    public string $name = '';

    public string $contact_person = '';

    public string $mobile_number = '';

    public string $email = '';

    public string $address = '';

    public string $city_id = '';

    public string $area_id = '';

    /** @var list<int|string> */
    public array $selectedServiceAreaIds = [];

    public bool $is_active = true;

    public bool $auto_assign_enabled = false;

    public string $partner_assignment_mode = 'manual';

    // Optional initial Store Manager account on Create
    public bool $createInitialStaff = false;

    public string $staff_name = '';

    public string $staff_email = '';

    public string $staff_mobile = '';

    public string $staff_password = '';

    public function mount(?LocalStore $store = null): void
    {
        if ($store !== null && $store->exists) {
            Gate::authorize('update', $store);
            $store->load('serviceAreas:id');

            $this->storeId = $store->id;
            $this->store_code = $store->store_code;
            $this->name = $store->name;
            $this->contact_person = $store->contact_person;
            $this->mobile_number = $store->mobile_number;
            $this->email = (string) ($store->email ?? '');
            $this->address = $store->address;
            $this->city_id = (string) $store->city_id;
            $this->area_id = (string) $store->area_id;
            $this->is_active = $store->is_active;
            $this->auto_assign_enabled = $store->auto_assign_enabled;
            $this->partner_assignment_mode = $store->partner_assignment_mode?->value ?? StorePartnerAssignmentMode::Manual->value;
            $this->selectedServiceAreaIds = $store->serviceAreas->pluck('id')->map(static fn ($id): string => (string) $id)->all();
        } else {
            Gate::authorize('create', LocalStore::class);
        }
    }

    public function updatedCityId(): void
    {
        $this->area_id = '';
    }

    public function save(LocalStoreService $storeService, StoreStaffService $staffService): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:140'],
            'contact_person' => ['required', 'string', 'max:120'],
            'mobile_number' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{10,20}$/'],
            'email' => ['nullable', 'email', 'max:160'],
            'address' => ['required', 'string', 'max:2000'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'selectedServiceAreaIds' => ['array'],
            'is_active' => ['boolean'],
            'auto_assign_enabled' => ['boolean'],
            'partner_assignment_mode' => ['required', 'in:automatic,manual'],
        ];

        if ($this->storeId === null && $this->createInitialStaff) {
            $rules['staff_name'] = ['required', 'string', 'max:120'];
            $rules['staff_email'] = ['required', 'email', 'max:160'];
            $rules['staff_mobile'] = ['nullable', 'string', 'max:20'];
            $rules['staff_password'] = ['required', 'string', 'min:8'];
        }

        $this->validate($rules);

        $serviceAreaIds = array_map('intval', $this->selectedServiceAreaIds);

        try {
            if ($this->storeId !== null) {
                $store = LocalStore::query()->findOrFail($this->storeId);
                $saved = $storeService->update(auth()->user(), $store, [
                    'name' => $this->name,
                    'contact_person' => $this->contact_person,
                    'mobile_number' => $this->mobile_number,
                    'email' => $this->email,
                    'address' => $this->address,
                    'city_id' => (int) $this->city_id,
                    'area_id' => (int) $this->area_id,
                ], $serviceAreaIds);

                if (Gate::allows('manageAssignmentSettings', $saved)) {
                    $storeService->updateAssignmentSettings(auth()->user(), $saved, $this->auto_assign_enabled, $this->partner_assignment_mode);
                }
            } else {
                $saved = $storeService->create(auth()->user(), [
                    'name' => $this->name,
                    'contact_person' => $this->contact_person,
                    'mobile_number' => $this->mobile_number,
                    'email' => $this->email,
                    'address' => $this->address,
                    'city_id' => (int) $this->city_id,
                    'area_id' => (int) $this->area_id,
                    'is_active' => $this->is_active,
                    'auto_assign_enabled' => $this->auto_assign_enabled,
                    'partner_assignment_mode' => $this->partner_assignment_mode,
                ], $serviceAreaIds);

                if ($this->createInitialStaff && Gate::allows('manageStaff', $saved)) {
                    $staffService->create(auth()->user(), $saved, [
                        'name' => $this->staff_name,
                        'email' => $this->staff_email,
                        'mobile_number' => $this->staff_mobile,
                        'password' => $this->staff_password,
                    ]);
                }
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        session()->flash('naati_toast', [
            'type' => 'success',
            'title' => $this->storeId ? 'Local Store Updated' : 'Local Store Created',
            'message' => "{$saved->name} ({$saved->store_code}) saved successfully.",
        ]);

        $this->redirectRoute('admin.local-stores.show', ['store' => $saved], navigate: true);
    }

    public function render(): View
    {
        $cityOptions = ServiceabilityQuery::applyServiceableCityFilter(City::query())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $areaOptions = $this->city_id !== ''
            ? Area::query()
                ->where('city_id', (int) $this->city_id)
                ->where('is_active', true)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all()
            : [];

        $availableServiceAreas = ServiceArea::query()
            ->serviceable()
            ->with(['area.city'])
            ->orderBy('pincode')
            ->get();

        return view('livewire.admin.local-stores.form', [
            'cityOptions' => $cityOptions,
            'areaOptions' => $areaOptions,
            'availableServiceAreas' => $availableServiceAreas,
            'modeOptions' => StorePartnerAssignmentMode::options(),
        ])->layout('layouts.admin', [
            'title' => $this->storeId ? 'Edit Local Store' : 'Add Local Store',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Local Stores', 'url' => route('admin.local-stores.index')],
                ['label' => $this->storeId ? 'Edit' : 'Add Store'],
            ],
        ]);
    }
}
