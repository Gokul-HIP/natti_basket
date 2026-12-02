<div class="space-y-6">
    <x-admin.page-header
        title="Customer Address Directory"
        subtitle="Centralized delivery address book linked with City → Area → Service Area serviceability."
        :breadcrumbs="[['label' => 'Sales Management'], ['label' => 'Customer Addresses']]"
    >
        <x-admin.button variant="outline" size="md" icon="group" :href="route('admin.customers.index')" wire:navigate>
            Customer Directory
        </x-admin.button>
    </x-admin.page-header>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <x-admin.stat-card label="Total Saved Addresses" :value="(string) $totalAddresses" icon="pin_drop" />
        <x-admin.stat-card label="Active Addresses" :value="(string) $activeAddresses" badge="Active" badge-variant="ready" />
        <x-admin.stat-card label="Default Addresses" :value="(string) $defaultAddresses" badge="Primary" badge-variant="new" />
    </div>

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-4 shadow-botanical">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
            <x-admin.input
                wire:model.live.debounce.300ms="search"
                icon="search"
                placeholder="Search customer, recipient, pincode, street..."
                aria-label="Search customer addresses"
            />
            <x-admin.select wire:model.live="cityFilter" :options="$cityOptions" placeholder="All Cities" icon="location_city" />
            <x-admin.select wire:model.live="typeFilter" :options="$typeOptions" placeholder="All Types" icon="home" />
            <x-admin.select
                wire:model.live="statusFilter"
                :options="['active' => 'Active Only', 'inactive' => 'Inactive Only', 'default' => 'Default Addresses']"
                placeholder="All Statuses"
                icon="filter_list"
            />
        </div>
    </div>

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
        @if ($addresses->count() > 0)
            <x-admin.table :headers="['Customer', 'Label / Type', 'Recipient', 'Address & Landmark', 'City / Pincode', 'Status', ['label' => 'Action', 'class' => 'text-right']]">
                @foreach ($addresses as $address)
                    <tr wire:key="addr-dir-{{ $address->id }}" class="hover:bg-surface transition-colors">
                        <td class="py-3 px-3 whitespace-nowrap">
                            @if ($address->customerProfile)
                                <a href="{{ route('admin.customers.show', ['customer' => $address->customerProfile, 'tab' => 'addresses']) }}" wire:navigate class="font-semibold text-primary hover:text-secondary block">
                                    {{ $address->customerProfile->user?->name }}
                                </a>
                                <span class="font-data-mono text-xs text-outline">{{ $address->customerProfile->customer_code }}</span>
                            @endif
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap">
                            <span class="font-semibold text-on-surface">{{ $address->displayLabel() }}</span>
                            @if ($address->is_default)
                                <div class="mt-0.5"><x-admin.badge variant="ready">Default</x-admin.badge></div>
                            @endif
                        </td>
                        <td class="py-3 px-3">
                            <div class="font-semibold text-on-surface">{{ $address->recipient_name }}</div>
                            <div class="font-data-mono text-xs text-outline">{{ $address->recipient_mobile }}</div>
                        </td>
                        <td class="py-3 px-3 text-body-sm text-on-surface-variant max-w-xs">
                            {{ $address->formattedAddress() }}
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap">
                            <div class="font-semibold text-primary">{{ $address->city }}</div>
                            <div class="font-data-mono text-xs text-outline">{{ $address->area ? $address->area.' • ' : '' }}{{ $address->pincode }}</div>
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap">
                            <div class="flex flex-wrap items-center gap-1">
                                <x-admin.badge :variant="$address->is_active ? 'new' : 'neutral'">
                                    {{ $address->is_active ? 'Active' : 'Inactive' }}
                                </x-admin.badge>
                                @if ($address->isServiceable())
                                    <x-admin.badge variant="ready" :dot="true">Serviceable</x-admin.badge>
                                @elseif ($address->requiresServiceAreaReview())
                                    <x-admin.badge variant="assigned" :dot="true">Needs Review</x-admin.badge>
                                @else
                                    <x-admin.badge variant="cancelled" :dot="true">Inactive Area</x-admin.badge>
                                @endif
                            </div>
                        </td>
                        <td class="py-3 px-3 text-right whitespace-nowrap">
                            @if (! $address->is_default && $address->is_active)
                                @can('update', $address)
                                    <x-admin.button variant="secondary" size="xs" wire:click="setDefault({{ $address->id }})">
                                        Set Default
                                    </x-admin.button>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            <x-admin.pagination :paginator="$addresses" />
        @else
            <x-admin.empty-state
                icon="location_off"
                title="No Saved Customer Addresses"
                description="Addresses added during customer creation or from Customer Details will appear here."
            />
        @endif
    </div>
</div>
