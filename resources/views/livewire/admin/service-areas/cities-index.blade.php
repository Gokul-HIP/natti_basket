<div class="space-y-6">
    <x-admin.page-header
        title="Cities"
        subtitle="Manage operational cities and review downstream area and service-area impact before deactivation."
        :breadcrumbs="[
            ['label' => 'Delivery Operations'],
            ['label' => 'Service Areas', 'url' => route('admin.service-areas.index')],
            ['label' => 'Cities'],
        ]"
    >
        @can('service-areas.create')
            <x-admin.button variant="primary" size="md" icon="add_location" wire:click="openCreateModal">
                Add City
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    @include('livewire.admin.service-areas.partials.nav-tabs')

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-4 shadow-botanical">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-w-2xl">
            <x-admin.input
                wire:model.live.debounce.250ms="search"
                icon="search"
                placeholder="Search cities..."
                aria-label="Search cities"
            />

            <x-admin.select
                wire:model.live="statusFilter"
                :options="['active' => 'Active Cities', 'inactive' => 'Inactive Cities']"
                placeholder="All Statuses"
                icon="filter_list"
                aria-label="Filter city status"
            />
        </div>
    </div>

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
        @if ($cities->count() > 0)
            <x-admin.table :headers="['City Name', 'Areas', 'Service Area Pincodes', 'Status', 'Actions']">
                @foreach ($cities as $city)
                    <tr wire:key="city-row-{{ $city->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="py-3.5 px-3 font-semibold text-primary">{{ $city->name }}</td>
                        <td class="py-3.5 px-3 font-data-mono">{{ $city->areas_count }}</td>
                        <td class="py-3.5 px-3 font-data-mono">{{ $city->service_areas_count }}</td>
                        <td class="py-3.5 px-3">
                            <x-admin.badge :variant="$city->is_active ? 'ready' : 'cancelled'" :dot="true">
                                {{ $city->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3">
                            <div class="flex flex-wrap items-center gap-1.5">
                                @can('update', $city)
                                    <x-admin.button variant="outline" size="xs" icon="edit" wire:click="openEditModal({{ $city->id }})">
                                        Edit
                                    </x-admin.button>
                                @endcan

                                @if ($city->is_active)
                                    @can('deactivate', $city)
                                        <x-admin.button variant="danger" size="xs" icon="block" wire:click="prepareDeactivate({{ $city->id }})">
                                            Deactivate
                                        </x-admin.button>
                                    @endcan
                                @else
                                    @can('activate', $city)
                                        <x-admin.button variant="secondary" size="xs" icon="check_circle" wire:click="activateCity({{ $city->id }})">
                                            Activate
                                        </x-admin.button>
                                    @endcan
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            <x-admin.pagination :paginator="$cities" />
        @else
            <div class="p-8">
                <x-admin.empty-state
                    icon="location_city"
                    title="No Cities Found"
                    description="Add an operational city to begin configuring delivery areas and serviceable pincodes."
                />
            </div>
        @endif
    </div>

    <!-- Create / Edit City Modal -->
    <x-admin.modal name="city-form-modal" :title="$editingCityId ? 'Edit City' : 'Add City'" maxWidth="md">
        <form wire:submit="save" class="space-y-4">
            <x-admin.input label="City Name" name="name" wire:model="name" icon="location_city" placeholder="e.g. Bengaluru" required />

            @if (! $editingCityId)
                <label class="inline-flex items-center gap-2 text-body-sm">
                    <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-[#c1c8c2] text-secondary" />
                    <span class="font-semibold text-primary">City is active</span>
                </label>
            @endif

            <div class="flex justify-end gap-2 pt-3 border-t border-[#dde5df]">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'city-form-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm" icon="save">Save City</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <!-- Deactivation Impact Confirmation Modal -->
    <x-admin.modal name="confirm-city-deactivation" title="Confirm City Deactivation" maxWidth="md">
        <div class="space-y-4">
            <x-admin.alert type="warning" title="Serviceability Impact Notice">
                <p>
                    Deactivating <strong>{{ $pendingDeactivateName }}</strong> will immediately mark all downstream areas and service-area pincodes as <strong>not serviceable</strong>.
                    Existing records and linked customer addresses are preserved (never deleted or unlinked).
                </p>
            </x-admin.alert>

            <div class="grid grid-cols-3 gap-2.5 text-center">
                <div class="p-3 rounded-lg bg-surface-container-low border border-[#dde5df]">
                    <p class="text-xs text-outline">Areas</p>
                    <p class="font-data-mono text-lg font-bold text-primary">{{ $affectedAreasCount }}</p>
                </div>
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
                placeholder="e.g. Hub temporarily paused for maintenance"
            />

            <div class="flex justify-end gap-2 pt-3 border-t border-[#dde5df]">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'confirm-city-deactivation')">Cancel</x-admin.button>
                <x-admin.button variant="danger" size="sm" icon="block" wire:click="confirmDeactivate">
                    Confirm Deactivation
                </x-admin.button>
            </div>
        </div>
    </x-admin.modal>
</div>
