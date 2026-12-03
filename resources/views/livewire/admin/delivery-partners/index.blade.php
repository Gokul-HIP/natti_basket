<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <span>Delivery Operations</span>
                <span>/</span>
                <span class="font-semibold text-primary">Delivery Partners</span>
            </nav>
            <h1 class="font-headline-lg text-primary">Delivery Partner Management</h1>
            <p class="font-body-md text-on-surface-variant mt-0.5">
                Manage field delivery partners, vehicle profiles, service-area coverage, availability, and store links.
            </p>
        </div>

        @can('create', \App\Models\DeliveryPartner::class)
            <x-admin.button variant="primary" icon="person_add" :href="route('admin.delivery-partners.create')">
                Add Delivery Partner
            </x-admin.button>
        @endcan
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-secondary">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Total Partners</span>
            <span class="text-3xl font-bold text-primary font-data-mono mt-2 block">{{ $stats['total'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Accessible fleet profiles</p>
        </div>
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-secondary">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Active Profiles</span>
            <span class="text-3xl font-bold text-primary font-data-mono mt-2 block">{{ $stats['active'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Operational profiles active</p>
        </div>
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-secondary">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Available Now</span>
            <span class="text-3xl font-bold text-secondary font-data-mono mt-2 block">{{ $stats['available'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Ready for assignment</p>
        </div>
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-accent">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Independent Auto-Assign</span>
            <span class="text-3xl font-bold text-primary font-data-mono mt-2 block">{{ $stats['independent_auto'] }}</span>
            <p class="text-body-sm text-on-surface-variant mt-1">Unlinked direct-dispatch fleet</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="md:col-span-3">
                <x-admin.input
                    wire:model.live.debounce.400ms="search"
                    icon="search"
                    placeholder="Search name, Partner ID, mobile..."
                    aria-label="Search delivery partners"
                />
            </div>
            <div class="md:col-span-2">
                <x-admin.select wire:model.live="storeFilter" :options="$storeOptions" placeholder="All Stores" aria-label="Filter by store" />
            </div>
            <div class="md:col-span-2">
                <x-admin.select wire:model.live="serviceAreaFilter" :options="$serviceAreaOptions" placeholder="All Areas" aria-label="Filter by service area" />
            </div>
            <div class="md:col-span-2">
                <x-admin.select wire:model.live="vehicleFilter" :options="$vehicleOptions" placeholder="All Vehicles" aria-label="Filter by vehicle" />
            </div>
            <div class="md:col-span-2">
                <x-admin.select wire:model.live="availabilityFilter" :options="$availabilityOptions" placeholder="All Availability" aria-label="Filter by availability" />
            </div>
            <div class="md:col-span-1 flex items-center gap-1 justify-end">
                <x-admin.button variant="outline" size="sm" icon="refresh" wire:click="resetFilters" title="Reset filters" />
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 pt-3">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold mr-1">Account:</span>
            @foreach (['all' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $val => $label)
                <button
                    type="button"
                    wire:click="$set('statusFilter', '{{ $val }}')"
                    class="px-3 py-1 rounded-pill text-body-sm font-semibold cursor-pointer {{ $statusFilter === $val ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface-variant hover:text-primary' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <!-- Table -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        @if ($partners->count() > 0)
            <x-admin.table :headers="['Partner', 'Contact', 'Vehicle', 'Linked Store & Mode', 'Coverage', 'Availability', 'Profile Status', 'Actions']">
                @foreach ($partners as $partner)
                    @php
                        $photoUrl = $media->urlFor($partner->profile_photo_path);
                        $linkedStore = $partner->activeStoreLink?->localStore;
                    @endphp
                    <tr wire:key="partner-row-{{ $partner->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="py-3.5 px-3">
                            <div class="flex items-center gap-3">
                                @if ($photoUrl)
                                    <img src="{{ $photoUrl }}" alt="{{ $partner->user->name }}" class="h-10 w-10 rounded-full object-cover border border-border-subtle shrink-0" />
                                @else
                                    <div class="h-10 w-10 rounded-full bg-surface-subtle border border-border-subtle flex items-center justify-center text-secondary font-bold text-body-sm shrink-0">
                                        {{ strtoupper(substr($partner->user->name, 0, 2)) }}
                                    </div>
                                @endif
                                <div>
                                    <a href="{{ route('admin.delivery-partners.show', $partner) }}" class="font-semibold text-primary hover:text-secondary transition-colors block">
                                        {{ $partner->user->name }}
                                    </a>
                                    <span class="font-data-mono text-body-sm text-outline">{{ $partner->partner_code }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-3 text-body-sm">
                            <div class="font-data-mono text-primary">{{ $partner->user->mobile_number ?? '—' }}</div>
                            <div class="text-outline truncate max-w-[170px]">{{ $partner->user->email }}</div>
                        </td>
                        <td class="py-3.5 px-3 text-body-sm whitespace-nowrap">
                            <div class="font-semibold text-primary">{{ $partner->vehicle_type?->label() }}</div>
                            <div class="font-data-mono text-outline">{{ $partner->vehicle_registration_number }}</div>
                        </td>
                        <td class="py-3.5 px-3 text-body-sm">
                            @if ($linkedStore)
                                <a href="{{ route('admin.local-stores.show', $linkedStore) }}" class="font-semibold text-secondary hover:underline block">{{ $linkedStore->name }}</a>
                                <span class="font-data-mono text-outline text-[11px]">{{ $linkedStore->store_code }}</span>
                            @else
                                <span class="text-primary font-semibold block">Independent</span>
                                @if ($partner->auto_assign_enabled)
                                    <x-admin.badge variant="success">Auto-Assign ON</x-admin.badge>
                                @endif
                            @endif
                        </td>
                        <td class="py-3.5 px-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse ($partner->serviceAreas->take(3) as $sa)
                                    <span class="inline-flex rounded px-1.5 py-0.5 bg-surface-subtle border border-border-subtle font-data-mono text-[11px] text-primary">{{ $sa->pincode }}</span>
                                @empty
                                    <span class="text-body-sm text-outline">None</span>
                                @endforelse
                                @if ($partner->serviceAreas->count() > 3)
                                    <span class="text-[11px] text-secondary font-semibold">+{{ $partner->serviceAreas->count() - 3 }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <x-admin.badge :variant="$partner->availability_status?->badgeVariant() ?? 'neutral'">
                                {{ $partner->availability_status?->label() }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <x-admin.badge :variant="$partner->is_active ? 'ready' : 'neutral'" :dot="true">
                                {{ $partner->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('admin.delivery-partners.show', $partner) }}" class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle" title="View Partner">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </a>
                                @can('update', $partner)
                                    <a href="{{ route('admin.delivery-partners.edit', $partner) }}" class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle" title="Edit Partner">
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </a>
                                @endcan
                                @can('toggleStatus', $partner)
                                    <button type="button" wire:click="toggleStatus({{ $partner->id }})" class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle cursor-pointer" title="{{ $partner->is_active ? 'Deactivate' : 'Activate' }}">
                                        <span class="material-symbols-outlined text-[20px] {{ $partner->is_active ? 'text-secondary' : 'text-outline' }}">
                                            {{ $partner->is_active ? 'toggle_on' : 'toggle_off' }}
                                        </span>
                                    </button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            @if ($partners->hasPages())
                <div class="px-4 py-3 border-t border-border-subtle">
                    {{ $partners->links() }}
                </div>
            @endif
        @else
            <div class="p-8">
                <x-admin.empty-state
                    icon="handshake"
                    title="No delivery partners found"
                    description="Adjust your filters or register a new delivery partner."
                />
            </div>
        @endif
    </div>
</div>
