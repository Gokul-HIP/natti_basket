<?php

namespace App\Livewire\Admin\DeliveryPartners;

use App\Enums\PartnerAvailabilityStatus;
use App\Enums\VehicleType;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\ServiceArea;
use App\Services\DeliveryPartnerService;
use App\Services\PartnerMediaService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    public ?int $partnerId = null;

    public string $partner_code = '';

    public string $name = '';

    public string $email = '';

    public string $mobile_number = '';

    public string $password = '';

    public string $address = '';

    public string $vehicle_type = 'scooter';

    public string $vehicle_registration_number = '';

    public string $joining_date = '';

    public string $availability_status = 'unavailable';

    public bool $auto_assign_enabled = false;

    public bool $is_active = true;

    public string $initial_store_id = '';

    /** @var list<int|string> */
    public array $selectedServiceAreaIds = [];

    public mixed $photoUpload = null;

    public ?string $existingPhotoPath = null;

    public bool $removeExistingPhoto = false;

    public function mount(?DeliveryPartner $partner = null): void
    {
        if ($partner !== null && $partner->exists) {
            Gate::authorize('update', $partner);
            $partner->load(['user', 'serviceAreas:id']);

            $this->partnerId = $partner->id;
            $this->partner_code = $partner->partner_code;
            $this->name = $partner->user->name;
            $this->email = $partner->user->email;
            $this->mobile_number = (string) ($partner->user->mobile_number ?? '');
            $this->address = (string) ($partner->address ?? '');
            $this->vehicle_type = $partner->vehicle_type?->value ?? VehicleType::Scooter->value;
            $this->vehicle_registration_number = $partner->vehicle_registration_number;
            $this->joining_date = $partner->joining_date?->format('Y-m-d') ?? '';
            $this->availability_status = $partner->availability_status?->value ?? PartnerAvailabilityStatus::Unavailable->value;
            $this->auto_assign_enabled = $partner->auto_assign_enabled;
            $this->is_active = $partner->is_active;
            $this->existingPhotoPath = $partner->profile_photo_path;
            $this->selectedServiceAreaIds = $partner->serviceAreas->pluck('id')->map(static fn ($id): string => (string) $id)->all();
        } else {
            Gate::authorize('create', DeliveryPartner::class);
            $this->joining_date = now()->toDateString();
        }
    }

    public function clearUploadedPhoto(): void
    {
        $this->photoUpload = null;
        $this->resetErrorBag('photoUpload');
    }

    public function markRemoveExistingPhoto(): void
    {
        $this->removeExistingPhoto = true;
        $this->existingPhotoPath = null;
        $this->photoUpload = null;
    }

    public function save(DeliveryPartnerService $service, PartnerMediaService $media): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:140'],
            'email' => ['required', 'email', 'max:160'],
            'mobile_number' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{10,20}$/'],
            'address' => ['nullable', 'string', 'max:2000'],
            'vehicle_type' => ['required', 'in:'.implode(',', array_keys(VehicleType::options()))],
            'vehicle_registration_number' => ['required', 'string', 'max:40'],
            'joining_date' => ['nullable', 'date'],
            'availability_status' => ['required', 'in:'.implode(',', array_keys(PartnerAvailabilityStatus::options()))],
            'auto_assign_enabled' => ['boolean'],
            'is_active' => ['boolean'],
            'photoUpload' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.PartnerMediaService::MAX_FILE_SIZE_KB],
        ];

        if ($this->partnerId === null) {
            $rules['password'] = ['required', 'string', 'min:8'];
            $rules['initial_store_id'] = ['nullable', 'integer', 'exists:local_stores,id'];
        }

        $this->validate($rules);

        $existingPartner = $this->partnerId ? DeliveryPartner::query()->findOrFail($this->partnerId) : null;
        $previousPath = $existingPartner?->profile_photo_path;
        $nextPhotoPath = $this->removeExistingPhoto ? null : $previousPath;
        $newlyStoredPath = null;

        try {
            if ($this->photoUpload !== null) {
                $stored = $media->storePhoto($this->photoUpload, 'photoUpload');
                $newlyStoredPath = $stored['path'];
                $nextPhotoPath = $newlyStoredPath;
            }

            $serviceAreaIds = array_map('intval', $this->selectedServiceAreaIds);

            if ($existingPartner !== null) {
                $saved = $service->update(auth()->user(), $existingPartner, [
                    'name' => $this->name,
                    'email' => $this->email,
                    'mobile_number' => $this->mobile_number,
                    'address' => $this->address,
                    'profile_photo_path' => $nextPhotoPath,
                    'vehicle_type' => $this->vehicle_type,
                    'vehicle_registration_number' => $this->vehicle_registration_number,
                    'joining_date' => $this->joining_date ?: null,
                ], $serviceAreaIds);

                if (Gate::allows('manageAssignmentSettings', $saved)) {
                    $service->updateAssignmentSettings(auth()->user(), $saved, $this->auto_assign_enabled);
                }
            } else {
                $saved = $service->create(
                    actor: auth()->user(),
                    data: [
                        'name' => $this->name,
                        'email' => $this->email,
                        'mobile_number' => $this->mobile_number,
                        'password' => $this->password,
                        'address' => $this->address,
                        'profile_photo_path' => $nextPhotoPath,
                        'vehicle_type' => $this->vehicle_type,
                        'vehicle_registration_number' => $this->vehicle_registration_number,
                        'joining_date' => $this->joining_date ?: null,
                        'availability_status' => $this->availability_status,
                        'auto_assign_enabled' => $this->auto_assign_enabled,
                        'is_active' => $this->is_active,
                    ],
                    serviceAreaIds: $serviceAreaIds,
                    initialStoreId: $this->initial_store_id !== '' ? (int) $this->initial_store_id : null,
                );
            }
        } catch (ValidationException $e) {
            if ($newlyStoredPath !== null) {
                $media->deleteIfExists($newlyStoredPath);
            }
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        if ($previousPath && $previousPath !== $nextPhotoPath) {
            $media->deleteIfExists($previousPath);
        }

        session()->flash('naati_toast', [
            'type' => 'success',
            'title' => $this->partnerId ? 'Partner Updated' : 'Partner Created',
            'message' => "{$saved->user->name} ({$saved->partner_code}) saved successfully.",
        ]);

        $this->redirectRoute('admin.delivery-partners.show', ['partner' => $saved], navigate: true);
    }

    public function render(PartnerMediaService $media): View
    {
        $storeOptions = LocalStore::query()
            ->active()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(static fn (LocalStore $s): array => [(string) $s->id => "{$s->name} ({$s->store_code})"])
            ->all();

        $availableServiceAreas = ServiceArea::query()
            ->serviceable()
            ->with(['area.city'])
            ->orderBy('pincode')
            ->get();

        return view('livewire.admin.delivery-partners.form', [
            'storeOptions' => $storeOptions,
            'availableServiceAreas' => $availableServiceAreas,
            'vehicleOptions' => VehicleType::options(),
            'availabilityOptions' => PartnerAvailabilityStatus::options(),
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => $this->partnerId ? 'Edit Delivery Partner' : 'Add Delivery Partner',
            'breadcrumbs' => [
                ['label' => 'Delivery Operations'],
                ['label' => 'Delivery Partners', 'url' => route('admin.delivery-partners.index')],
                ['label' => $this->partnerId ? 'Edit' : 'Add Partner'],
            ],
        ]);
    }
}
