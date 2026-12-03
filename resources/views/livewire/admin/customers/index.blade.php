<div class="space-y-6">
    <x-admin.page-header
        title="Customer Directory"
        subtitle="Centralized customer accounts, registration channels, saved address counts, and account lifecycle."
        :breadcrumbs="[['label' => 'Sales Management'], ['label' => 'Customers']]"
    >
        <x-admin.button variant="outline" size="md" icon="pin_drop" :href="route('admin.customer-addresses.index')" wire:navigate>
            All Addresses
        </x-admin.button>

        @can('customers.create')
            <x-admin.button variant="primary" size="md" icon="person_add" :href="route('admin.customers.create')" wire:navigate>
                Add New Customer
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    @if (session('customer_setup_url'))
        <x-admin.alert type="warning" title="Development Mode (Mail Driver: log) — Customer Activation Link">
            <p>
                Activation email for <strong>{{ session('customer_setup_email') }}</strong> was written to the application log.
                One-time setup link:
            </p>
            <p class="mt-2 font-data-mono text-xs break-all bg-surface-container-lowest p-2 rounded border border-border-subtle">
                {{ session('customer_setup_url') }}
            </p>
        </x-admin.alert>
    @endif

    <!-- Summary KPI Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-admin.stat-card label="Total Customers" :value="(string) $stats['total']" icon="groups" caption="Shared identity directory" />
        <x-admin.stat-card label="Active Accounts" :value="(string) $stats['active']" badge="Active" badge-variant="ready" caption="Eligible for storefront sign-in" />
        <x-admin.stat-card label="Pending Activation" :value="(string) $stats['pending']" badge="Setup Link" badge-variant="preparing" caption="Awaiting password setup" />
        <x-admin.stat-card label="Inactive / Suspended" :value="(string) $stats['restricted']" badge="Blocked" badge-variant="danger" caption="Authentication blocked" />
    </div>

    <!-- Filters Bar -->
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-3">
            <div class="xl:col-span-2">
                <x-admin.input
                    wire:model.live.debounce.400ms="search"
                    icon="search"
                    placeholder="Search code, name, email, mobile..."
                    aria-label="Search customers"
                />
            </div>

            <x-admin.select
                wire:model.live="statusFilter"
                :options="$statusOptions"
                placeholder="All Statuses"
                icon="verified_user"
                aria-label="Filter by status"
            />

            <x-admin.select
                wire:model.live="sourceFilter"
                :options="$sourceOptions"
                placeholder="All Sources"
                icon="campaign"
                aria-label="Filter by source"
            />

            <x-admin.input
                type="date"
                wire:model.live="registeredFrom"
                aria-label="Registered from date"
                title="Registered from"
            />

            <div class="flex items-center gap-2">
                <div class="flex-1">
                    <x-admin.input
                        type="date"
                        wire:model.live="registeredTo"
                        aria-label="Registered to date"
                        title="Registered to"
                    />
                </div>
                @if ($search || $statusFilter || $sourceFilter || $typeFilter || $registeredFrom || $registeredTo)
                    <x-admin.button variant="ghost" size="sm" icon="filter_alt_off" wire:click="resetFilters" title="Clear filters" />
                @endif
            </div>
        </div>
    </div>

    <!-- Loading Indicator -->
    <div wire:loading.flex wire:target="search,statusFilter,sourceFilter,typeFilter,registeredFrom,registeredTo,sortBy" class="items-center">
        <x-admin.loading-state label="Filtering customer records..." />
    </div>

    <!-- Directory Table -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        @if ($customers->count() > 0)
            <x-admin.table>
                <x-slot:head>
                    <th class="py-2.5 px-2 xl:px-2.5">
                        <button type="button" wire:click="sortBy('customer_code')" class="inline-flex items-center gap-0.5 uppercase cursor-pointer hover:text-primary">
                            <span>Code</span>
                            <span class="material-symbols-outlined text-[14px]">unfold_more</span>
                        </button>
                    </th>
                    <th class="py-2.5 px-2 xl:px-2.5">
                        <button type="button" wire:click="sortBy('name')" class="inline-flex items-center gap-0.5 uppercase cursor-pointer hover:text-primary">
                            <span>Customer</span>
                            <span class="material-symbols-outlined text-[14px]">unfold_more</span>
                        </button>
                    </th>
                    <th class="py-2.5 px-2 xl:px-2.5">Mobile</th>
                    <th class="py-2.5 px-2 xl:px-2.5">Source &amp; Type</th>
                    <th class="py-2.5 px-2 text-center">Addresses</th>
                    <th class="py-2.5 px-2 xl:px-2.5">Status</th>
                    <th class="py-2.5 px-2 xl:px-2.5">
                        <button type="button" wire:click="sortBy('created_at')" class="inline-flex items-center gap-0.5 uppercase cursor-pointer hover:text-primary">
                            <span>Registered</span>
                            <span class="material-symbols-outlined text-[14px]">unfold_more</span>
                        </button>
                    </th>
                    <th class="py-2.5 px-2 xl:px-2.5">
                        <button type="button" wire:click="sortBy('last_login_at')" class="inline-flex items-center gap-0.5 uppercase cursor-pointer hover:text-primary">
                            <span>Last Login</span>
                            <span class="material-symbols-outlined text-[14px]">unfold_more</span>
                        </button>
                    </th>
                    <th class="py-2.5 px-2 xl:px-2.5 text-right">Actions</th>
                </x-slot:head>

                @foreach ($customers as $customer)
                    @php
                        $user = $customer->user;
                        $status = $customer->resolvedStatus();
                        $source = $customer->registration_source;
                    @endphp
                    <tr wire:key="customer-row-{{ $customer->id }}" class="hover:bg-surface transition-colors">
                        <td class="py-3 px-2 xl:px-2.5 font-data-mono font-bold text-primary whitespace-nowrap">
                            {{ $customer->customer_code }}
                        </td>
                        <td class="py-3 px-2 xl:px-2.5">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-full bg-surface-container-low text-primary-container font-bold text-xs flex items-center justify-center shrink-0">
                                    {{ $user?->initials() ?? 'CU' }}
                                </div>
                                <div class="min-w-0 max-w-[155px] xl:max-w-[185px]">
                                    <a href="{{ route('admin.customers.show', $customer) }}" wire:navigate class="font-semibold text-primary hover:text-secondary truncate block">
                                        {{ $user?->name }}
                                    </a>
                                    <span class="text-outline text-body-sm truncate block">{{ $user?->email }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="py-3 px-2 xl:px-2.5 font-data-mono text-on-surface whitespace-nowrap">
                            {{ $user?->mobile_number ?? '—' }}
                        </td>
                        <td class="py-3 px-2 xl:px-2.5 whitespace-nowrap">
                            <div class="flex flex-col gap-0.5">
                                <span class="inline-flex items-center gap-1 text-body-sm font-semibold text-secondary">
                                    <span class="material-symbols-outlined text-[14px]">{{ $source?->icon() ?? 'person' }}</span>
                                    {{ $source?->label() ?? 'Admin' }}
                                </span>
                                <span class="text-xs text-outline">{{ $customer->customer_type?->label() ?? 'Retail' }}</span>
                            </div>
                        </td>
                        <td class="py-3 px-2 text-center whitespace-nowrap">
                            <a href="{{ route('admin.customers.show', ['customer' => $customer, 'tab' => 'addresses']) }}" wire:navigate class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-surface-container-low text-primary font-data-mono font-semibold text-xs hover:bg-surface-container">
                                <span class="material-symbols-outlined text-[14px] text-secondary">pin_drop</span>
                                {{ $customer->addresses_count }}
                            </a>
                        </td>
                        <td class="py-3 px-2 xl:px-2.5 whitespace-nowrap">
                            <x-admin.badge :variant="$status->badgeVariant()" :dot="true">
                                {{ $status->label() }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3 px-2 xl:px-2.5 font-data-mono text-body-sm text-on-surface-variant whitespace-nowrap">
                            {{ $customer->created_at?->format('d M Y') }}
                        </td>
                        <td class="py-3 px-2 xl:px-2.5 font-data-mono text-body-sm text-outline whitespace-nowrap">
                            {{ $user?->last_login_at?->diffForHumans() ?? 'Never' }}
                        </td>
                        <td class="py-3 px-2 xl:px-2.5 text-right whitespace-nowrap">
                            <div class="inline-flex flex-col items-end gap-1">
                                <div class="inline-flex items-center justify-end gap-1">
                                    <x-admin.button variant="ghost" size="xs" icon="visibility" :href="route('admin.customers.show', $customer)" wire:navigate title="View customer" />

                                    @can('update', $customer)
                                        <x-admin.button variant="ghost" size="xs" icon="edit" :href="route('admin.customers.edit', $customer)" wire:navigate title="Edit customer" />
                                    @endcan

                                    @can('manageAddresses', $customer)
                                        <x-admin.button variant="ghost" size="xs" icon="add_location_alt" :href="route('admin.customers.show', ['customer' => $customer, 'tab' => 'addresses'])" wire:navigate title="Manage addresses" />
                                    @endcan
                                </div>

                                <div class="inline-flex items-center justify-end gap-1">
                                    @if ($status !== \App\Enums\AccountStatus::Active)
                                        @can('changeStatus', [$customer, \App\Enums\AccountStatus::Active])
                                            <x-admin.button variant="secondary" size="xs" wire:click="prepareStatusChange({{ $customer->id }}, 'active')">
                                                Activate
                                            </x-admin.button>
                                        @endcan
                                    @else
                                        @can('changeStatus', [$customer, \App\Enums\AccountStatus::Inactive])
                                            <x-admin.button variant="outline" size="xs" wire:click="prepareStatusChange({{ $customer->id }}, 'inactive')">
                                                Deactivate
                                            </x-admin.button>
                                        @endcan
                                        @can('changeStatus', [$customer, \App\Enums\AccountStatus::Suspended])
                                            <x-admin.button variant="danger" size="xs" wire:click="prepareStatusChange({{ $customer->id }}, 'suspended')">
                                                Suspend
                                            </x-admin.button>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            <x-admin.pagination :paginator="$customers" />
        @else
            <x-admin.empty-state
                icon="group_off"
                title="No matching customers found"
                description="Create a new customer record or adjust your directory filters."
            >
                @can('customers.create')
                    <x-admin.button variant="primary" size="sm" icon="person_add" :href="route('admin.customers.create')" wire:navigate>
                        Add New Customer
                    </x-admin.button>
                @endcan
            </x-admin.empty-state>
        @endif
    </div>

    <!-- Status Confirmation Modal -->
    <x-admin.modal name="confirm-customer-status" title="Confirm Customer Account Status" maxWidth="md">
        <div class="space-y-4">
            <p class="font-body-md text-on-surface">
                Change this customer's authentication status to
                <strong class="uppercase">{{ str_replace('_', ' ', $pendingStatusAction) }}</strong>?
                Historical profile, address, and note records remain safely preserved.
            </p>

            <x-admin.input
                label="Audit Reason (Optional)"
                wire:model="statusReason"
                placeholder="e.g., Customer requested deactivation, verification complete..."
            />
        </div>

        <x-slot:footer>
            <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'confirm-customer-status')">
                Cancel
            </x-admin.button>
            <x-admin.button
                :variant="$pendingStatusAction === 'suspended' ? 'danger' : 'primary'"
                size="sm"
                wire:click="confirmStatusChange"
            >
                Confirm Status
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
