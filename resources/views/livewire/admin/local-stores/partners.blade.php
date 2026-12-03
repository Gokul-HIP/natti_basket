<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">Delivery Partners — {{ $store->name }}</h1>
            <p class="font-body-md text-on-surface-variant">
                Link unlinked active delivery partners to <span class="font-data-mono font-semibold text-primary">{{ $store->store_code }}</span>. Partners remain eligible only in overlapping service areas.
            </p>
        </div>
        <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.local-stores.show', $store)">Store Details</x-admin.button>
    </div>

    <!-- Link Partner Card -->
    <div class="bg-card rounded-card border border-card-border p-5 shadow-card">
        <form wire:submit="linkPartner" class="flex flex-col sm:flex-row sm:items-end gap-3">
            <div class="flex-1">
                <x-admin.select
                    label="Link Eligible Delivery Partner"
                    name="selectedPartnerId"
                    wire:model="selectedPartnerId"
                    :options="$eligiblePartnerOptions"
                    placeholder="Select active unlinked partner..."
                />
            </div>
            <x-admin.button type="submit" variant="primary" icon="link">Link to Store</x-admin.button>
        </form>
    </div>

    <!-- Active Links -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="px-5 py-3.5 border-b border-border-subtle font-title-sm text-primary">
            Active Store Partners ({{ $activeLinks->count() }})
        </div>
        @if ($activeLinks->count() > 0)
            <x-admin.table :headers="['Partner', 'Vehicle', 'Availability', 'Store ∩ Partner Coverage', 'Linked Since', 'Actions']">
                @foreach ($activeLinks as $link)
                    @php
                        $partner = $link->deliveryPartner;
                        $overlapAreas = $partner->serviceAreas->whereIn('id', $storeAreaIds);
                    @endphp
                    <tr wire:key="active-link-{{ $link->id }}">
                        <td class="py-3 px-3">
                            <div class="font-semibold text-primary">{{ $partner->user->name }}</div>
                            <div class="font-data-mono text-body-sm text-outline">{{ $partner->partner_code }} • {{ $partner->user->mobile_number }}</div>
                        </td>
                        <td class="py-3 px-3 text-body-sm">
                            {{ $partner->vehicle_type?->label() }} ({{ $partner->vehicle_registration_number }})
                        </td>
                        <td class="py-3 px-3">
                            <x-admin.badge :variant="$partner->availability_status?->badgeVariant() ?? 'neutral'">
                                {{ $partner->availability_status?->label() }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3 px-3">
                            @if ($overlapAreas->count() > 0)
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($overlapAreas as $sa)
                                        <span class="inline-flex rounded px-1.5 py-0.5 bg-badge-success-bg text-badge-success-text font-data-mono text-[11px] font-bold">{{ $sa->pincode }}</span>
                                    @endforeach
                                </div>
                            @else
                                <span class="text-body-sm text-danger">No overlapping service areas</span>
                            @endif
                        </td>
                        <td class="py-3 px-3 text-body-sm text-outline">{{ $link->linked_at?->format('d M Y') }}</td>
                        <td class="py-3 px-3">
                            <x-admin.button variant="outline" size="xs" icon="link_off" wire:click="prepareUnlink({{ $partner->id }})">Unlink</x-admin.button>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @else
            <div class="p-8">
                <x-admin.empty-state icon="handshake" title="No active linked partners" description="Select an active unlinked partner above to link them to this store." />
            </div>
        @endif
    </div>

    <!-- Historical Links -->
    @if ($historicalLinks->count() > 0)
        <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
            <div class="px-5 py-3.5 border-b border-border-subtle font-title-sm text-primary">
                Historical Store–Partner Links ({{ $historicalLinks->count() }})
            </div>
            <x-admin.table :headers="['Partner', 'Linked At', 'Unlinked At', 'Reason']">
                @foreach ($historicalLinks as $hist)
                    <tr wire:key="hist-link-{{ $hist->id }}">
                        <td class="py-2.5 px-3 text-body-sm font-semibold text-primary">{{ $hist->deliveryPartner?->user?->name }} ({{ $hist->deliveryPartner?->partner_code }})</td>
                        <td class="py-2.5 px-3 text-body-sm text-outline">{{ $hist->linked_at?->format('d M Y H:i') }}</td>
                        <td class="py-2.5 px-3 text-body-sm text-outline">{{ $hist->unlinked_at?->format('d M Y H:i') }}</td>
                        <td class="py-2.5 px-3 text-body-sm text-on-surface-variant">{{ $hist->unlink_reason ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    @endif

    <x-admin.modal name="unlink-partner-modal" title="Unlink Delivery Partner" maxWidth="md">
        <form wire:submit="confirmUnlink" class="space-y-4">
            <p class="text-body-md text-on-surface">
                Unlinking <strong>{{ $pendingUnlinkPartnerName }}</strong> will preserve their partner account, service-area coverage, independent auto-assignment preference, and historical relationship record.
            </p>
            <x-admin.input label="Reason (Optional)" name="unlinkReason" wire:model="unlinkReason" placeholder="e.g. Reassigning to another hub" />
            <div class="flex justify-end gap-2 pt-3 border-t border-border-subtle">
                <x-admin.button type="button" variant="outline" @click="$dispatch('close-modal', 'unlink-partner-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="danger" icon="link_off">Confirm Unlink</x-admin.button>
            </div>
        </form>
    </x-admin.modal>
</div>
