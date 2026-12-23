<?php

namespace App\Livewire\Admin\Customers;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\ContactChannel;
use App\Enums\CustomerNoteCategory;
use App\Enums\ServiceAreaMatchType;
use App\Enums\WalletTransactionSource;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Models\AdminAuditLog;
use App\Models\CustomerAddress;
use App\Models\CustomerNote;
use App\Models\CustomerProfile;
use App\Models\WalletTransaction;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\CatalogueMediaService;
use App\Services\CustomerAddressService;
use App\Services\CustomerManagementService;
use App\Services\CustomerNoteService;
use App\Services\CustomerPreferenceService;
use App\Services\OrderCashbackService;
use App\Services\ReferralService;
use App\Services\WalletService;
use App\Services\WishlistService;
use App\Support\ServiceabilityQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Show extends Component
{
    public CustomerProfile $customer;

    #[Url]
    public string $tab = 'overview';

    // Address Modal State
    public ?int $editingAddressId = null;

    public string $addr_type = 'home';

    public string $addr_label = '';

    public string $addr_recipient_name = '';

    public string $addr_recipient_mobile = '';

    public string $addr_alternate_mobile = '';

    public string $addr_line_1 = '';

    public string $addr_line_2 = '';

    public string $addr_landmark = '';

    public ?int $addr_city_id = null;

    public ?int $addr_area_id = null;

    public ?int $addr_service_area_id = null;

    public string $addr_delivery_instructions = '';

    public bool $addr_is_default = false;

    public bool $addr_is_active = true;

    public bool $editingIsLegacyUnlinked = false;

    public bool $editingHasInactiveServiceArea = false;

    public string $editingSnapshotSummary = '';

    // Preferences State
    public string $pref_channel = 'whatsapp';

    public bool $pref_order_email = true;

    public bool $pref_order_sms = true;

    public bool $pref_order_whatsapp = true;

    public bool $pref_marketing_email = false;

    public bool $pref_marketing_sms = false;

    public bool $pref_marketing_whatsapp = false;

    public string $pref_delivery_instructions = '';

    // Internal Note State
    public string $note_category = 'general';

    public string $note_body = '';

    public ?string $devSetupLink = null;

    // Wallet adjustment State
    public string $wallet_adjust_type = 'credit';

    public string $wallet_adjust_amount_rupees = '';

    public string $wallet_adjust_reason = '';

    /** Stable per form open so a double submit replays instead of adjusting twice. */
    #[Locked]
    public string $walletAdjustKey = '';

    public function mount(CustomerProfile $customer): void
    {
        Gate::authorize('view', $customer);
        $this->customer = $customer->load([
            'user',
            'addresses.serviceArea.area.city',
            'defaultAddress.serviceArea.area.city',
            'preference',
            'notes.author',
        ]);
        $this->syncPreferenceState();
    }

    public function updatedAddrCityId(): void
    {
        $this->addr_area_id = null;
        $this->addr_service_area_id = null;
    }

    public function updatedAddrAreaId(): void
    {
        $this->addr_service_area_id = null;
    }

    public function setTab(string $tab): void
    {
        $allowed = ['overview', 'addresses', 'preferences', 'notes', 'activity', 'wishlist', 'cart', 'wallet', 'referral'];

        if ($tab === 'referral' && ! auth()->user()->can('referral.view')) {
            return;
        }

        if ($tab === 'notes' && ! Gate::allows('viewNotes', $this->customer)) {
            return;
        }

        if ($tab === 'wallet' && ! auth()->user()->can('wallet.view')) {
            return;
        }

        if (in_array($tab, $allowed, true)) {
            $this->tab = $tab;
        }
    }

    public function changeStatus(string $statusValue, CustomerManagementService $service): void
    {
        $status = AccountStatus::from($statusValue);
        $this->customer = $service->changeStatus(auth()->user(), $this->customer, $status);
        $this->customer->load(['user', 'addresses', 'preference', 'notes.author']);

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Status Updated',
            message: "{$this->customer->user->name} is now {$status->label()}.",
        );
    }

    public function sendPasswordReset(CustomerManagementService $service): void
    {
        $url = $service->initiatePasswordReset(auth()->user(), $this->customer);

        if (app()->environment('local') && config('mail.default') === 'log') {
            $this->devSetupLink = $url;
        }

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Password Reset Sent',
            message: "Password reset link issued for {$this->customer->user->email}.",
        );
    }

    public function openAddAddressModal(): void
    {
        Gate::authorize('manageAddresses', $this->customer);
        if (! auth()->user()->can('service-areas.link-customer-address')) {
            abort(403);
        }

        $this->resetAddressForm();
        $this->resetValidation();
        $this->addr_recipient_name = $this->customer->user->name;
        $this->addr_recipient_mobile = (string) ($this->customer->user->mobile_number ?? '');

        $this->dispatch('open-modal', name: 'customer-address-modal');
    }

    public function openEditAddressModal(int $addressId): void
    {
        $address = CustomerAddress::with('serviceArea.area.city')
            ->where('customer_profile_id', $this->customer->id)
            ->findOrFail($addressId);
        Gate::authorize('update', $address);

        $this->resetValidation();
        $this->editingAddressId = $address->id;
        $this->addr_type = $address->address_type?->value ?? AddressType::Home->value;
        $this->addr_label = (string) ($address->address_label ?? '');
        $this->addr_recipient_name = $address->recipient_name;
        $this->addr_recipient_mobile = $address->recipient_mobile;
        $this->addr_alternate_mobile = (string) ($address->alternate_mobile ?? '');
        $this->addr_line_1 = $address->address_line_1;
        $this->addr_line_2 = (string) ($address->address_line_2 ?? '');
        $this->addr_landmark = (string) ($address->landmark ?? '');
        $this->addr_delivery_instructions = (string) ($address->delivery_instructions ?? '');
        $this->addr_is_default = $address->is_default;
        $this->addr_is_active = $address->is_active;

        if ($address->service_area_id === null) {
            $this->editingIsLegacyUnlinked = true;
            $this->editingHasInactiveServiceArea = false;
            $this->editingSnapshotSummary = "{$address->city}"
                .($address->area ? ", {$address->area}" : '')
                ." — {$address->pincode}";
            $this->addr_city_id = null;
            $this->addr_area_id = null;
            $this->addr_service_area_id = null;
        } elseif (! $address->isServiceable()) {
            $this->editingIsLegacyUnlinked = false;
            $this->editingHasInactiveServiceArea = true;
            $this->editingSnapshotSummary = "{$address->city}"
                .($address->area ? ", {$address->area}" : '')
                ." — {$address->pincode}";
            $this->addr_city_id = null;
            $this->addr_area_id = null;
            $this->addr_service_area_id = null;
        } else {
            $this->editingIsLegacyUnlinked = false;
            $this->editingHasInactiveServiceArea = false;
            $this->editingSnapshotSummary = '';
            $this->addr_city_id = $address->serviceArea?->area?->city_id;
            $this->addr_area_id = $address->serviceArea?->area_id;
            $this->addr_service_area_id = $address->service_area_id;
        }

        $this->dispatch('open-modal', name: 'customer-address-modal');
    }

    public function saveAddress(CustomerAddressService $service): void
    {
        $editingAddress = null;
        $canLinkServiceArea = auth()->user()->can('service-areas.link-customer-address');

        if ($this->editingAddressId) {
            $editingAddress = CustomerAddress::with('serviceArea.area.city')
                ->where('customer_profile_id', $this->customer->id)
                ->findOrFail($this->editingAddressId);
            Gate::authorize('update', $editingAddress);
        } else {
            Gate::authorize('manageAddresses', $this->customer);
            if (! $canLinkServiceArea) {
                abort(403);
            }
        }

        $locationAttempted = $this->addr_city_id !== null
            || $this->addr_area_id !== null
            || $this->addr_service_area_id !== null;

        if (! $editingAddress) {
            $requiresServiceArea = true;
        } elseif ($this->editingIsLegacyUnlinked || $this->editingHasInactiveServiceArea) {
            $requiresServiceArea = $locationAttempted;
        } else {
            $requiresServiceArea = $canLinkServiceArea;
        }

        if ($requiresServiceArea && $editingAddress && ($this->editingIsLegacyUnlinked || $this->editingHasInactiveServiceArea || (int) $this->addr_service_area_id !== (int) $editingAddress->service_area_id)) {
            Gate::authorize('linkServiceArea', $editingAddress);
        }

        $locationRules = $requiresServiceArea
            ? [
                'addr_city_id' => ['required', 'integer', 'exists:cities,id'],
                'addr_area_id' => ['required', 'integer', 'exists:areas,id'],
                'addr_service_area_id' => ['required', 'integer', 'exists:service_areas,id'],
            ]
            : [
                'addr_city_id' => ['nullable', 'integer'],
                'addr_area_id' => ['nullable', 'integer'],
                'addr_service_area_id' => ['nullable', 'integer'],
            ];

        $validated = $this->validate([
            'addr_type' => ['required', Rule::in(AddressType::values())],
            'addr_label' => ['nullable', 'string', 'max:60'],
            'addr_recipient_name' => ['required', 'string', 'max:120'],
            'addr_recipient_mobile' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{10,20}$/'],
            'addr_alternate_mobile' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{10,20}$/'],
            'addr_line_1' => ['required', 'string', 'max:255'],
            'addr_line_2' => ['nullable', 'string', 'max:255'],
            'addr_landmark' => ['nullable', 'string', 'max:150'],
            ...$locationRules,
            'addr_delivery_instructions' => ['nullable', 'string', 'max:500'],
            'addr_is_default' => ['boolean'],
            'addr_is_active' => ['boolean'],
        ]);

        $payload = [
            'address_type' => $validated['addr_type'],
            'address_label' => $validated['addr_label'] ?? null,
            'recipient_name' => $validated['addr_recipient_name'],
            'recipient_mobile' => $validated['addr_recipient_mobile'],
            'alternate_mobile' => $validated['addr_alternate_mobile'] ?? null,
            'address_line_1' => $validated['addr_line_1'],
            'address_line_2' => $validated['addr_line_2'] ?? null,
            'landmark' => $validated['addr_landmark'] ?? null,
            'delivery_instructions' => $validated['addr_delivery_instructions'] ?? null,
            'is_default' => $validated['addr_is_default'],
            'is_active' => $validated['addr_is_active'],
            ...(
                $requiresServiceArea
                    ? [
                        'city_id' => (int) $validated['addr_city_id'],
                        'area_id' => (int) $validated['addr_area_id'],
                        'service_area_id' => (int) $validated['addr_service_area_id'],
                        'service_area_match_type' => ServiceAreaMatchType::StaffSelected->value,
                    ]
                    : []
            ),
        ];

        if ($editingAddress) {
            $service->updateAddress(auth()->user(), $editingAddress, $payload);
            $message = 'Delivery address updated.';
        } else {
            $service->addAddress(auth()->user(), $this->customer, $payload);
            $message = 'Delivery address added.';
        }

        $this->customer->load([
            'addresses.serviceArea.area.city',
            'defaultAddress.serviceArea.area.city',
        ]);
        $this->resetAddressForm();
        $this->resetValidation();
        $this->dispatch('close-modal', name: 'customer-address-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Address Saved', message: $message);
    }

    public function setDefaultAddress(int $addressId, CustomerAddressService $service): void
    {
        $address = CustomerAddress::where('customer_profile_id', $this->customer->id)->findOrFail($addressId);
        $service->setDefault(auth()->user(), $address);
        $this->customer->load(['addresses', 'defaultAddress']);

        $this->dispatch('naati-toast', type: 'success', title: 'Default Address Updated', message: 'Primary delivery address changed.');
    }

    public function toggleAddressActive(int $addressId, CustomerAddressService $service): void
    {
        $address = CustomerAddress::where('customer_profile_id', $this->customer->id)->findOrFail($addressId);
        $service->setActive(auth()->user(), $address, ! $address->is_active);
        $this->customer->load(['addresses', 'defaultAddress']);

        $this->dispatch('naati-toast', type: 'info', title: 'Address Status Updated', message: 'Address availability updated.');
    }

    public function deleteAddress(int $addressId, CustomerAddressService $service): void
    {
        $address = CustomerAddress::where('customer_profile_id', $this->customer->id)->findOrFail($addressId);
        $service->deleteAddress(auth()->user(), $address);
        $this->customer->load(['addresses', 'defaultAddress']);

        $this->dispatch('naati-toast', type: 'success', title: 'Address Removed', message: 'Address archived safely.');
    }

    public function savePreferences(CustomerPreferenceService $service): void
    {
        $validated = $this->validate([
            'pref_channel' => ['required', Rule::in(ContactChannel::values())],
            'pref_order_email' => ['boolean'],
            'pref_order_sms' => ['boolean'],
            'pref_order_whatsapp' => ['boolean'],
            'pref_marketing_email' => ['boolean'],
            'pref_marketing_sms' => ['boolean'],
            'pref_marketing_whatsapp' => ['boolean'],
            'pref_delivery_instructions' => ['nullable', 'string', 'max:500'],
        ]);

        $service->updatePreferences(auth()->user(), $this->customer, [
            'preferred_channel' => $validated['pref_channel'],
            'order_updates_email' => $validated['pref_order_email'],
            'order_updates_sms' => $validated['pref_order_sms'],
            'order_updates_whatsapp' => $validated['pref_order_whatsapp'],
            'marketing_email_consent' => $validated['pref_marketing_email'],
            'marketing_sms_consent' => $validated['pref_marketing_sms'],
            'marketing_whatsapp_consent' => $validated['pref_marketing_whatsapp'],
            'default_delivery_instructions' => $validated['pref_delivery_instructions'] ?? null,
        ]);

        $this->customer->load('preference');
        $this->syncPreferenceState();

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Preferences Updated',
            message: 'Communication channels and marketing consents saved.',
        );
    }

    public function addNote(CustomerNoteService $service): void
    {
        $validated = $this->validate([
            'note_category' => ['required', Rule::in(CustomerNoteCategory::values())],
            'note_body' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $service->createNote(auth()->user(), $this->customer, [
            'category' => $validated['note_category'],
            'note' => $validated['note_body'],
        ]);

        $this->note_body = '';
        $this->customer->load('notes.author');

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Internal Note Added',
            message: 'Staff-only note recorded with author timestamp.',
        );
    }

    public function adjustWallet(WalletService $wallets): void
    {
        abort_unless(auth()->user()->can('wallet.adjust'), 403);

        $validated = $this->validate([
            'wallet_adjust_type' => ['required', Rule::in(['credit', 'debit'])],
            'wallet_adjust_amount_rupees' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'wallet_adjust_reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        if ($this->walletAdjustKey === '') {
            $this->walletAdjustKey = 'admin-adjust-'.Str::uuid()->toString();
        }

        $amountPaise = (int) round(((float) $validated['wallet_adjust_amount_rupees']) * 100);
        $user = $this->customer->user;
        $reason = trim($validated['wallet_adjust_reason']);

        try {
            if ($validated['wallet_adjust_type'] === 'credit') {
                $wallets->credit($user, $amountPaise, WalletTransactionSource::AdminAdjustment, $this->walletAdjustKey, $reason, createdBy: auth()->user());
            } else {
                $wallets->debit($user, $amountPaise, WalletTransactionSource::AdminAdjustment, $this->walletAdjustKey, $reason, createdBy: auth()->user());
            }
        } catch (InsufficientWalletBalanceException) {
            $this->walletAdjustKey = '';
            $this->addError('wallet_adjust_amount_rupees', 'This debit is more than the customer wallet balance.');

            return;
        }

        $this->wallet_adjust_amount_rupees = '';
        $this->wallet_adjust_reason = '';
        $this->walletAdjustKey = '';

        $this->dispatch('naati-toast', type: 'success', title: 'Wallet Updated', message: 'The wallet adjustment was recorded.');
    }

    public function deleteNote(int $noteId, CustomerNoteService $service): void
    {
        $note = CustomerNote::where('customer_profile_id', $this->customer->id)->findOrFail($noteId);
        $service->deleteNote(auth()->user(), $note);
        $this->customer->load('notes.author');

        $this->dispatch('naati-toast', type: 'info', title: 'Note Removed', message: 'Internal note archived.');
    }

    public function render(
        WishlistService $wishlistService,
        CartService $cartService,
        CartGiftService $cartGiftService,
        CatalogueMediaService $media,
        WalletService $wallets,
    ): View {
        $canViewWallet = auth()->user()->can('wallet.view');
        $walletTransactions = $canViewWallet && $this->tab === 'wallet'
            ? WalletTransaction::query()
                ->with(['order:id,order_code', 'creator:id,name'])
                ->whereHas('wallet', fn ($query) => $query->where('user_id', $this->customer->user_id))
                ->orderByDesc('id')
                ->limit(50)
                ->get()
            : collect();

        $auditLogs = $this->tab === 'activity'
            ? AdminAuditLog::query()
                ->with('actor')
                ->where(function ($q): void {
                    $q->where(function ($sub): void {
                        $sub->where('subject_type', CustomerProfile::class)
                            ->where('subject_id', $this->customer->id);
                    })->orWhere('target_label', 'like', $this->customer->customer_code.'%');
                })
                ->latest('created_at')
                ->limit(25)
                ->get()
            : collect();

        $serviceableCities = ServiceabilityQuery::serviceableCities()
            ->pluck('name', 'id')
            ->all();

        $serviceableAreas = $this->addr_city_id
            ? ServiceabilityQuery::serviceableAreasForCity($this->addr_city_id)
                ->pluck('name', 'id')
                ->all()
            : [];

        $serviceablePincodes = $this->addr_area_id
            ? ServiceabilityQuery::serviceableServiceAreas($this->addr_area_id)
                ->get()
                ->mapWithKeys(static fn ($sa): array => [$sa->id => $sa->pincode.' — '.$sa->resolvedDeliveryCharge()['label']])
                ->all()
            : [];

        $wishlistItems = $this->tab === 'wishlist'
            ? $wishlistService->listForAdmin($this->customer->user)
            : collect();
        $wishlistCount = $wishlistService->countForAdmin($this->customer->user);
        $cartSummary = $cartService->summarizeForAdmin($this->customer->user);
        $cartDistinctCount = $cartSummary['distinct_count'];
        $cartTotalQuantity = $cartSummary['total_quantity'];
        $cartGiftClaims = $this->tab === 'cart'
            ? $cartGiftService->claimsForAdmin($this->customer->user)
            : [];

        return view('livewire.admin.customers.show', [
            'user' => $this->customer->user,
            'status' => $this->customer->resolvedStatus(),
            'addresses' => $this->customer->addresses()->with('serviceArea.area.city')->orderByDesc('is_default')->latest('id')->get(),
            'preference' => $this->customer->preference,
            'notes' => Gate::allows('viewNotes', $this->customer)
                ? $this->customer->notes()->with('author')->get()
                : collect(),
            'auditLogs' => $auditLogs,
            'wishlistItems' => $wishlistItems,
            'wishlistCount' => $wishlistCount,
            'cartSummary' => $cartSummary,
            'cartDistinctCount' => $cartDistinctCount,
            'cartTotalQuantity' => $cartTotalQuantity,
            'cartGiftClaims' => $cartGiftClaims,
            'media' => $media,
            'canViewWallet' => $canViewWallet,
            'walletBalancePaise' => $canViewWallet ? $wallets->balancePaise($this->customer->user) : 0,
            'walletSummary' => $canViewWallet && $this->tab === 'wallet'
                ? app(OrderCashbackService::class)->customerWalletSummary($this->customer->user)
                : null,
            'walletTransactions' => $walletTransactions,
            'canViewReferral' => auth()->user()->can('referral.view'),
            'referralPanel' => $this->tab === 'referral' && auth()->user()->can('referral.view')
                ? app(ReferralService::class)->adminPanelFor($this->customer)
                : null,
            'addressTypeOptions' => AddressType::options(),
            'channelOptions' => ContactChannel::options(),
            'noteCategoryOptions' => CustomerNoteCategory::options(),
            'serviceableCities' => $serviceableCities,
            'serviceableAreas' => $serviceableAreas,
            'serviceablePincodes' => $serviceablePincodes,
        ])->layout('layouts.admin', [
            'title' => "{$this->customer->user->name} ({$this->customer->customer_code})",
            'breadcrumbs' => [
                ['label' => 'Sales Management'],
                ['label' => 'Customers', 'url' => route('admin.customers.index')],
                ['label' => $this->customer->customer_code],
            ],
        ]);
    }

    private function syncPreferenceState(): void
    {
        $pref = $this->customer->preference;

        $this->pref_channel = $pref?->preferred_channel?->value
            ?? $this->customer->preferred_contact_method?->value
            ?? ContactChannel::Whatsapp->value;
        $this->pref_order_email = $pref?->order_updates_email ?? true;
        $this->pref_order_sms = $pref?->order_updates_sms ?? true;
        $this->pref_order_whatsapp = $pref?->order_updates_whatsapp ?? true;
        $this->pref_marketing_email = $pref?->marketing_email_consent ?? false;
        $this->pref_marketing_sms = $pref?->marketing_sms_consent ?? false;
        $this->pref_marketing_whatsapp = $pref?->marketing_whatsapp_consent ?? false;
        $this->pref_delivery_instructions = (string) ($pref?->default_delivery_instructions ?? '');
    }

    private function resetAddressForm(): void
    {
        $this->editingAddressId = null;
        $this->editingIsLegacyUnlinked = false;
        $this->editingHasInactiveServiceArea = false;
        $this->editingSnapshotSummary = '';
        $this->addr_type = AddressType::Home->value;
        $this->addr_label = '';
        $this->addr_recipient_name = '';
        $this->addr_recipient_mobile = '';
        $this->addr_alternate_mobile = '';
        $this->addr_line_1 = '';
        $this->addr_line_2 = '';
        $this->addr_landmark = '';
        $this->addr_city_id = null;
        $this->addr_area_id = null;
        $this->addr_service_area_id = null;
        $this->addr_delivery_instructions = '';
        $this->addr_is_default = false;
        $this->addr_is_active = true;
    }
}
