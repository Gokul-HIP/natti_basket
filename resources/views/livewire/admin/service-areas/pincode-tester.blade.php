<div class="space-y-6">
    <x-admin.page-header
        title="Pincode Test Tool"
        subtitle="Inspect every configured area for a 6-digit pincode, effective 3-tier serviceability, resolved delivery charge, and daily capacity."
        :breadcrumbs="[
            ['label' => 'Delivery Operations'],
            ['label' => 'Service Areas', 'url' => route('admin.service-areas.index')],
            ['label' => 'Pincode Test Tool'],
        ]"
    />

    @include('livewire.admin.service-areas.partials.nav-tabs')

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-5">
        <form wire:submit="runTest" class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3 max-w-xl">
            <div class="flex-1">
                <x-admin.input
                    label="6-Digit Pincode"
                    name="pincode"
                    wire:model="pincode"
                    icon="pin_drop"
                    placeholder="e.g. 560001 or 577201"
                    maxlength="6"
                    required
                />
            </div>

            <div class="flex items-center gap-2">
                <x-admin.button type="submit" variant="primary" size="md" icon="search">
                    Test Pincode
                </x-admin.button>

                @if ($hasSearched)
                    <x-admin.button variant="outline" size="md" wire:click="clearTest">
                        Clear
                    </x-admin.button>
                @endif
            </div>
        </form>

        <p class="font-body-sm text-outline">
            Validation enforces <code>^[1-9][0-9]{5}$</code>. All matching areas across both active and inactive records are returned below using the shared City &rarr; Area &rarr; Service Area query.
        </p>
    </div>

    @if ($hasSearched)
        <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
            <div class="px-6 py-4 border-b border-[#dde5df] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-headline-md text-primary font-bold">
                        Results for Pincode <span class="font-data-mono">{{ $testedPincode }}</span>
                    </h2>
                    <p class="font-body-sm text-outline">
                        {{ $results->count() }} configured {{ \Illuminate\Support\Str::plural('area', $results->count()) }} found.
                    </p>
                </div>

                @if ($results->contains(fn ($r) => $r['is_serviceable']))
                    <x-admin.badge variant="ready" :dot="true">Serviceable Area Available</x-admin.badge>
                @elseif ($results->isNotEmpty())
                    <x-admin.badge variant="cancelled" :dot="true">Configured But Currently Inactive</x-admin.badge>
                @else
                    <x-admin.badge variant="neutral" :dot="true">Unconfigured Pincode</x-admin.badge>
                @endif
            </div>

            @if ($results->isNotEmpty())
                <x-admin.table :headers="['City', 'Area', 'Pincode', 'Hierarchy Active States', 'Overall Result', 'Delivery Charge & Source', 'Daily Capacity']">
                    @foreach ($results as $row)
                        <tr wire:key="pincode-res-{{ $row['service_area']->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                            <td class="py-3.5 px-3 font-semibold text-primary">{{ $row['city_name'] }}</td>
                            <td class="py-3.5 px-3">
                                <div class="font-semibold text-on-surface">{{ $row['area_name'] }}</div>
                                @if ($row['area_name_kn'])
                                    <div class="text-xs text-outline">{{ $row['area_name_kn'] }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 font-data-mono font-bold text-primary">{{ $row['pincode'] }}</td>
                            <td class="py-3.5 px-3">
                                <div class="flex flex-wrap gap-1">
                                    <x-admin.badge :variant="$row['city_active'] ? 'new' : 'cancelled'">
                                        City: {{ $row['city_active'] ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                    <x-admin.badge :variant="$row['area_active'] ? 'new' : 'cancelled'">
                                        Area: {{ $row['area_active'] ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                    <x-admin.badge :variant="$row['service_area_active'] ? 'new' : 'cancelled'">
                                        Pincode: {{ $row['service_area_active'] ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </div>
                            </td>
                            <td class="py-3.5 px-3">
                                @if ($row['is_serviceable'])
                                    <x-admin.badge variant="ready" :dot="true">Serviceable</x-admin.badge>
                                @else
                                    <div class="space-y-1">
                                        <x-admin.badge variant="cancelled" :dot="true">Not Serviceable</x-admin.badge>
                                        @if ($row['failure_reason'])
                                            <p class="text-xs text-error">{{ $row['failure_reason'] }}</p>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-3">
                                <div class="font-semibold {{ $row['delivery_charge']['is_configured'] ? 'text-on-surface' : 'text-outline' }}">
                                    {{ $row['delivery_charge']['label'] }}
                                </div>
                                <div class="text-xs text-outline">{{ $row['delivery_charge']['source'] }}</div>
                            </td>
                            <td class="py-3.5 px-3 font-semibold text-primary">
                                {{ $row['capacity_label'] }}
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @else
                <div class="p-8">
                    <x-admin.empty-state
                        icon="location_off"
                        title="Unknown Pincode ({{ $testedPincode }})"
                        description="No service areas are currently configured for pincode {{ $testedPincode }}. Add an area mapping in Service Areas to enable delivery."
                    />
                </div>
            @endif
        </div>
    @endif
</div>
