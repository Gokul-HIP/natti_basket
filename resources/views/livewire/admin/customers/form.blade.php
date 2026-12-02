<div class="space-y-6">
    <x-admin.page-header
        :title="$isEditing ? 'Edit Customer' : 'Add New Customer'"
        :subtitle="$isEditing ? 'Update customer personal details, classification, and preferred communication channel.' : 'Create a centralized customer account on the shared users table with zero plaintext password handling.'"
        :breadcrumbs="[
            ['label' => 'Sales Management'],
            ['label' => 'Customers', 'url' => route('admin.customers.index')],
            ['label' => $isEditing ? 'Edit Customer' : 'Add Customer'],
        ]"
    >
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.customers.index')" wire:navigate>
            Back to Directory
        </x-admin.button>
    </x-admin.page-header>

    @if (! $isEditing)
        <x-admin.alert type="info" title="Secure Customer Onboarding">
            Accounts created with <strong>Pending Activation</strong> receive a secure password setup link via notification. Customer accounts receive the dedicated <code>Customer</code> role with zero administrative access.
        </x-admin.alert>
    @endif

    <form wire:submit="save" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Personal Information -->
            <div class="lg:col-span-7 bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-5">
                <div class="border-b border-[#dde5df] pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Personal Information</h2>
                    <p class="font-body-sm text-outline">Shared authentication identity and contact numbers.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <x-admin.input label="Full Name" name="name" wire:model="name" icon="person" placeholder="e.g. Ravi Kumar" required />
                    </div>

                    <x-admin.input label="Email Address" name="email" type="email" wire:model="email" icon="mail" placeholder="ravi@example.com" required />
                    <x-admin.input label="Primary Mobile Number" name="mobile_number" wire:model="mobile_number" icon="call" placeholder="+91 98450 12345" required />
                    <x-admin.input label="Alternate Mobile Number" name="alternate_mobile_number" wire:model="alternate_mobile_number" icon="phone_in_talk" placeholder="Optional" />
                    <x-admin.input label="Date of Birth" name="date_of_birth" type="date" wire:model="date_of_birth" icon="cake" />
                </div>
            </div>

            <!-- Customer Information -->
            <div class="lg:col-span-5 bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
                <div class="border-b border-[#dde5df] pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Customer Classification</h2>
                    <p class="font-body-sm text-outline">Customer segment, origin channel, and account lifecycle.</p>
                </div>

                @if ($isEditing)
                    <div class="p-3 rounded-lg bg-surface-container-low flex items-center justify-between text-body-sm">
                        <span class="text-outline">Customer Code (Immutable)</span>
                        <span class="font-data-mono font-bold text-primary">{{ $customerProfile?->customer_code }}</span>
                    </div>
                @endif

                <x-admin.select label="Customer Type" name="customer_type" wire:model="customer_type" :options="$typeOptions" icon="workspace_premium" />
                <x-admin.select label="Registration Source" name="registration_source" wire:model="registration_source" :options="$sourceOptions" icon="campaign" />
                <x-admin.select label="Preferred Contact Method" name="preferred_contact_method" wire:model="preferred_contact_method" :options="$channelOptions" icon="chat" />

                @if (! $isEditing)
                    <x-admin.select label="Initial Account Status" name="account_status" wire:model="account_status" :options="$statusOptions" icon="verified_user" />
                @else
                    <div class="p-3 rounded-lg bg-surface-container-low/60 border border-[#dde5df] text-body-sm flex items-center justify-between">
                        <span class="text-outline">Account Status</span>
                        <x-admin.badge :variant="$customerProfile->resolvedStatus()->badgeVariant()">
                            {{ $customerProfile->resolvedStatus()->label() }}
                        </x-admin.badge>
                    </div>
                @endif
            </div>
        </div>

        @if (! $isEditing)
            <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-5">
                <div class="flex items-center justify-between gap-4 border-b border-[#dde5df] pb-3">
                    <div>
                        <h2 class="font-headline-md text-primary font-bold">Initial Delivery Address (Optional)</h2>
                        <p class="font-body-sm text-outline">Add a primary delivery address now, or add multiple addresses later from Customer Details.</p>
                    </div>

                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" wire:model.live="addInitialAddress" class="h-4 w-4 rounded border-[#c1c8c2] text-secondary focus:ring-secondary/30" />
                        <span class="font-label-md font-semibold text-primary">Include initial address</span>
                    </label>
                </div>

                @if ($addInitialAddress)
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <x-admin.select label="Address Type" name="address_type" wire:model="address_type" :options="$addressTypeOptions" icon="home" />
                        <x-admin.input label="Custom Label" name="address_label" wire:model="address_label" icon="label" placeholder="e.g. Home, Parents' Villa" />
                        <x-admin.input label="Recipient Name" name="recipient_name" wire:model="recipient_name" icon="person" required />
                        <x-admin.input label="Recipient Mobile" name="recipient_mobile" wire:model="recipient_mobile" icon="phone_iphone" required />
                        <x-admin.input label="Alternate Mobile" name="address_alternate_mobile" wire:model="address_alternate_mobile" icon="phone_in_talk" placeholder="Optional" />
                        <x-admin.select label="City (Serviceable)" name="address_city_id" wire:model.live="address_city_id" :options="$serviceableCities" placeholder="Select Active City" icon="location_city" required />
                        <x-admin.select label="Area / Locality" name="address_area_id" wire:model.live="address_area_id" :options="$serviceableAreas" :placeholder="$address_city_id ? 'Select Active Area' : 'Select City First'" icon="near_me" :disabled="! $address_city_id" required />
                        <x-admin.select label="Serviceable Pincode" name="address_service_area_id" wire:model="address_service_area_id" :options="$serviceablePincodes" :placeholder="$address_area_id ? 'Select Pincode' : 'Select Area First'" icon="pin_drop" :disabled="! $address_area_id" required />
                        <div class="sm:col-span-2">
                            <x-admin.input label="Address Line 1" name="address_line_1" wire:model="address_line_1" icon="home_pin" placeholder="House / Flat #, Street" required />
                        </div>
                        <x-admin.input label="Address Line 2" name="address_line_2" wire:model="address_line_2" placeholder="Building / Phase (Optional)" />
                        <x-admin.input label="Landmark" name="landmark" wire:model="landmark" placeholder="Near park or junction" />
                        <x-admin.input label="Delivery Instructions" name="delivery_instructions" wire:model="delivery_instructions" placeholder="Gate code, drop notes..." />
                    </div>
                @endif
            </div>
        @endif

        <div class="flex items-center justify-end gap-3">
            <x-admin.button variant="outline" :href="route('admin.customers.index')" wire:navigate>Cancel</x-admin.button>
            <x-admin.button type="submit" variant="primary" icon="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ $isEditing ? 'Save Customer Changes' : 'Create Customer Account' }}</span>
                <span wire:loading wire:target="save">Saving...</span>
            </x-admin.button>
        </div>
    </form>
</div>
