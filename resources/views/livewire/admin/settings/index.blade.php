<div class="space-y-6">
    <x-admin.page-header
        title="System Settings"
        subtitle="Control admin operations, order minimum thresholds, and application-level maintenance mode."
    />

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Section 1: Order Settings --}}
        <x-admin.card title="1. Order Settings" subtitle="Minimum order value applies after discounts and excludes delivery charges">
            <form wire:submit="saveMinimumOrderValue" class="space-y-4">
                <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 text-xs">
                    <span class="text-[var(--nb-text-secondary)]">Current Configured Value:</span>
                    <span class="ml-1 font-bold text-[var(--nb-text-primary)]">₹{{ number_format((float) $minimumOrderValueRupees, 2) }}</span>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">
                        Minimum Order Value (₹)
                    </label>
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="minimumOrderValueRupees"
                        @cannot('settings.update') disabled @endcannot
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    />
                    @error('minimumOrderValueRupees') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                <p class="text-xs text-[var(--nb-text-secondary)]">
                    Default: ₹1,000.00. Checked against discounted product subtotal (subtotal − discount) excluding delivery charges. Existing historical orders are never recalculated.
                </p>

                @can('settings.update')
                    <x-admin.button type="submit" wire:loading.attr="disabled" variant="primary" size="sm">Save Order Settings</x-admin.button>
                @endcan
            </form>
        </x-admin.card>

        {{-- Section 2: Maintenance Mode --}}
        <x-admin.card title="2. Maintenance Mode" subtitle="Restrict non-admin roles while Admin and Super Admin retain full access">
            <form wire:submit="saveMaintenanceMode" class="space-y-4">
                <div class="flex items-center justify-between rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                    <div>
                        <div class="flex items-center gap-2 text-sm font-semibold text-[var(--nb-text-primary)]">
                            <span>Maintenance Status</span>
                            <x-admin.badge :variant="$maintenanceEnabled ? 'warning' : 'success'">
                                {{ $maintenanceEnabled ? 'Enabled' : 'Disabled' }}
                            </x-admin.badge>
                        </div>
                        <div class="mt-0.5 text-xs text-[var(--nb-text-secondary)]">
                            Delivery Partners, Store Managers, Packing Staff, and other roles will see the branded maintenance page.
                        </div>
                    </div>
                    <input
                        type="checkbox"
                        wire:model="maintenanceEnabled"
                        @cannot('settings.update') disabled @endcannot
                        class="h-4 w-4"
                    />
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Maintenance Message</label>
                    <textarea
                        rows="3"
                        wire:model="maintenanceMessage"
                        @cannot('settings.update') disabled @endcannot
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    ></textarea>
                    @error('maintenanceMessage') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                @can('settings.update')
                    <x-admin.button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:confirm="Save maintenance mode settings? Non-admin users will be restricted immediately when enabled."
                        variant="primary"
                        size="sm"
                    >
                        Save Maintenance Settings
                    </x-admin.button>
                @endcan
            </form>
        </x-admin.card>
    </div>

    {{-- Section 3: Audit & Last Updated Information --}}
    <x-admin.card title="3. Audit & Last Updated Information" subtitle="Latest recorded maintenance configuration metadata">
        <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
            <div>
                <div class="text-xs text-[var(--nb-text-secondary)]">Current Status</div>
                <div class="mt-1 font-medium text-[var(--nb-text-primary)]">{{ $maintenanceEnabled ? 'Maintenance Enabled' : 'Normal Operations' }}</div>
            </div>
            <div>
                <div class="text-xs text-[var(--nb-text-secondary)]">Last Updated By</div>
                <div class="mt-1 font-medium text-[var(--nb-text-primary)]">{{ $maintenanceUpdatedBy ?? 'System Default' }}</div>
            </div>
            <div>
                <div class="text-xs text-[var(--nb-text-secondary)]">Last Updated At</div>
                <div class="mt-1 font-medium text-[var(--nb-text-primary)]">{{ $maintenanceUpdatedAt ?? 'Not modified yet' }}</div>
            </div>
        </div>
    </x-admin.card>
</div>
