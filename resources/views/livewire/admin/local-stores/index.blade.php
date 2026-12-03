<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <span>Delivery Operations</span>
                <span>/</span>
                <span class="font-semibold text-primary">Local Stores</span>
            </nav>
            <h1 class="font-headline-lg text-primary">Local Store Management</h1>
            <p class="font-body-md text-on-surface-variant mt-0.5">
                Manage regional store hubs, service-area coverage, store staff, and partner assignment modes.
            </p>
        </div>

        @can('create', \App\Models\LocalStore::class)
            <x-admin.button variant="primary" icon="add_business" :href="route('admin.local-stores.create')">
                Add Local Store
            </x-admin.button>
        @endcan
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-secondary">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Total Stores</span>
            <span class="text-3xl font-bold text-primary font-data-mono mt-2 block">{{ $stats['total'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Accessible store hubs</p>
        </div>
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-secondary">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Active Stores</span>
            <span class="text-3xl font-bold text-secondary font-data-mono mt-2 block">{{ $stats['active'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Eligible for order routing</p>
        </div>
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-accent">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Auto-Assign Enabled</span>
            <span class="text-3xl font-bold text-primary font-data-mono mt-2 block">{{ $stats['auto_assign'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Stores opted into auto-routing</p>
        </div>
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-danger">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Inactive Stores</span>
            <span class="text-3xl font-bold text-danger font-data-mono mt-2 block">{{ $stats['inactive'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Paused from new assignments</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="md:col-span-4">
                <x-admin.input
                    wire:model.live.debounce.400ms="search"
                    icon="search"
                    placeholder="Search store name, Store ID, manager, mobile..."
                    aria-label="Search local stores"
                />
            </div>
            <div class="md:col-span-3">
                <x-admin.select
                    wire:model.live="cityFilter"
                    :options="$cityOptions"
                    placeholder="All Cities"
                    icon="location_city"
                    aria-label="Filter by city"
                />
            </div>
            <div class="md:col-span-3">
                <x-admin.select
                    wire:model.live="serviceAreaFilter"
                    :options="$serviceAreaOptions"
                    placeholder="All Service Areas"
                    icon="near_me"
                    aria-label="Filter by service area"
                />
            </div>
            <div class="md:col-span-2 flex items-center gap-2">
                <div class="flex-1">
                    <x-admin.select
                        wire:model.live="statusFilter"
                        :options="['all' => 'All Statuses', 'active' => 'Active', 'inactive' => 'Inactive']"
                        aria-label="Filter by store status"
                    />
                </div>
                <x-admin.button variant="outline" size="sm" icon="refresh" wire:click="resetFilters" title="Reset filters" />
            </div>
        </div>
    </div>

    <!-- Stores Table -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        @if ($stores->count() > 0)
            <x-admin.table :headers="['Store', 'Contact / Manager', 'Location & Coverage', 'Partners & Mode', 'Status', 'Created', 'Actions']">
                @foreach ($stores as $store)
                    <tr wire:key="store-row-{{ $store->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="py-3.5 px-3">
                            <a href="{{ route('admin.local-stores.show', $store) }}" class="font-semibold text-primary hover:text-secondary transition-colors block">
                                {{ $store->name }}
                            </a>
                            <span class="font-data-mono text-body-sm text-outline">{{ $store->store_code }}</span>
                        </td>
                        <td class="py-3.5 px-3 text-body-sm">
                            <div class="font-semibold text-primary">{{ $store->contact_person }}</div>
                            <div class="font-data-mono text-on-surface-variant">{{ $store->mobile_number }}</div>
                            @if ($store->email)
                                <div class="text-outline truncate max-w-[180px]">{{ $store->email }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-3 text-body-sm">
                            <div class="font-semibold text-primary">{{ $store->area?->name }}, {{ $store->city?->name }}</div>
                            <div class="text-outline truncate max-w-[200px]">{{ $store->address }}</div>
                            <div class="flex flex-wrap gap-1 mt-1">
                                @forelse ($store->serviceAreas->take(3) as $sa)
                                    <span class="inline-flex items-center rounded px-1.5 py-0.5 bg-surface-subtle border border-border-subtle font-data-mono text-[11px] text-primary">{{ $sa->pincode }}</span>
                                @empty
                                    <span class="text-outline text-[11px]">No coverage</span>
                                @endforelse
                                @if ($store->serviceAreas->count() > 3)
                                    <span class="text-[11px] text-secondary font-semibold">+{{ $store->serviceAreas->count() - 3 }} more</span>
                                @endif
                            </div>
                        </td>
                        <td class="py-3.5 px-3 text-body-sm whitespace-nowrap">
                            <div class="font-semibold text-primary">{{ $store->active_delivery_partners_count }} Linked Partners</div>
                            <div class="text-outline">Mode: <strong class="text-primary">{{ ucfirst($store->partner_assignment_mode?->value ?? 'manual') }}</strong></div>
                            @if ($store->auto_assign_enabled)
                                <x-admin.badge variant="success" class="mt-1">Auto-Assign ON</x-admin.badge>
                            @endif
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <x-admin.badge :variant="$store->is_active ? 'ready' : 'neutral'" :dot="true">
                                {{ $store->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap text-body-sm text-outline">
                            {{ $store->created_at?->format('d M Y') }}
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('admin.local-stores.show', $store) }}" class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle" title="View Store Details">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </a>
                                @can('update', $store)
                                    <a href="{{ route('admin.local-stores.edit', $store) }}" class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle" title="Edit Store">
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </a>
                                @endcan
                                @can('toggleStatus', $store)
                                    <button type="button" wire:click="toggleStatus({{ $store->id }})" class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle cursor-pointer" title="{{ $store->is_active ? 'Deactivate' : 'Activate' }}">
                                        <span class="material-symbols-outlined text-[20px] {{ $store->is_active ? 'text-secondary' : 'text-outline' }}">
                                            {{ $store->is_active ? 'toggle_on' : 'toggle_off' }}
                                        </span>
                                    </button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            @if ($stores->hasPages())
                <div class="px-4 py-3 border-t border-border-subtle">
                    {{ $stores->links() }}
                </div>
            @endif
        @else
            <div class="p-8">
                <x-admin.empty-state
                    icon="storefront"
                    title="No local stores found"
                    description="Adjust your filters or add a regional store hub to manage local fulfillment."
                />
            </div>
        @endif
    </div>
</div>
