<div class="space-y-6">
    <x-admin.page-header
        title="Service Areas & Pincodes"
        subtitle="Single source of truth for City → Area → Pincode delivery coverage, delivery charges, and daily order capacity."
        :breadcrumbs="[['label' => 'Delivery Operations'], ['label' => 'Service Areas']]"
    >
        @can('service-areas.test-pincode')
            <x-admin.button variant="outline" size="md" icon="pin_drop" :href="route('admin.service-areas.pincode-test')" wire:navigate>
                Test Pincode
            </x-admin.button>
        @endcan

        @can('service-areas.create')
            <x-admin.button variant="primary" size="md" icon="add_location_alt" wire:click="openCreateModal">
                Add Service Area
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('livewire.admin.service-areas.partials.nav-tabs')

    <!-- KPI Row -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-admin.stat-card label="Total Service Areas" :value="$stats['total']" icon="near_me" />
        <x-admin.stat-card label="Currently Serviceable" :value="$stats['serviceable']" icon="verified" />
        <x-admin.stat-card label="Active Cities" :value="$stats['cities_active']" icon="location_city" />
        <x-admin.stat-card label="Active Areas" :value="$stats['areas_active']" icon="map" />
    </div>

    <!-- Filters -->
    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-4 shadow-botanical space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3">
            <x-admin.input
                wire:model.live.debounce.250ms="search"
                icon="search"
                placeholder="Search pincode, area, city..."
                aria-label="Search service areas"
            />

            <x-admin.select
                wire:model.live="cityFilter"
                :options="$cityOptions"
                placeholder="All Cities"
                icon="location_city"
                aria-label="Filter by city"
            />

            <x-admin.select
                wire:model.live="areaFilter"
                :options="$filterAreaOptions"
                placeholder="All Areas"
                icon="map"
                aria-label="Filter by area"
            />

            <x-admin.select
                wire:model.live="statusFilter"
                :options="['active' => 'Record Active', 'inactive' => 'Record Inactive']"
                placeholder="Any Record Status"
                icon="toggle_on"
                aria-label="Filter record status"
            />

            <x-admin.select
                wire:model.live="serviceableFilter"
                :options="['yes' => 'Serviceable Now', 'no' => 'Not Serviceable']"
                placeholder="Any Serviceability"
                icon="verified"
                aria-label="Filter effective serviceability"
            />
        </div>

        @if ($search !== '' || $cityFilter !== '' || $areaFilter !== '' || $statusFilter !== '' || $serviceableFilter !== '')
            <div class="flex justify-end">
                <x-admin.button variant="ghost" size="xs" icon="filter_alt_off" wire:click="resetFilters">
                    Reset Filters
                </x-admin.button>
            </div>
        @endif
    </div>

    <!-- Service Areas Table -->
    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
        @if ($serviceAreas->count() > 0)
            <x-admin.table :headers="['Pincode', 'Area & City', 'Delivery Charge', 'Daily Capacity', 'Record Status', 'Serviceability', 'Actions']">
                @foreach ($serviceAreas as $sa)
                    @php
                        $charge = $sa->resolvedDeliveryCharge();
                        $isServiceable = $sa->is_active && (bool) $sa->area?->is_active && (bool) $sa->area?->city?->is_active;
                    @endphp
                    <tr wire:key="sa-row-{{ $sa->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="py-3.5 px-3 font-data-mono font-bold text-primary">{{ $sa->pincode }}</td>
                        <td class="py-3.5 px-3">
                            <div class="font-semibold text-on-surface">
                                {{ $sa->area?->name }}
                                @if ($sa->area?->name_kn)
                                    <span class="text-xs text-outline font-normal">({{ $sa->area->name_kn }})</span>
                                @endif
                            </div>
                            <div class="text-xs text-outline">
                                {{ $sa->area?->city?->name }}
                                @if ($sa->area?->city && ! $sa->area->city->is_active)
                                    • <span class="text-error font-semibold">City Inactive</span>
                                @endif
                                @if ($sa->area && ! $sa->area->is_active)
                                    • <span class="text-error font-semibold">Area Inactive</span>
                                @endif
                            </div>
                        </td>
                        <td class="py-3.5 px-3">
                            <div class="font-semibold {{ $charge['is_configured'] ? 'text-on-surface' : 'text-outline' }}">
                                {{ $charge['label'] }}
                            </div>
                            <div class="text-xs text-outline">{{ $charge['source'] }}</div>
                        </td>
                        <td class="py-3.5 px-3 font-semibold text-primary">
                            {{ $sa->formattedCapacity() }}
                        </td>
                        <td class="py-3.5 px-3">
                            <x-admin.badge :variant="$sa->is_active ? 'new' : 'neutral'" :dot="true">
                                {{ $sa->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3">
                            <x-admin.badge :variant="$isServiceable ? 'ready' : 'cancelled'" :dot="true">
                                {{ $isServiceable ? 'Serviceable' : 'Not Serviceable' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3">
                            <div class="flex flex-wrap items-center gap-1.5">
                                @can('update', $sa)
                                    <x-admin.button variant="outline" size="xs" icon="edit" wire:click="openEditModal({{ $sa->id }})">
                                        Edit
                                    </x-admin.button>
                                @endcan

                                @if ($sa->is_active)
                                    @can('deactivate', $sa)
                                        <x-admin.button variant="danger" size="xs" icon="block" wire:click="prepareDeactivate({{ $sa->id }})">
                                            Deactivate
                                        </x-admin.button>
                                    @endcan
                                @else
                                    @can('activate', $sa)
                                        <x-admin.button variant="secondary" size="xs" icon="check_circle" wire:click="activateServiceArea({{ $sa->id }})">
                                            Activate
                                        </x-admin.button>
                                    @endcan
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            <x-admin.pagination :paginator="$serviceAreas" />
        @else
            <div class="p-8">
                <x-admin.empty-state
                    icon="near_me"
                    title="No Service Areas Configured"
                    description="Create a city and area, then configure 6-digit service-area pincodes, delivery charges, and optional daily capacities."
                />
            </div>
        @endif
    </div>

    <!-- Add / Edit Service Area Modal -->
    <x-admin.modal name="service-area-form-modal" :title="$editingServiceAreaId ? 'Edit Service Area' : 'Add Service Area'" maxWidth="lg">
        <form wire:submit="save" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-admin.select
                    label="City"
                    name="selectedCityId"
                    wire:model.live="selectedCityId"
                    :options="$cityOptions"
                    placeholder="Select City"
                    icon="location_city"
                    required
                />

                <x-admin.select
                    label="Area"
                    name="area_id"
                    wire:model="area_id"
                    :options="$modalAreaOptions"
                    :placeholder="$selectedCityId ? 'Select Area' : 'Select City First'"
                    icon="map"
                    :disabled="! $selectedCityId"
                    required
                />

                <x-admin.input
                    label="Pincode (6 digits)"
                    name="pincode"
                    wire:model="pincode"
                    icon="pin_drop"
                    placeholder="e.g. 560001"
                    maxlength="6"
                    hint="Stored as CHAR(6); cannot begin with 0."
                    required
                />

                <x-admin.input
                    label="Delivery Charge (INR ₹)"
                    name="charge_rupees"
                    wire:model="charge_rupees"
                    icon="payments"
                    placeholder="Leave blank for Settings default"
                    hint="Leave blank = Uses Settings default (not configured yet). Enter 0 = Free Delivery."
                />

                <div class="sm:col-span-2">
                    <x-admin.input
                        label="Daily Capacity (Orders / Day)"
                        name="daily_capacity"
                        type="number"
                        wire:model="daily_capacity"
                        icon="inventory_2"
                        placeholder="Leave blank for unlimited daily capacity"
                        hint="Leave blank for unlimited capacity. Zero (0) is rejected."
                    />
                </div>
            </div>

            @if (! $editingServiceAreaId)
                <label class="inline-flex items-center gap-2 text-body-sm">
                    <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-[#c1c8c2] text-secondary" />
                    <span class="font-semibold text-primary">Service area is active</span>
                </label>
            @endif

            <div class="flex justify-end gap-2 pt-3 border-t border-[#dde5df]">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'service-area-form-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm" icon="save">Save Service Area</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <!-- Deactivation Impact Confirmation Modal -->
    <x-admin.modal name="confirm-service-area-deactivation" title="Confirm Service Area Deactivation" maxWidth="md">
        <div class="space-y-4">
            <x-admin.alert type="warning" title="Serviceability Impact Notice">
                <p>
                    Deactivating <strong>{{ $pendingDeactivateLabel }}</strong> means linked customer addresses will no longer be serviceable while it remains inactive.
                    Existing address records will not be deleted or unlinked.
                </p>
            </x-admin.alert>

            <div class="p-3 rounded-lg bg-surface-container-low border border-[#dde5df] text-center">
                <p class="text-xs text-outline">Affected Customer Addresses</p>
                <p class="font-data-mono text-xl font-bold text-error">{{ $affectedAddressesCount }}</p>
            </div>

            <x-admin.input
                label="Reason (Optional)"
                name="deactivateReason"
                wire:model="deactivateReason"
                placeholder="e.g. Delivery corridor paused"
            />

            <div class="flex justify-end gap-2 pt-3 border-t border-[#dde5df]">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'confirm-service-area-deactivation')">Cancel</x-admin.button>
                <x-admin.button variant="danger" size="sm" icon="block" wire:click="confirmDeactivate">
                    Confirm Deactivation
                </x-admin.button>
            </div>
        </div>
    </x-admin.modal>
</div>
