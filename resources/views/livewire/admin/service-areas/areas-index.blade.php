<div class="space-y-6">
    <x-admin.page-header
        title="Areas"
        subtitle="Manage delivery localities within each city, including optional Kannada display names."
        :breadcrumbs="[
            ['label' => 'Delivery Operations'],
            ['label' => 'Service Areas', 'url' => route('admin.service-areas.index')],
            ['label' => 'Areas'],
        ]"
    >
        @can('service-areas.create')
            <x-admin.button variant="primary" size="md" icon="add_location_alt" wire:click="openCreateModal">
                Add Area
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('livewire.admin.service-areas.partials.nav-tabs')

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-4 shadow-botanical">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <x-admin.input
                wire:model.live.debounce.250ms="search"
                icon="search"
                placeholder="Search city or area name..."
                aria-label="Search areas"
            />

            <x-admin.select
                wire:model.live="cityFilter"
                :options="$cityOptions"
                placeholder="All Cities"
                icon="location_city"
                aria-label="Filter by city"
            />

            <x-admin.select
                wire:model.live="statusFilter"
                :options="['active' => 'Active Areas', 'inactive' => 'Inactive Areas']"
                placeholder="All Statuses"
                icon="filter_list"
                aria-label="Filter area status"
            />
        </div>
    </div>

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
        @if ($areas->count() > 0)
            <x-admin.table :headers="['Area Name', 'City', 'Service Areas', 'Record Status', 'Effective State', 'Actions']">
                @foreach ($areas as $area)
                    <tr wire:key="area-row-{{ $area->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="py-3.5 px-3">
                            <div class="font-semibold text-primary">{{ $area->name }}</div>
                            @if ($area->name_kn)
                                <div class="text-xs text-outline">{{ $area->name_kn }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-3">
                            <span class="font-medium text-on-surface">{{ $area->city?->name }}</span>
                            @if ($area->city && ! $area->city->is_active)
                                <x-admin.badge variant="cancelled">City Inactive</x-admin.badge>
                            @endif
                        </td>
                        <td class="py-3.5 px-3 font-data-mono">{{ $area->service_areas_count }}</td>
                        <td class="py-3.5 px-3">
                            <x-admin.badge :variant="$area->is_active ? 'new' : 'neutral'" :dot="true">
                                {{ $area->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3">
                            <x-admin.badge :variant="$area->isEffectivelyActive() ? 'ready' : 'cancelled'" :dot="true">
                                {{ $area->isEffectivelyActive() ? 'Effectively Active' : 'Not Serviceable' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3">
                            <div class="flex flex-wrap items-center gap-1.5">
                                @can('update', $area)
                                    <x-admin.button variant="outline" size="xs" icon="edit" wire:click="openEditModal({{ $area->id }})">
                                        Edit
                                    </x-admin.button>
                                @endcan

                                @if ($area->is_active)
                                    @can('deactivate', $area)
                                        <x-admin.button variant="danger" size="xs" icon="block" wire:click="prepareDeactivate({{ $area->id }})">
                                            Deactivate
                                        </x-admin.button>
                                    @endcan
                                @else
                                    @can('activate', $area)
                                        <x-admin.button variant="secondary" size="xs" icon="check_circle" wire:click="activateArea({{ $area->id }})">
                                            Activate
                                        </x-admin.button>
                                    @endcan
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            <x-admin.pagination :paginator="$areas" />
        @else
            <div class="p-8">
                <x-admin.empty-state
                    icon="map"
                    title="No Areas Found"
                    description="Create delivery areas under your cities to attach pincode service areas."
                />
            </div>
        @endif
    </div>

    <!-- Create / Edit Area Modal -->
    <x-admin.modal name="area-form-modal" :title="$editingAreaId ? 'Edit Area' : 'Add Area'" maxWidth="md">
        <form wire:submit="save" class="space-y-4">
            <x-admin.select label="City" name="city_id" wire:model="city_id" :options="$cityOptions" placeholder="Select City" icon="location_city" required />
            <x-admin.input label="Area Name" name="name" wire:model="name" icon="map" placeholder="e.g. Indiranagar" required />
            <x-admin.input label="Kannada Name (Optional)" name="name_kn" wire:model="name_kn" placeholder="e.g. ಇಂದಿರಾನಗರ" />

            @if (! $editingAreaId)
                <label class="inline-flex items-center gap-2 text-body-sm">
                    <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-[#c1c8c2] text-secondary" />
                    <span class="font-semibold text-primary">Area is active</span>
                </label>
            @endif

            <div class="flex justify-end gap-2 pt-3 border-t border-[#dde5df]">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'area-form-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm" icon="save">Save Area</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <!-- Area Deactivation Impact Confirmation -->
    <x-admin.modal name="confirm-area-deactivation" title="Confirm Area Deactivation" maxWidth="md">
        <div class="space-y-4">
            <x-admin.alert type="warning" title="Serviceability Impact Notice">
                <p>
                    Deactivating <strong>{{ $pendingDeactivateLabel }}</strong> stops serviceability for all child service-area pincodes while preserving historical records and customer address links.
                </p>
            </x-admin.alert>

            <div class="grid grid-cols-2 gap-2.5 text-center">
                <div class="p-3 rounded-lg bg-surface-container-low border border-[#dde5df]">
                    <p class="text-xs text-outline">Service Areas</p>
                    <p class="font-data-mono text-lg font-bold text-primary">{{ $affectedServiceAreasCount }}</p>
                </div>
                <div class="p-3 rounded-lg bg-surface-container-low border border-[#dde5df]">
                    <p class="text-xs text-outline">Linked Addresses</p>
                    <p class="font-data-mono text-lg font-bold text-error">{{ $affectedAddressesCount }}</p>
                </div>
            </div>

            <x-admin.input
                label="Reason (Optional)"
                name="deactivateReason"
                wire:model="deactivateReason"
                placeholder="e.g. Temporary coverage hold"
            />

            <div class="flex justify-end gap-2 pt-3 border-t border-[#dde5df]">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'confirm-area-deactivation')">Cancel</x-admin.button>
                <x-admin.button variant="danger" size="sm" icon="block" wire:click="confirmDeactivate">
                    Confirm Deactivation
                </x-admin.button>
            </div>
        </div>
    </x-admin.modal>
</div>
