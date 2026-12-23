<div class="space-y-6">
    <!-- Top Header & Lifecycle Actions -->
    <div class="bg-card rounded-card border border-card-border p-5 sm:p-6 shadow-card space-y-5">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-4 min-w-0">
                <div class="w-16 h-16 rounded-2xl bg-primary-container text-on-primary flex items-center justify-center font-headline-lg font-bold shrink-0">
                    {{ $user->initials() }}
                </div>
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="font-headline-lg text-primary font-bold tracking-tight">{{ $user->name }}</h1>
                        <x-admin.badge :variant="$status->badgeVariant()" :dot="true">{{ $status->label() }}</x-admin.badge>
                        <x-admin.badge variant="assigned">{{ $customer->customer_type?->label() ?? 'Retail' }}</x-admin.badge>
                    </div>
                    <p class="font-body-sm text-on-surface-variant flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="font-data-mono font-bold text-primary">{{ $customer->customer_code }}</span>
                        <span>•</span>
                        <span>{{ $user->email }}</span>
                        <span>•</span>
                        <span class="font-data-mono">{{ $user->mobile_number ?? 'No mobile' }}</span>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.customers.index')" wire:navigate>
                    Directory
                </x-admin.button>

                @can('update', $customer)
                    <x-admin.button variant="secondary" size="sm" icon="edit" :href="route('admin.customers.edit', $customer)" wire:navigate>
                        Edit Profile
                    </x-admin.button>

                    <x-admin.button variant="outline" size="sm" icon="lock_reset" wire:click="sendPasswordReset">
                        Reset Link
                    </x-admin.button>
                @endcan

                @if ($status !== \App\Enums\AccountStatus::Active)
                    @can('changeStatus', [$customer, \App\Enums\AccountStatus::Active])
                        <x-admin.button variant="primary" size="sm" icon="check_circle" wire:click="changeStatus('active')">
                            Activate
                        </x-admin.button>
                    @endcan
                @else
                    @can('changeStatus', [$customer, \App\Enums\AccountStatus::Inactive])
                        <x-admin.button variant="outline" size="sm" wire:click="changeStatus('inactive')">
                            Deactivate
                        </x-admin.button>
                    @endcan
                    @can('changeStatus', [$customer, \App\Enums\AccountStatus::Suspended])
                        <x-admin.button variant="danger" size="sm" icon="block" wire:click="changeStatus('suspended')">
                            Suspend
                        </x-admin.button>
                    @endcan
                @endif
            </div>
        </div>

        @if ($devSetupLink)
            <x-admin.alert type="warning" title="Development Mode (Mail Driver: log) — One-Time Reset Link">
                <p class="font-data-mono text-xs break-all bg-surface-container-lowest p-2 rounded border border-border-subtle">
                    {{ $devSetupLink }}
                </p>
            </x-admin.alert>
        @endif

        <!-- Underlined Tab Bar -->
        <div class="-mx-1 flex items-center gap-1 overflow-x-auto border-t border-border-subtle px-1 pb-1 pt-3 [scrollbar-width:none]">
            @php
                $tabs = [
                    ['key' => 'overview', 'label' => 'Overview', 'icon' => 'badge'],
                    ['key' => 'addresses', 'label' => 'Addresses ('.$addresses->count().')', 'icon' => 'pin_drop'],
                    ['key' => 'preferences', 'label' => 'Preferences & Consent', 'icon' => 'tune'],
                ];
                if (auth()->user()->can('viewNotes', $customer)) {
                    $tabs[] = ['key' => 'notes', 'label' => 'Internal Notes ('.$notes->count().')', 'icon' => 'sticky_note_2'];
                }
                $tabs[] = ['key' => 'wishlist', 'label' => 'Wishlist ('.$wishlistCount.')', 'icon' => 'favorite'];
                $tabs[] = ['key' => 'cart', 'label' => 'Cart ('.$cartDistinctCount.')', 'icon' => 'shopping_cart'];
                if ($canViewWallet) {
                    $tabs[] = ['key' => 'wallet', 'label' => 'Wallet', 'icon' => 'account_balance_wallet'];
                }
                if ($canViewReferral) {
                    $tabs[] = ['key' => 'referral', 'label' => 'Referral', 'icon' => 'group_add'];
                }
                $tabs[] = ['key' => 'activity', 'label' => 'Activity & Linked Modules', 'icon' => 'history'];
            @endphp

            @foreach ($tabs as $tabItem)
                <button
                    type="button"
                    wire:click="setTab('{{ $tabItem['key'] }}')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-body-sm font-semibold whitespace-nowrap transition-colors cursor-pointer {{ $tab === $tabItem['key'] ? 'bg-primary-container text-on-primary' : 'text-on-surface-variant hover:bg-surface-container-low hover:text-primary' }}"
                >
                    <span class="material-symbols-outlined text-[16px]">{{ $tabItem['icon'] }}</span>
                    <span>{{ $tabItem['label'] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    <!-- Tab 1: Overview -->
    @if ($tab === 'overview')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 space-y-4 rounded-card border border-card-border bg-card p-4 shadow-card sm:p-6">
                <h2 class="border-b border-border-subtle pb-3 font-headline-md font-bold text-primary">Identity &amp; Account Summary</h2>

                <dl class="space-y-3 text-body-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-outline">Customer Code</dt>
                        <dd class="break-words text-right font-data-mono font-bold text-primary">{{ $customer->customer_code }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-outline">Registration Source</dt>
                        <dd class="break-words text-right font-semibold text-secondary">{{ $customer->registration_source?->label() }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-outline">Preferred Contact</dt>
                        <dd class="break-words text-right font-semibold text-on-surface">{{ $customer->preferred_contact_method?->label() }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-outline">Alternate Mobile</dt>
                        <dd class="break-words text-right font-data-mono text-on-surface">{{ $customer->alternate_mobile_number ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-outline">Date of Birth</dt>
                        <dd class="break-words text-right font-data-mono text-on-surface">{{ $customer->date_of_birth?->format('d M Y') ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-outline">Registered On</dt>
                        <dd class="break-words text-right font-data-mono text-on-surface">{{ $customer->created_at?->format('d M Y, H:i') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-outline">Last Login</dt>
                        <dd class="break-words text-right font-data-mono text-on-surface">{{ $user->last_login_at?->format('d M Y, H:i') ?? 'Never' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="lg:col-span-7 space-y-6">
                <!-- Default Address Card -->
                <div class="space-y-3 rounded-card border border-card-border bg-card p-4 shadow-card sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle pb-3">
                        <h2 class="font-headline-md font-bold text-primary">Default Delivery Address</h2>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-admin.button variant="ghost" size="xs" icon="pin_drop" wire:click="setTab('addresses')">
                                All Addresses ({{ $addresses->count() }})
                            </x-admin.button>
                            @if ($customer->defaultAddress)
                                @can('update', $customer->defaultAddress)
                                    <x-admin.button variant="secondary" size="xs" icon="edit" wire:click="openEditAddressModal({{ $customer->defaultAddress->id }})">
                                        Edit Default
                                    </x-admin.button>
                                @endcan
                            @endif
                            @if (auth()->user()->can('manageAddresses', $customer) && auth()->user()->can('service-areas.link-customer-address'))
                                <x-admin.button variant="outline" size="xs" icon="add_location_alt" wire:click="openAddAddressModal">
                                    Add Address
                                </x-admin.button>
                            @endif
                        </div>
                    </div>

                    @if ($customer->defaultAddress)
                        @php
                            $defaultServiceable = $customer->defaultAddress->isServiceable();
                            $defaultUnlinked = $customer->defaultAddress->requiresServiceAreaReview();
                        @endphp
                        <div class="p-4 rounded-xl bg-surface-container-low/60 border border-border-subtle space-y-2">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-title-sm text-primary font-bold">{{ $customer->defaultAddress->displayLabel() }}</span>
                                    @if ($customer->defaultAddress->address_type)
                                        <x-admin.badge variant="neutral">{{ $customer->defaultAddress->address_type->label() }}</x-admin.badge>
                                    @endif
                                </div>
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <x-admin.badge variant="ready">Default</x-admin.badge>
                                    @if ($defaultServiceable)
                                        <x-admin.badge variant="new" :dot="true">Serviceable</x-admin.badge>
                                    @elseif ($defaultUnlinked)
                                        <x-admin.badge variant="assigned" :dot="true">Needs Review</x-admin.badge>
                                    @else
                                        <x-admin.badge variant="cancelled" :dot="true">Inactive Service Area</x-admin.badge>
                                    @endif
                                </div>
                            </div>
                            <p class="font-body-sm text-on-surface font-semibold">
                                {{ $customer->defaultAddress->recipient_name }} • <span class="font-data-mono">{{ $customer->defaultAddress->recipient_mobile }}</span>
                                @if ($customer->defaultAddress->alternate_mobile)
                                    <span class="text-outline font-normal">• Alt: <span class="font-data-mono">{{ $customer->defaultAddress->alternate_mobile }}</span></span>
                                @endif
                            </p>
                            <p class="font-body-sm text-on-surface-variant">{{ $customer->defaultAddress->formattedAddress() }}</p>
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-outline">
                                <span>City: <strong class="text-on-surface">{{ $customer->defaultAddress->city }}</strong></span>
                                @if ($customer->defaultAddress->area)
                                    <span>Area: <strong class="text-on-surface">{{ $customer->defaultAddress->area }}</strong></span>
                                @endif
                                <span>Pincode: <strong class="font-data-mono text-on-surface">{{ $customer->defaultAddress->pincode }}</strong></span>
                                @if ($customer->defaultAddress->landmark)
                                    <span>Landmark: <strong class="text-on-surface">{{ $customer->defaultAddress->landmark }}</strong></span>
                                @endif
                            </div>
                        </div>
                    @else
                        <x-admin.empty-state
                            icon="location_off"
                            title="No Default Address Saved"
                            description="Add a verified delivery address to prepare this customer for manual or online orders."
                        />
                    @endif
                </div>

                <!-- Future Integration Readiness -->
                <div class="space-y-3 rounded-card border border-card-border bg-card p-4 shadow-card sm:p-6">
                    <h2 class="font-headline-md font-bold text-primary">Linked Operations Modules</h2>
                    <p class="font-body-sm text-outline">
                        Phase 3 connects cleanly to future Orders, Payments, Wallet, and Support modules without duplicating customer identities.
                    </p>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-1">
                        @foreach ([
                            ['label' => 'Orders', 'icon' => 'receipt_long'],
                            ['label' => 'Payments & Refunds', 'icon' => 'payments'],
                            ['label' => 'Wallet & Referrals', 'icon' => 'account_balance_wallet'],
                            ['label' => 'Support & Wishlist', 'icon' => 'support_agent'],
                        ] as $futureModule)
                            <div class="p-3 rounded-xl bg-surface-container-low/40 border border-dashed border-outline-variant text-center space-y-1">
                                <span class="material-symbols-outlined text-[20px] text-outline">{{ $futureModule['icon'] }}</span>
                                <p class="font-label-sm text-primary font-semibold">{{ $futureModule['label'] }}</p>
                                <p class="text-[11px] text-outline">Awaiting Module</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Tab 2: Addresses -->
    @if ($tab === 'addresses')
        <div class="space-y-5 rounded-card border border-card-border bg-card p-4 shadow-card sm:p-6">
            <div class="flex flex-col justify-between gap-3 border-b border-border-subtle pb-3 sm:flex-row sm:items-center">
                <div>
                    <h2 class="font-headline-md font-bold text-primary">Saved Delivery Addresses</h2>
                    <p class="font-body-sm text-outline">Only one active default address is permitted per customer. Historical orders will store snapshots.</p>
                </div>

                @if (auth()->user()->can('manageAddresses', $customer) && auth()->user()->can('service-areas.link-customer-address'))
                    <x-admin.button variant="primary" size="sm" icon="add_location_alt" wire:click="openAddAddressModal">
                        Add Address
                    </x-admin.button>
                @endif
            </div>

            @if ($addresses->count() > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach ($addresses as $address)
                        @php
                            $addrServiceable = $address->isServiceable();
                            $addrUnlinked = $address->requiresServiceAreaReview();
                        @endphp
                        <div wire:key="cust-addr-{{ $address->id }}" class="rounded-xl border p-4 space-y-3 {{ $address->is_default ? 'border-secondary bg-surface-container-low/50' : 'border-border-subtle bg-surface-container-lowest' }}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="material-symbols-outlined text-[18px] text-secondary">{{ $address->address_type?->icon() ?? 'location_on' }}</span>
                                    <span class="font-title-sm text-primary font-bold">{{ $address->displayLabel() }}</span>
                                    @if ($address->address_type && strcasecmp($address->displayLabel(), $address->address_type->label()) !== 0)
                                        <x-admin.badge variant="neutral">{{ $address->address_type->label() }}</x-admin.badge>
                                    @elseif ($address->address_type && ! $address->address_label)
                                        <span class="text-xs text-outline">({{ $address->address_type->label() }})</span>
                                    @endif
                                    @if ($address->is_default)
                                        <x-admin.badge variant="ready">Default</x-admin.badge>
                                    @endif
                                    <x-admin.badge :variant="$address->is_active ? 'new' : 'neutral'">
                                        {{ $address->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                    @if ($addrServiceable)
                                        <x-admin.badge variant="ready" :dot="true">Serviceable</x-admin.badge>
                                    @elseif ($addrUnlinked)
                                        <x-admin.badge variant="assigned" :dot="true">Needs Review</x-admin.badge>
                                    @else
                                        <x-admin.badge variant="cancelled" :dot="true">Inactive Service Area</x-admin.badge>
                                    @endif
                                </div>

                                @can('update', $address)
                                    <div class="flex items-center gap-1 shrink-0">
                                        <x-admin.button variant="ghost" size="xs" icon="edit" wire:click="openEditAddressModal({{ $address->id }})" title="Edit address">
                                            Edit
                                        </x-admin.button>
                                        <x-admin.button variant="ghost" size="xs" icon="delete" wire:click="deleteAddress({{ $address->id }})" title="Delete address">
                                            Delete
                                        </x-admin.button>
                                    </div>
                                @endcan
                            </div>

                            <div class="text-body-sm space-y-1.5">
                                <p class="font-semibold text-on-surface">
                                    {{ $address->recipient_name }} • <span class="font-data-mono">{{ $address->recipient_mobile }}</span>
                                    @if ($address->alternate_mobile)
                                        <span class="text-outline font-normal">• Alt: <span class="font-data-mono">{{ $address->alternate_mobile }}</span></span>
                                    @endif
                                </p>
                                <p class="text-on-surface-variant">{{ $address->formattedAddress() }}</p>
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-outline">
                                    <span>City: <strong class="text-on-surface">{{ $address->city }}</strong></span>
                                    @if ($address->area)
                                        <span>Area: <strong class="text-on-surface">{{ $address->area }}</strong></span>
                                    @endif
                                    <span>Pincode: <strong class="font-data-mono text-on-surface">{{ $address->pincode }}</strong></span>
                                    @if ($address->landmark)
                                        <span>Landmark: <strong class="text-on-surface">{{ $address->landmark }}</strong></span>
                                    @endif
                                </div>
                                @if ($address->delivery_instructions)
                                    <p class="text-xs text-outline italic">Instructions: {{ $address->delivery_instructions }}</p>
                                @endif
                            </div>

                            @can('update', $address)
                                <div class="flex flex-wrap items-center gap-2 border-t border-border-subtle/70 pt-2">
                                    @if (! $address->is_default && $address->is_active)
                                        <x-admin.button variant="secondary" size="xs" wire:click="setDefaultAddress({{ $address->id }})">
                                            Set as Default
                                        </x-admin.button>
                                    @endif
                                    <x-admin.button variant="outline" size="xs" wire:click="toggleAddressActive({{ $address->id }})">
                                        {{ $address->is_active ? 'Mark Inactive' : 'Mark Active' }}
                                    </x-admin.button>
                                </div>
                            @endcan
                        </div>
                    @endforeach
                </div>
            @else
                <x-admin.empty-state
                    icon="pin_drop"
                    title="No Saved Addresses Yet"
                    description="Add this customer's Home, Work, or custom delivery locations."
                />
            @endif
        </div>
    @endif

    <!-- Tab 3: Preferences & Consent -->
    @if ($tab === 'preferences')
        <form wire:submit="savePreferences" class="bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-border-subtle pb-3">
                <div>
                    <h2 class="font-headline-md text-primary font-bold">Communication Preferences &amp; Consent</h2>
                    <p class="font-body-sm text-outline">Operational order notifications are managed separately from opt-in marketing consents.</p>
                </div>
                @if ($preference?->marketing_consent_updated_at)
                    <span class="font-data-mono text-xs text-outline">
                        Consent updated {{ $preference->marketing_consent_updated_at->format('d M Y, H:i') }}
                    </span>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="space-y-4">
                    <x-admin.select label="Preferred Channel" name="pref_channel" wire:model="pref_channel" :options="$channelOptions" icon="chat" />

                    <div class="p-4 rounded-xl bg-surface-container-low/50 border border-border-subtle space-y-2.5">
                        <p class="font-title-sm text-body-md text-primary font-bold">Operational Order Notifications</p>
                        <label class="flex items-center gap-2.5 text-body-sm">
                            <input type="checkbox" wire:model="pref_order_whatsapp" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                            <span>Order &amp; delivery updates via WhatsApp</span>
                        </label>
                        <label class="flex items-center gap-2.5 text-body-sm">
                            <input type="checkbox" wire:model="pref_order_sms" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                            <span>Order &amp; delivery updates via SMS</span>
                        </label>
                        <label class="flex items-center gap-2.5 text-body-sm">
                            <input type="checkbox" wire:model="pref_order_email" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                            <span>Invoices &amp; order receipts via Email</span>
                        </label>
                    </div>
                </div>

                <div class="space-y-4">
                    <div class="p-4 rounded-xl bg-surface-container-low/50 border border-border-subtle space-y-2.5">
                        <p class="font-title-sm text-body-md text-primary font-bold">Explicit Marketing Consent</p>
                        <label class="flex items-center gap-2.5 text-body-sm">
                            <input type="checkbox" wire:model="pref_marketing_whatsapp" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                            <span>Promotional harvest alerts via WhatsApp</span>
                        </label>
                        <label class="flex items-center gap-2.5 text-body-sm">
                            <input type="checkbox" wire:model="pref_marketing_sms" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                            <span>Promotional offers via SMS</span>
                        </label>
                        <label class="flex items-center gap-2.5 text-body-sm">
                            <input type="checkbox" wire:model="pref_marketing_email" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                            <span>Weekly farm newsletter via Email</span>
                        </label>
                    </div>

                    <x-admin.input
                        label="Default Delivery Instructions"
                        name="pref_delivery_instructions"
                        wire:model="pref_delivery_instructions"
                        placeholder="e.g. Ring bell once, leave crate at security..."
                    />
                </div>
            </div>

            @can('managePreferences', $customer)
                <div class="flex justify-end">
                    <x-admin.button type="submit" variant="primary" size="sm" icon="save">
                        Save Preferences
                    </x-admin.button>
                </div>
            @endcan
        </form>
    @endif

    <!-- Tab 4: Internal Notes (Staff-Only) -->
    @if ($tab === 'notes' && auth()->user()->can('viewNotes', $customer))
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            @can('createNotes', $customer)
                <form wire:submit="addNote" class="lg:col-span-5 bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4">
                    <div class="border-b border-border-subtle pb-3">
                        <h2 class="font-headline-md text-primary font-bold">Add Internal Note</h2>
                        <p class="font-body-sm text-outline">Strictly internal — never visible to customers.</p>
                    </div>

                    <x-admin.select label="Category" name="note_category" wire:model="note_category" :options="$noteCategoryOptions" icon="category" />

                    <div class="space-y-1.5">
                        <label for="note_body" class="block font-label-md text-on-surface font-semibold">Internal Note</label>
                        <textarea
                            id="note_body"
                            wire:model="note_body"
                            rows="4"
                            placeholder="Record address verification details, call context, or special service instructions..."
                            class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                        ></textarea>
                        @error('note_body')
                            <p class="text-body-sm text-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-admin.button type="submit" variant="primary" size="sm" icon="note_add">
                        Save Internal Note
                    </x-admin.button>
                </form>
            @endcan

            <div class="{{ auth()->user()->can('createNotes', $customer) ? 'lg:col-span-7' : 'lg:col-span-12' }} bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4">
                <div class="flex items-center justify-between border-b border-border-subtle pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Internal Notes History</h2>
                    <x-admin.badge variant="warning">Staff Only</x-admin.badge>
                </div>

                @if ($notes->count() > 0)
                    <div class="space-y-3">
                        @foreach ($notes as $note)
                            <div wire:key="cust-note-{{ $note->id }}" class="p-4 rounded-xl bg-surface-container-low/50 border border-border-subtle space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-admin.badge variant="assigned">{{ $note->category?->label() }}</x-admin.badge>
                                        <span class="font-semibold text-body-sm text-primary">{{ $note->author?->name ?? 'Staff' }}</span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-data-mono text-xs text-outline">{{ $note->created_at?->format('d M Y, H:i') }}</span>
                                        @can('createNotes', $customer)
                                            <button type="button" wire:click="deleteNote({{ $note->id }})" class="text-outline hover:text-error cursor-pointer" title="Archive note">
                                                <span class="material-symbols-outlined text-[16px]">delete</span>
                                            </button>
                                        @endcan
                                    </div>
                                </div>
                                <p class="font-body-sm text-on-surface whitespace-pre-line">{{ $note->note }}</p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state
                        icon="sticky_note_2"
                        title="No Internal Notes Yet"
                        description="Operational and support notes recorded by staff will appear here."
                    />
                @endif
            </div>
        </div>
    @endif

    <!-- Tab: Wallet -->
    @if ($tab === 'wallet' && $canViewWallet)
        <div class="space-y-6" data-testid="admin-customer-wallet">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5" data-testid="admin-wallet-summary">
            <x-admin.stat-card label="Balance" :value="'₹'.number_format($walletBalancePaise / 100, 2)" icon="account_balance_wallet" data-testid="admin-wallet-balance" />
            <x-admin.stat-card label="Cashback earned" :value="'₹'.number_format($walletSummary['cashback_earned_paise'] / 100, 2)" icon="redeem" data-testid="admin-wallet-cashback-earned" />
            <x-admin.stat-card label="Cashback reversed" :value="'₹'.number_format($walletSummary['cashback_reversed_paise'] / 100, 2)" icon="undo" data-testid="admin-wallet-cashback-reversed" />
            <x-admin.stat-card label="Spent from wallet" :value="'₹'.number_format($walletSummary['spent_paise'] / 100, 2)" icon="shopping_cart_checkout" data-testid="admin-wallet-spent" />
            <x-admin.stat-card label="Refunded to wallet" :value="'₹'.number_format($walletSummary['refunded_paise'] / 100, 2)" icon="currency_exchange" data-testid="admin-wallet-refunded" />
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-5 space-y-6">

                @can('wallet.adjust')
                    <form wire:submit="adjustWallet" class="bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4" data-testid="admin-wallet-adjust-form">
                        <div class="border-b border-border-subtle pb-3">
                            <h2 class="font-headline-md text-primary font-bold">Manual Adjustment</h2>
                            <p class="font-body-sm text-outline">Recorded in the wallet history and the audit log with your name and reason.</p>
                        </div>

                        <x-admin.select
                            label="Type"
                            name="wallet_adjust_type"
                            wire:model="wallet_adjust_type"
                            :options="['credit' => 'Credit (add money)', 'debit' => 'Debit (remove money)']"
                            icon="swap_vert"
                        />
                        <x-admin.input label="Amount (₹)" name="wallet_adjust_amount_rupees" wire:model="wallet_adjust_amount_rupees" placeholder="e.g. 100" />
                        <x-admin.input label="Reason" name="wallet_adjust_reason" wire:model="wallet_adjust_reason" placeholder="Why is this adjustment needed?" />

                        <x-admin.button type="submit" variant="primary" size="sm" icon="account_balance_wallet">
                            Record Adjustment
                        </x-admin.button>
                    </form>
                @endcan
            </div>

            <div class="lg:col-span-7 bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4">
                <h2 class="font-headline-md text-primary font-bold border-b border-border-subtle pb-3">Wallet History</h2>

                @forelse ($walletTransactions as $transaction)
                    <div wire:key="wallet-tx-{{ $transaction->id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border-subtle bg-surface-container-low/50 p-3" data-testid="admin-wallet-row">
                        <div>
                            <p class="font-semibold text-body-sm text-primary">
                                {{ $transaction->sourceLabel() }}
                                @if ($transaction->order !== null)
                                    · <a class="underline" href="{{ route('admin.orders.show', $transaction->order_id) }}">{{ $transaction->order->order_code }}</a>
                                @endif
                            </p>
                            <p class="text-xs text-outline">
                                {{ $transaction->created_at?->format('d M Y, H:i') }}
                                @if ($transaction->creator !== null) · {{ $transaction->creator->name }} @endif
                                @if (filled($transaction->displayNote())) · <span data-testid="admin-wallet-row-reason">{{ $transaction->displayNote() }}</span> @endif
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold {{ $transaction->isCredit() ? 'text-success' : 'text-error' }}">
                                {{ $transaction->isCredit() ? '+' : '−' }}₹{{ number_format($transaction->amount_paise / 100, 2) }}
                            </p>
                            <p class="text-xs text-outline">Balance ₹{{ number_format($transaction->balance_after_paise / 100, 2) }}</p>
                        </div>
                    </div>
                @empty
                    <x-admin.empty-state icon="account_balance_wallet" title="No Wallet Activity" description="Cashback, refunds and adjustments will appear here." />
                @endforelse
            </div>
        </div>
        </div>
    @endif

    <!-- Tab: Wishlist (read-only) -->
    @if ($tab === 'cart')
        <div class="bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4" data-testid="admin-customer-cart">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3">
                <h2 class="font-headline-md text-primary font-bold">Cart</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <x-admin.badge variant="assigned" data-testid="admin-cart-count">{{ $cartDistinctCount }} {{ $cartDistinctCount === 1 ? 'product' : 'products' }}</x-admin.badge>
                    <x-admin.badge variant="assigned" data-testid="admin-cart-qty">{{ $cartTotalQuantity }} qty</x-admin.badge>
                    <x-admin.badge variant="assigned" data-testid="admin-cart-subtotal">
                        ₹{{ number_format(((int) $cartSummary['purchasable_subtotal_paise']) / 100, 2) }}
                    </x-admin.badge>
                </div>
            </div>

            @if (($cartSummary['lines'] ?? []) === [] && ($cartGiftClaims ?? []) === [])
                <x-admin.empty-state
                    icon="shopping_cart"
                    title="No cart products"
                    description="This customer currently has no products in their cart."
                />
            @else
                @if ($cartSummary['unavailable_count'] > 0)
                    <x-admin.alert type="warning" title="Unavailable items">
                        {{ $cartSummary['unavailable_count'] }} {{ $cartSummary['unavailable_count'] === 1 ? 'item is' : 'items are' }} unavailable and excluded from the purchasable subtotal.
                    </x-admin.alert>
                @endif

                @if (($cartSummary['lines'] ?? []) !== [])
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[48rem] text-left text-body-sm">
                            <thead class="border-b border-border-subtle text-outline">
                                <tr>
                                    <th class="py-2 pr-3 font-semibold">Product</th>
                                    <th class="py-2 pr-3 font-semibold">Category</th>
                                    <th class="py-2 pr-3 font-semibold">Package</th>
                                    <th class="py-2 pr-3 font-semibold">Qty</th>
                                    <th class="py-2 pr-3 font-semibold">Price</th>
                                    <th class="py-2 pr-3 font-semibold">Line total</th>
                                    <th class="py-2 pr-3 font-semibold">Status</th>
                                    <th class="py-2 font-semibold">Added / Updated</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border-subtle">
                                @foreach ($cartSummary['lines'] as $cartLine)
                                    <tr wire:key="cart-{{ $cartLine['id'] }}" data-testid="admin-cart-row-{{ $cartLine['id'] }}">
                                        <td class="py-3 pr-3">
                                            <div class="flex items-center gap-3 min-w-0">
                                                @if ($cartLine['image_url'])
                                                    <img src="{{ $cartLine['image_url'] }}" alt="" class="h-12 w-12 rounded-lg object-cover shrink-0">
                                                @else
                                                    <div class="h-12 w-12 rounded-lg bg-surface-container-low flex items-center justify-center shrink-0">
                                                        <span class="material-symbols-outlined text-outline text-[20px]">image</span>
                                                    </div>
                                                @endif
                                                <div class="min-w-0">
                                                    <span class="font-semibold text-primary">{{ $cartLine['name'] }}</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3 pr-3 text-on-surface-variant">{{ $cartLine['category'] ?? '—' }}</td>
                                        <td class="py-3 pr-3 text-on-surface-variant">{{ $cartLine['package_label'] }}</td>
                                        <td class="py-3 pr-3 font-data-mono">{{ $cartLine['quantity'] }}</td>
                                        <td class="py-3 pr-3 font-data-mono font-semibold text-on-surface">
                                            @if ($cartLine['unit_price_paise'] !== null)
                                                ₹{{ number_format(((int) $cartLine['unit_price_paise']) / 100, 2) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="py-3 pr-3 font-data-mono font-semibold text-on-surface">
                                            @if ($cartLine['line_total_paise'] !== null)
                                                ₹{{ number_format(((int) $cartLine['line_total_paise']) / 100, 2) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="py-3 pr-3">
                                            <x-admin.badge :variant="$cartLine['is_purchasable'] ? 'ready' : 'danger'">
                                                {{ $cartLine['availability_label'] }}
                                            </x-admin.badge>
                                        </td>
                                        <td class="py-3 font-data-mono text-outline whitespace-nowrap">
                                            <div>{{ $cartLine['created_at_display'] ?? '—' }}</div>
                                            <div class="text-xs">Upd {{ $cartLine['updated_at_display'] ?? '—' }}</div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="space-y-3 border-t border-border-subtle pt-4" data-testid="admin-customer-cart-gifts">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-headline-sm font-bold text-primary">Claimed free gifts</h3>
                        <x-admin.badge variant="assigned" data-testid="admin-cart-gift-count">{{ count($cartGiftClaims) }}</x-admin.badge>
                    </div>
                    @if (($cartGiftClaims ?? []) === [])
                        <p class="text-body-sm text-outline">No free gifts claimed in this cart.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[40rem] text-left text-body-sm">
                                <thead class="border-b border-border-subtle text-outline">
                                    <tr>
                                        <th class="py-2 pr-3 font-semibold">Gift</th>
                                        <th class="py-2 pr-3 font-semibold">Rule / threshold</th>
                                        <th class="py-2 pr-3 font-semibold">Package</th>
                                        <th class="py-2 pr-3 font-semibold">Qty</th>
                                        <th class="py-2 pr-3 font-semibold">Price</th>
                                        <th class="py-2 font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border-subtle">
                                    @foreach ($cartGiftClaims as $giftClaim)
                                        <tr wire:key="cart-gift-{{ $giftClaim['id'] }}" data-testid="admin-cart-gift-row-{{ $giftClaim['id'] }}">
                                            <td class="py-3 pr-3 font-semibold text-primary">{{ $giftClaim['display_name'] }}</td>
                                            <td class="py-3 pr-3 text-on-surface-variant">
                                                {{ $giftClaim['rule_name'] ?? '—' }}
                                                · ₹{{ number_format($giftClaim['threshold_rupees'], 0) }}
                                            </td>
                                            <td class="py-3 pr-3 text-on-surface-variant">{{ $giftClaim['package_label'] }}</td>
                                            <td class="py-3 pr-3 font-data-mono">{{ $giftClaim['quantity'] }}</td>
                                            <td class="py-3 pr-3 font-data-mono font-semibold">₹0.00</td>
                                            <td class="py-3">
                                                <x-admin.badge :variant="$giftClaim['status'] === 'claimed' ? 'ready' : 'warning'">
                                                    {{ $giftClaim['status_label'] }}
                                                </x-admin.badge>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    @if ($tab === 'wishlist')
        <div class="bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4" data-testid="admin-customer-wishlist">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3">
                <h2 class="font-headline-md text-primary font-bold">Wishlist</h2>
                <x-admin.badge variant="assigned" data-testid="admin-wishlist-count">{{ $wishlistCount }} {{ $wishlistCount === 1 ? 'product' : 'products' }}</x-admin.badge>
            </div>

            @if ($wishlistItems->isEmpty())
                <x-admin.empty-state
                    icon="favorite"
                    title="No wishlist products"
                    description="This customer has not added any products to their wishlist yet."
                />
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[40rem] text-left text-body-sm">
                        <thead class="border-b border-border-subtle text-outline">
                            <tr>
                                <th class="py-2 pr-3 font-semibold">Product</th>
                                <th class="py-2 pr-3 font-semibold">Category</th>
                                <th class="py-2 pr-3 font-semibold">Package</th>
                                <th class="py-2 pr-3 font-semibold">Price</th>
                                <th class="py-2 font-semibold">Added</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-subtle">
                            @foreach ($wishlistItems as $wishlistItem)
                                @php
                                    $product = $wishlistItem->product;
                                    $imageUrl = $product?->primaryImage?->path
                                        ? $media->urlFor($product->primaryImage->path)
                                        : null;
                                    $defaultPackage = $product?->packages
                                        ?->firstWhere('is_default', true)
                                        ?? $product?->packages?->first();
                                    $packageLabel = $defaultPackage
                                        ? (method_exists($defaultPackage, 'label')
                                            ? $defaultPackage->label()
                                            : trim(($defaultPackage->quantity ?? '').' '.($defaultPackage->unit_of_measure?->value ?? $defaultPackage->unit_of_measure ?? '')))
                                        : ($product ? trim(($product->unit_quantity ?? '').' '.($product->unit_of_measure?->value ?? '')) : null);
                                    $pricePaise = $defaultPackage?->selling_price_paise ?? $product?->selling_price_paise;
                                    $isPublishable = $product
                                        && $product->is_active
                                        && ($product->category?->is_active ?? false);
                                @endphp
                                <tr wire:key="wishlist-{{ $wishlistItem->id }}" data-testid="admin-wishlist-row-{{ $wishlistItem->id }}">
                                    <td class="py-3 pr-3">
                                        <div class="flex items-center gap-3 min-w-0">
                                            @if ($imageUrl)
                                                <img src="{{ $imageUrl }}" alt="" class="h-12 w-12 rounded-lg object-cover shrink-0">
                                            @else
                                                <div class="h-12 w-12 rounded-lg bg-surface-container-low flex items-center justify-center shrink-0">
                                                    <span class="material-symbols-outlined text-outline text-[20px]">image</span>
                                                </div>
                                            @endif
                                            <div class="min-w-0">
                                                @if ($product)
                                                    <a href="{{ route('admin.products.show', $product) }}" class="font-semibold text-primary hover:underline" wire:navigate>
                                                        {{ $product->name }}
                                                    </a>
                                                    @unless ($isPublishable)
                                                        <p class="text-xs text-outline">Unavailable / unpublished</p>
                                                    @endunless
                                                @else
                                                    <span class="font-semibold text-on-surface">Product unavailable</span>
                                                    <p class="text-xs text-outline">This product is no longer available.</p>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3 pr-3 text-on-surface-variant">{{ $product?->category?->name ?? '—' }}</td>
                                    <td class="py-3 pr-3 text-on-surface-variant">{{ $packageLabel ?: '—' }}</td>
                                    <td class="py-3 pr-3 font-data-mono font-semibold text-on-surface">
                                        @if ($pricePaise !== null)
                                            ₹{{ number_format(((int) $pricePaise) / 100, 2) }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="py-3 font-data-mono text-outline whitespace-nowrap">
                                        {{ $wishlistItem->created_at?->format('d M Y') ?? '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <!-- Tab: Referral -->
    @if ($tab === 'referral' && $referralPanel !== null)
        <div class="space-y-6" data-testid="admin-customer-referral">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-admin.stat-card label="Referral code" :value="$referralPanel['code'] ?? '—'" icon="group_add" data-testid="admin-referral-code" />
                <x-admin.stat-card label="Friends referred" :value="(string) $referralPanel['referred']->count()" icon="diversity_3" data-testid="admin-referral-count" />
                <x-admin.stat-card label="Rewards earned" :value="'₹'.number_format($referralPanel['earned_paise'] / 100, 2)" icon="redeem" data-testid="admin-referral-earned" />
            </div>

            <div class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3 sm:p-6">
                <h3 class="font-headline-md text-primary font-bold">Referred by</h3>
                @if ($referralPanel['referred_by'] !== null)
                    <p class="text-body-md" data-testid="admin-referral-referred-by">
                        {{ $referralPanel['referred_by']->referrer?->name }}
                        · {{ $referralPanel['referred_by']->code_used }}
                        · <x-admin.badge :variant="$referralPanel['referred_by']->status->badgeVariant()" :dot="true">{{ $referralPanel['referred_by']->status->label() }}</x-admin.badge>
                    </p>
                @else
                    <p class="text-body-sm text-outline" data-testid="admin-referral-none">This customer was not referred.</p>
                @endif
            </div>

            <div class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3 sm:p-6">
                <h3 class="font-headline-md text-primary font-bold">Referred friends</h3>
                @forelse ($referralPanel['referred'] as $referral)
                    <div wire:key="customer-referral-{{ $referral->id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border-subtle bg-surface-container-low/50 p-3" data-testid="admin-referral-row">
                        <div>
                            @if ($referral->referredUser?->customerProfile)
                                <a class="font-semibold text-primary underline" href="{{ route('admin.customers.show', $referral->referredUser->customerProfile->id) }}">{{ $referral->referredUser->name }}</a>
                            @else
                                <span class="font-semibold text-primary">{{ $referral->referredUser?->name }}</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-3">
                            <x-admin.badge :variant="$referral->status->badgeVariant()" :dot="true">{{ $referral->status->label() }}</x-admin.badge>
                            @if ($referral->status === \App\Enums\ReferralStatus::Rewarded)
                                <span class="font-data-mono">₹{{ number_format($referral->referrer_reward_paise / 100, 2) }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-body-sm text-outline">This customer has not referred anyone yet.</p>
                @endforelse
            </div>
        </div>
    @endif

    <!-- Tab: Activity & Linked Modules -->
    @if ($tab === 'activity')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-7 bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4">
                <h2 class="font-headline-md text-primary font-bold border-b border-border-subtle pb-3">Customer Account Activity</h2>

                @if ($auditLogs->count() > 0)
                    <div class="space-y-3">
                        @foreach ($auditLogs as $entry)
                            <div wire:key="cust-audit-{{ $entry->id }}" class="p-3 rounded-lg bg-surface-container-low/50 border border-border-subtle text-body-sm space-y-1">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-data-mono font-semibold text-primary">{{ $entry->action }}</span>
                                    <span class="font-data-mono text-xs text-outline">{{ $entry->created_at?->format('d M Y, H:i') }}</span>
                                </div>
                                <p class="text-on-surface-variant">
                                    Actor: <span class="font-semibold">{{ $entry->actor?->name ?? 'System' }}</span>
                                    @if ($entry->reason)
                                        — "{{ $entry->reason }}"
                                    @endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state icon="history" title="No Audit Activity Yet" description="Profile updates, address changes, and status events will be listed here." />
                @endif
            </div>

            <div class="lg:col-span-5 bg-card rounded-card border border-card-border p-4 sm:p-6 shadow-card space-y-4">
                <h2 class="font-headline-md text-primary font-bold border-b border-border-subtle pb-3">Future Operations History</h2>
                <p class="font-body-sm text-outline">Empty until Orders, Finance, Wallet, and Support phases are implemented:</p>
                <div class="space-y-2.5">
                    <button type="button" wire:click="setTab('wishlist')" class="flex w-full flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed border-outline-variant bg-surface-container-low/40 p-3 text-left text-body-sm hover:bg-surface-container-low">
                        <span class="min-w-0 font-semibold text-primary">Wishlist</span>
                        <x-admin.badge class="shrink-0" variant="assigned">{{ $wishlistCount }}</x-admin.badge>
                    </button>
                    <button type="button" wire:click="setTab('cart')" class="flex w-full flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed border-outline-variant bg-surface-container-low/40 p-3 text-left text-body-sm hover:bg-surface-container-low">
                        <span class="min-w-0 font-semibold text-primary">Cart</span>
                        <x-admin.badge class="shrink-0" variant="assigned">{{ $cartDistinctCount }}</x-admin.badge>
                    </button>
                    @foreach (['Orders & Delivery Snapshots', 'Payments, Invoices & Refunds', 'Wallet, Cashback & Referrals', 'Support Tickets'] as $futureItem)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed border-outline-variant bg-surface-container-low/40 p-3 text-body-sm">
                            <span class="min-w-0 font-semibold text-primary">{{ $futureItem }}</span>
                            <x-admin.badge class="shrink-0" variant="neutral">Phase 4+</x-admin.badge>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <!-- Add / Edit Address Modal -->
    <x-admin.modal name="customer-address-modal" :title="$editingAddressId ? 'Edit Delivery Address' : 'Add Delivery Address'" maxWidth="2xl">
        <form wire:submit="saveAddress" class="space-y-4">
            @if ($editingHasInactiveServiceArea)
                <x-admin.alert type="warning" title="Inactive, please re-select.">
                    <p>
                        Previously linked location (<strong>{{ $editingSnapshotSummary }}</strong>) is currently inactive or unavailable.
                        You may update non-location fields while keeping this address unserviceable, or select an active City, Area, and Pincode below to restore serviceability.
                    </p>
                </x-admin.alert>
            @elseif ($editingIsLegacyUnlinked)
                <x-admin.alert type="info" title="Legacy Unlinked Address — Needs Review">
                    <p>
                        Saved snapshot: <strong>{{ $editingSnapshotSummary }}</strong>.
                        You may update non-location details without linking, or select an active City, Area, and Pincode below to link this address to a service area.
                    </p>
                </x-admin.alert>
            @endif

            @php
                $canLinkServiceArea = auth()->user()->can('service-areas.link-customer-address');
                $locationFieldsRequired = ! $editingAddressId || ($canLinkServiceArea && ! $editingIsLegacyUnlinked && ! $editingHasInactiveServiceArea);
            @endphp

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-admin.select label="Address Type" name="addr_type" wire:model="addr_type" :options="$addressTypeOptions" icon="home" />
                <x-admin.input label="Custom Label" name="addr_label" wire:model="addr_label" placeholder="e.g. Home, Parents' Villa" />
                <x-admin.input label="Recipient Name" name="addr_recipient_name" wire:model="addr_recipient_name" required />
                <x-admin.input label="Recipient Mobile" name="addr_recipient_mobile" wire:model="addr_recipient_mobile" required />
                <x-admin.select
                    label="City (Serviceable)"
                    name="addr_city_id"
                    wire:model.live="addr_city_id"
                    :options="$serviceableCities"
                    placeholder="Select Active City"
                    icon="location_city"
                    :disabled="! $canLinkServiceArea"
                    :required="$locationFieldsRequired"
                />
                <x-admin.select
                    label="Area / Locality"
                    name="addr_area_id"
                    wire:model.live="addr_area_id"
                    :options="$serviceableAreas"
                    :placeholder="$addr_city_id ? 'Select Active Area' : 'Select City First'"
                    icon="near_me"
                    :disabled="! $canLinkServiceArea || ! $addr_city_id"
                    :required="$locationFieldsRequired"
                />
                <x-admin.select
                    label="Serviceable Pincode"
                    name="addr_service_area_id"
                    wire:model="addr_service_area_id"
                    :options="$serviceablePincodes"
                    :placeholder="$addr_area_id ? 'Select Pincode' : 'Select Area First'"
                    icon="pin_drop"
                    :disabled="! $canLinkServiceArea || ! $addr_area_id"
                    :required="$locationFieldsRequired"
                />
                <x-admin.input label="Alternate Mobile" name="addr_alternate_mobile" wire:model="addr_alternate_mobile" />
                <div class="sm:col-span-2">
                    <x-admin.input label="Address Line 1" name="addr_line_1" wire:model="addr_line_1" required />
                </div>
                <x-admin.input label="Address Line 2" name="addr_line_2" wire:model="addr_line_2" />
                <x-admin.input label="Landmark" name="addr_landmark" wire:model="addr_landmark" />
                <div class="sm:col-span-2">
                    <x-admin.input label="Delivery Instructions" name="addr_delivery_instructions" wire:model="addr_delivery_instructions" />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-6 pt-1">
                <label class="inline-flex items-center gap-2 text-body-sm">
                    <input type="checkbox" wire:model="addr_is_default" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                    <span class="font-semibold text-primary">Set as default delivery address</span>
                </label>
                <label class="inline-flex items-center gap-2 text-body-sm">
                    <input type="checkbox" wire:model="addr_is_active" class="h-4 w-4 rounded border-outline-variant text-secondary" />
                    <span>Address is active</span>
                </label>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-border-subtle">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'customer-address-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm" icon="save">Save Address</x-admin.button>
            </div>
        </form>
    </x-admin.modal>
</div>
