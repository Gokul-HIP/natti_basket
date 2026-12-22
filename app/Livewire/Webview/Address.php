<?php

namespace App\Livewire\Webview;

use App\Enums\AddressType;
use App\Enums\RegistrationSource;
use App\Enums\ServiceAreaMatchType;
use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Models\CustomerAddress;
use App\Models\User;
use App\Services\CartService;
use App\Services\CustomerPortalService;
use App\Services\WhatsappOrderLinkService;
use App\Support\ServiceabilityQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class Address extends Component
{
    use InteractsWithWebview;

    public string $mode = 'list';

    public ?int $editingId = null;

    public ?int $confirmingDeleteId = null;

    public bool $fromCheckout = false;

    public string $notice = '';

    public string $address_type = 'home';

    public string $recipient_name = '';

    public string $recipient_mobile = '';

    public string $address_line_1 = '';

    public string $address_line_2 = '';

    public string $landmark = '';

    public ?int $city_id = null;

    public ?int $area_id = null;

    public ?int $service_area_id = null;

    public string $delivery_instructions = '';

    public bool $is_default = false;

    public bool $save_customer_name = false;

    public function mount(): void
    {
        $user = $this->webviewUser();
        $this->fromCheckout = request()->query('from') === 'checkout';

        $editId = (int) request()->query('edit', 0);
        if ($editId > 0 && $this->ownedAddresses()->firstWhere('id', $editId) !== null) {
            $this->startEdit($editId);

            return;
        }

        if (request()->query('mode') === 'new' || $this->ownedAddresses()->isEmpty()) {
            $this->startCreate();

            return;
        }

        $this->prefillCreateDefaults($user);
    }

    public function startCreate(): void
    {
        $user = $this->webviewUser();
        $this->resetForm();
        $this->prefillCreateDefaults($user);
        $this->mode = 'form';
        $this->editingId = null;
        $this->confirmingDeleteId = null;
        $this->notice = '';
        $this->resetValidation();
    }

    public function startEdit(int $addressId): void
    {
        $user = $this->webviewUser();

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
        $this->delivery_instructions = (string) ($address->delivery_instructions ?? '');
        $this->is_default = $address->is_default;
        $this->save_customer_name = $this->hasOnlyWhatsappProfileName($user) && $address->is_default;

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
        if ($this->fromCheckout) {
            $this->redirect(route('whatsapp.webview.checkout'), navigate: false);

            return;
        }

        $this->mode = 'list';
        $this->editingId = null;
        $this->resetForm();
        $this->prefillCreateDefaults($this->webviewUser());
        $this->resetValidation();
    }

    public function selectAddressType(string $type): void
    {
        if (in_array($type, AddressType::values(), true)) {
            $this->address_type = $type;
        }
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
        $user = $this->webviewUser();
        $this->recipient_mobile = $this->digitsOnly($this->recipient_mobile);

        $validated = $this->validate($this->rules());

        $forceDefault = false;
        if ($this->editingId !== null) {
            $forceDefault = $this->findOwnedAddress($this->editingId)->is_default;
        } elseif ($this->ownedAddresses()->isEmpty()) {
            $forceDefault = true;
        }

        $cleanName = trim((string) $validated['recipient_name']);

        $payload = [
            'address_type' => $validated['address_type'],
            'recipient_name' => $cleanName,
            'recipient_mobile' => $this->normalizeMobile($validated['recipient_mobile']),
            'address_line_1' => trim((string) $validated['address_line_1']),
            'address_line_2' => trim((string) ($validated['address_line_2'] ?? '')) ?: null,
            'landmark' => trim((string) ($validated['landmark'] ?? '')) ?: null,
            'city_id' => $validated['city_id'],
            'area_id' => $validated['area_id'],
            'service_area_id' => $validated['service_area_id'],
            'service_area_match_type' => ServiceAreaMatchType::Exact->value,
            'delivery_instructions' => trim((string) ($validated['delivery_instructions'] ?? '')) ?: null,
            'is_default' => $forceDefault || (bool) $validated['is_default'],
            'is_active' => true,
        ];

        try {
            if ($this->editingId !== null) {
                $address = $this->findOwnedAddress($this->editingId);
                $saved = $portal->updateOwnAddress($user, $address, $payload);
                $this->notice = 'Address updated.';
            } else {
                $saved = $portal->addOwnAddress($user, $payload);
                $this->notice = 'Address saved.';
            }

            if ($this->save_customer_name && $cleanName !== '' && $cleanName !== $user->name) {
                $portal->updateOwnProfile($user, ['name' => $cleanName]);
                $user->refresh();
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

        if ($saved->is_default || $this->fromCheckout) {
            session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, $saved->id);
        }

        if ($this->fromCheckout) {
            $this->redirect(route('whatsapp.webview.checkout'), navigate: false);

            return;
        }

        $this->mode = 'list';
        $this->editingId = null;
        $this->resetForm();
        $this->prefillCreateDefaults($user);
        $this->dispatch('webview-toast', message: $this->notice);
        $this->dispatch('webview-address-selected');
    }

    public function setDefault(int $addressId, CustomerPortalService $portal): void
    {
        $user = $this->webviewUser();

        try {
            $address = $this->findOwnedAddress($addressId);
            $portal->setDefaultOwnAddress($user, $address);
            session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, $address->id);
            $this->notice = $address->displayLabel().' address is now your default.';
            $this->dispatch('webview-toast', message: $this->notice);
            $this->dispatch('webview-address-selected');
        } catch (AuthorizationException) {
            $this->addError('recipient_name', 'You are not allowed to change this address.');
        }
    }

    public function askDelete(int $addressId): void
    {
        try {
            $this->findOwnedAddress($addressId);
            $this->confirmingDeleteId = $addressId;
        } catch (AuthorizationException) {
            $this->addError('recipient_name', 'You are not allowed to delete this address.');
        }
    }

    public function cancelDelete(): void
    {
        $this->confirmingDeleteId = null;
    }

    public function confirmDelete(CustomerPortalService $portal): void
    {
        $user = $this->webviewUser();

        if ($this->confirmingDeleteId === null) {
            return;
        }

        try {
            $address = $this->findOwnedAddress($this->confirmingDeleteId);
            $deletedId = $address->id;
            $portal->deleteOwnAddress($user, $address);
            $this->notice = 'Address removed.';

            if ((int) session(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, 0) === $deletedId) {
                session()->forget(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY);
            }

            if ($this->editingId === $deletedId) {
                $this->editingId = null;
                $this->resetForm();
                $this->prefillCreateDefaults($user);
            }

            $this->confirmingDeleteId = null;
            if ($this->ownedAddresses()->isEmpty()) {
                $this->mode = 'form';
            }
            $this->dispatch('webview-toast', message: $this->notice);
            $this->dispatch('webview-address-selected');
        } catch (AuthorizationException) {
            $this->addError('recipient_name', 'You are not allowed to delete this address.');
            $this->confirmingDeleteId = null;
        }
    }

    public function render(CartService $carts): View
    {
        $user = $this->webviewUser();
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

        return view('webview.pages.address', [
            'user' => $user,
            'addresses' => $addresses,
            'defaultAddress' => $default,
            'otherAddresses' => $others,
            'cities' => $cities,
            'areas' => $areas,
            'serviceAreas' => $serviceAreas,
            'addressTypes' => AddressType::options(),
            'confirming' => $confirming,
            'noServiceAreas' => $cities === [],
            'isWhatsappCustomer' => $this->hasOnlyWhatsappProfileName($user),
        ])->layout('webview.layouts.app', [
            'title' => 'Delivery Address — '.brand()->name(),
            'bodyClass' => 'page-address',
            'styles' => ['pages', 'checkout-pages'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'address_type' => ['required', Rule::in(AddressType::values())],
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_mobile' => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:150'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'service_area_id' => ['required', 'integer', 'exists:service_areas,id'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            'is_default' => ['boolean'],
            'save_customer_name' => ['boolean'],
        ];
    }

    private function prefillCreateDefaults(User $user): void
    {
        $hasAddresses = $this->ownedAddresses()->isNotEmpty();
        $this->recipient_name = (string) $user->name;
        $this->recipient_mobile = $this->digitsOnly((string) $user->mobile_number);
        $this->is_default = ! $hasAddresses;
        $this->save_customer_name = $this->hasOnlyWhatsappProfileName($user)
            && (! $hasAddresses || $user->name === 'WhatsApp Customer');
    }

    private function hasOnlyWhatsappProfileName(User $user): bool
    {
        return $user->customerProfile?->registration_source === RegistrationSource::Whatsapp
            || $user->name === 'WhatsApp Customer';
    }

    private function resetForm(): void
    {
        $this->address_type = AddressType::Home->value;
        $this->recipient_name = '';
        $this->recipient_mobile = '';
        $this->address_line_1 = '';
        $this->address_line_2 = '';
        $this->landmark = '';
        $this->city_id = null;
        $this->area_id = null;
        $this->service_area_id = null;
        $this->delivery_instructions = '';
        $this->is_default = false;
        $this->save_customer_name = false;
    }

    /**
     * @return Collection<int, CustomerAddress>
     */
    private function ownedAddresses(): Collection
    {
        $user = $this->webviewUser();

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

    private function digitsOnly(string $value): string
    {
        return substr(preg_replace('/\D+/', '', $value) ?? '', -10);
    }

    private function normalizeMobile(string $digits): string
    {
        return '+91'.$this->digitsOnly($digits);
    }
}
