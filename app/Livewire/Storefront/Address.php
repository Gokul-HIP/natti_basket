<?php

namespace App\Livewire\Storefront;

use App\Enums\AddressType;
use App\Enums\ServiceAreaMatchType;
use App\Models\CustomerAddress;
use App\Services\CustomerPortalService;
use App\Support\AddressPin;
use App\Support\ServiceabilityQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

/**
 * Storefront customer address book (CRUD + City → Area → PIN cascade).
 *
 * Future checkout/order requirement (do not store on customer_addresses here):
 * optional order-level delivery-time preference — Morning, Afternoon, or Evening,
 * with Morning as the preferred default. Wire this into checkout/order creation
 * when that flow is built; do not treat it as a saved-address field unless approved.
 */
class Address extends Component
{
    public string $mode = 'list';

    public ?int $editingId = null;

    public ?int $confirmingDeleteId = null;

    public string $notice = '';

    public string $address_type = 'home';

    public string $recipient_name = '';

    public string $recipient_mobile = '';

    public string $address_line_1 = '';

    public string $address_line_2 = '';

    public string $landmark = '';

    public mixed $latitude = null;

    public mixed $longitude = null;

    public string $location_source = '';

    public ?int $city_id = null;

    public ?int $area_id = null;

    public ?int $service_area_id = null;

    public string $delivery_instructions = '';

    public bool $is_default = false;

    public string $returnTo = '';

    /**
     * Allow-list of relative internal return paths accepted by /address.
     */
    private const ALLOWED_RETURN_PATHS = [
        '/subscribe',
    ];

    public static function sanitizeReturnUrl(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $candidate = trim($raw);
        if ($candidate === '' || str_starts_with($candidate, '//') || str_contains($candidate, '://') || str_contains($candidate, '\\') || preg_match('/[\r\n]/', $candidate)) {
            return '';
        }

        if (! str_starts_with($candidate, '/')) {
            return '';
        }

        $path = parse_url($candidate, PHP_URL_PATH);
        if (! is_string($path) || ! in_array($path, self::ALLOWED_RETURN_PATHS, true)) {
            return '';
        }

        return $path;
    }

    public function mount(): void
    {
        if (! Auth::check()) {
            $this->redirect(route('login', ['redirect' => route('storefront.address')]), navigate: false);

            return;
        }

        if (Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.address')]), navigate: false);

            return;
        }

        $this->returnTo = self::sanitizeReturnUrl(request()->query('return'));

        if (request()->query('mode') === 'new') {
            $this->startCreate();
        }
    }

    public function startCreate(): void
    {
        $this->resetForm();
        $user = Auth::user();
        $this->recipient_name = (string) ($user?->name ?? '');
        $this->recipient_mobile = $this->digitsOnly((string) ($user?->mobile_number ?? ''));
        $this->is_default = $this->ownedAddresses()->isEmpty();
        $this->mode = 'form';
        $this->editingId = null;
        $this->confirmingDeleteId = null;
        $this->notice = '';
        $this->resetValidation();
    }

    public function startEdit(int $addressId): void
    {
        try {
            $address = $this->findOwnedAddress($addressId);
        } catch (AuthorizationException) {
            $this->addError('recipient_name', 'You are not allowed to change this address.');

            return;
        }

        $this->editingId = $address->id;
        $this->mode = 'form';
        $this->confirmingDeleteId = null;
        $this->notice = '';
        $this->resetValidation();

        $this->address_type = $address->address_type?->value ?? AddressType::Home->value;
        $this->recipient_name = $address->recipient_name;
        $this->recipient_mobile = $this->digitsOnly($address->recipient_mobile);
        $this->address_line_1 = $address->address_line_1;
        $this->address_line_2 = (string) ($address->address_line_2 ?? '');
        $this->landmark = (string) ($address->landmark ?? '');
        $this->latitude = $address->latitude !== null ? (string) $address->latitude : null;
        $this->longitude = $address->longitude !== null ? (string) $address->longitude : null;
        $this->location_source = (string) ($address->location_source ?? '');
        $this->delivery_instructions = (string) ($address->delivery_instructions ?? '');
        $this->is_default = $address->is_default;

        if ($address->service_area_id && $address->isServiceable()) {
            $this->city_id = $address->serviceArea?->area?->city_id ?? $address->city_id;
            $this->area_id = $address->serviceArea?->area_id ?? $address->area_id;
            $this->service_area_id = $address->service_area_id;
        } else {
            $this->city_id = null;
            $this->area_id = null;
            $this->service_area_id = null;
        }
    }

    public function cancelForm(): void
    {
        if ($this->returnTo !== '') {
            $this->redirect($this->returnTo.'#step-2', navigate: false);

            return;
        }

        $this->mode = 'list';
        $this->editingId = null;
        $this->resetForm();
        $this->resetValidation();
    }

    public function updatedCityId(mixed $value): void
    {
        $this->city_id = $value !== null && $value !== '' ? (int) $value : null;
        $this->area_id = null;
        $this->service_area_id = null;
    }

    public function updatedAreaId(mixed $value): void
    {
        $this->area_id = $value !== null && $value !== '' ? (int) $value : null;
        $this->service_area_id = null;
    }

    public function save(CustomerPortalService $portal): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login'), navigate: false);

            return;
        }

        $validated = $this->validate($this->rules(), AddressPin::messages());

        $existingAddress = null;
        $forceDefault = false;
        if ($this->editingId !== null) {
            $existingAddress = $this->findOwnedAddress($this->editingId);
            $forceDefault = $existingAddress->is_default;
        } elseif ($this->ownedAddresses()->isEmpty()) {
            $forceDefault = true;
        }

        $pin = AddressPin::normalize([
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'location_source' => $this->location_source,
        ], $existingAddress);

        $payload = [
            'address_type' => $validated['address_type'],
            'recipient_name' => $validated['recipient_name'],
            'recipient_mobile' => $this->normalizeMobile($validated['recipient_mobile']),
            'address_line_1' => $validated['address_line_1'],
            'address_line_2' => $validated['address_line_2'] ?: null,
            'landmark' => $validated['landmark'] ?: null,
            'latitude' => $pin['latitude'],
            'longitude' => $pin['longitude'],
            'location_source' => $pin['location_source'],
            'location_set_at' => $pin['location_set_at'],
            'city_id' => $validated['city_id'],
            'area_id' => $validated['area_id'],
            'service_area_id' => $validated['service_area_id'],
            'service_area_match_type' => ServiceAreaMatchType::Exact->value,
            'delivery_instructions' => $validated['delivery_instructions'] ?: null,
            'is_default' => $forceDefault || (bool) $validated['is_default'],
            'is_active' => true,
        ];

        $savedAddressId = null;
        try {
            if ($this->editingId !== null) {
                $address = $this->findOwnedAddress($this->editingId);
                $portal->updateOwnAddress($user, $address, $payload);
                $savedAddressId = (int) $address->id;
                $this->notice = 'Address updated.';
            } else {
                $created = $portal->addOwnAddress($user, $payload);
                $savedAddressId = (int) $created->id;
                $this->notice = 'Address saved.';
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (AuthorizationException) {
            $this->addError('recipient_name', 'You are not allowed to change this address.');

            return;
        } catch (Throwable) {
            $this->addError('service_area_id', 'Unable to save this address. Please try again.');

            return;
        }

        $this->mode = 'list';
        $this->editingId = null;
        $this->resetForm();
        $this->broadcastDeliveryAddress($portal);

        if ($this->returnTo !== '') {
            $target = $this->returnTo.($savedAddressId !== null ? '?address_id='.$savedAddressId : '').'#step-2';
            $this->redirect($target, navigate: false);
        }
    }

    public function setDefault(int $addressId, CustomerPortalService $portal): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login'), navigate: false);

            return;
        }

        try {
            $address = $this->findOwnedAddress($addressId);
            $portal->setDefaultOwnAddress($user, $address);
            $this->notice = $address->displayLabel().' address is now your default.';
            $this->broadcastDeliveryAddress($portal);
        } catch (AuthorizationException) {
            $this->addError('recipient_name', 'You are not allowed to change this address.');
        }
    }

    public function askDelete(int $addressId): void
    {
        $this->findOwnedAddress($addressId);
        $this->confirmingDeleteId = $addressId;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDeleteId = null;
    }

    public function confirmDelete(CustomerPortalService $portal): void
    {
        $user = Auth::user();
        if ($user === null || $this->confirmingDeleteId === null) {
            return;
        }

        try {
            $address = $this->findOwnedAddress($this->confirmingDeleteId);
            $portal->deleteOwnAddress($user, $address);
            $this->notice = 'Address removed.';
            if ($this->editingId === $this->confirmingDeleteId) {
                $this->cancelForm();
            }
            $this->confirmingDeleteId = null;
            $this->broadcastDeliveryAddress($portal);
        } catch (AuthorizationException) {
            $this->addError('recipient_name', 'You are not allowed to delete this address.');
            $this->confirmingDeleteId = null;
        }
    }

    public function render(CustomerPortalService $portal): View
    {
        $addresses = $this->ownedAddresses();
        $default = $addresses->firstWhere('is_default', true);
        $others = $addresses->where('is_default', false)->values();

        $cities = ServiceabilityQuery::serviceableCities()
            ->get(['id', 'name'])
            ->map(static fn ($city): array => ['id' => $city->id, 'name' => $city->name])
            ->all();

        $areas = $this->city_id
            ? ServiceabilityQuery::serviceableAreasForCity($this->city_id)
                ->get(['id', 'name'])
                ->map(static fn ($area): array => ['id' => $area->id, 'name' => $area->name])
                ->all()
            : [];

        $serviceAreas = $this->area_id
            ? ServiceabilityQuery::serviceableServiceAreas($this->area_id)
                ->get(['id', 'pincode', 'area_id'])
                ->map(static fn ($sa): array => [
                    'id' => $sa->id,
                    'pincode' => $sa->pincode,
                    'label' => $sa->pincode,
                ])
                ->all()
            : [];

        $confirming = $this->confirmingDeleteId
            ? $addresses->firstWhere('id', $this->confirmingDeleteId)
            : null;

        return view('storefrontend.pages.address', [
            'addresses' => $addresses,
            'defaultAddress' => $default,
            'otherAddresses' => $others,
            'cities' => $cities,
            'areas' => $areas,
            'serviceAreas' => $serviceAreas,
            'addressTypes' => AddressType::options(),
            'confirming' => $confirming,
            'noServiceAreas' => $cities === [],
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Delivery Addresses — '.brand()->name(),
            'description' => 'Manage your '.brand()->name().' delivery addresses.',
            'bodyClass' => 'page-body page-address',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'checkout-pages',
                6 => 'address-pin',
            ],
            'pageScript' => 'address',
            'mapPicker' => true,
            'robots' => 'noindex',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return array_merge([
            'address_type' => ['required', Rule::in(AddressType::values())],
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_mobile' => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'service_area_id' => ['required', 'integer', 'exists:service_areas,id'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            'is_default' => ['boolean'],
        ], AddressPin::rules(landmarkRequired: $this->editingId === null));
    }

    private function resetForm(): void
    {
        $this->address_type = AddressType::Home->value;
        $this->recipient_name = '';
        $this->recipient_mobile = '';
        $this->address_line_1 = '';
        $this->address_line_2 = '';
        $this->landmark = '';
        $this->latitude = null;
        $this->longitude = null;
        $this->location_source = '';
        $this->city_id = null;
        $this->area_id = null;
        $this->service_area_id = null;
        $this->delivery_instructions = '';
        $this->is_default = false;
    }

    /**
     * @return Collection<int, CustomerAddress>
     */
    private function ownedAddresses()
    {
        $user = Auth::user();
        if ($user === null || $user->customerProfile === null) {
            return collect();
        }

        return app(CustomerPortalService::class)
            ->listOwnAddresses($user)
            ->filter(static fn (CustomerAddress $address): bool => $address->is_active)
            ->values();
    }

    private function findOwnedAddress(int $addressId): CustomerAddress
    {
        $address = $this->ownedAddresses()->firstWhere('id', $addressId);
        if ($address === null) {
            throw new AuthorizationException('Address not found.');
        }

        return $address;
    }

    private function broadcastDeliveryAddress(CustomerPortalService $portal): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        try {
            $default = $portal->listOwnAddresses($user)
                ->first(static fn (CustomerAddress $address): bool => $address->is_default && $address->is_active);
        } catch (Throwable) {
            $default = null;
        }

        $this->dispatch(
            'delivery-address-updated',
            hasDefault: $default !== null,
            area: (string) ($default?->area ?? ''),
            pin: (string) ($default?->pincode ?? ''),
        );
    }

    private function digitsOnly(string $value): string
    {
        return substr(preg_replace('/\D+/', '', $value) ?? '', -10);
    }

    private function normalizeMobile(string $digits): string
    {
        $digits = $this->digitsOnly($digits);

        return '+91'.$digits;
    }
}
