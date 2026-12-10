<div class="space-y-6">
    <x-admin.page-header
        title="Product Verification"
        subtitle="Link products to qualified agronomists and track verification status."
    >
        @can('product-verifications.create')
            <x-admin.button type="button" variant="primary" icon="verified" wire:click="openVerifyModal">
                Record Verification
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Product name, SKU, agronomist..."
                    class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Verification Status</label>
                <select wire:model.live="statusFilter" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Statuses</option>
                    @foreach ($statusOptions as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($verifications->isEmpty())
            <x-admin.empty-state
                icon="verified"
                title="No product verifications"
                description="Record a product verification to display 'Checked by a Qualified Agronomist' on approved products."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Agronomist</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Verification Date</th>
                            <th class="px-4 py-3">Customer Display</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($verifications as $ver)
                            @php
                                $qualified = $ver->isQualifiedForCustomerDisplay();
                            @endphp
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[var(--nb-text-primary)]">{{ $ver->product?->name }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $ver->product?->sku }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $ver->agronomist?->name }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">
                                        {{ $ver->agronomist?->qualification }}
                                        @if ($ver->agronomist && ! $ver->agronomist->is_active)
                                            <span class="font-semibold text-danger">(Inactive)</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$ver->status->badgeColor()">{{ $ver->status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">
                                    {{ $ver->verified_at?->format('d M Y') ?? '—' }}
                                </td>
                                <td class="px-4 py-3">
                                    @if ($qualified)
                                        <x-admin.badge variant="success">Checked by a Qualified Agronomist</x-admin.badge>
                                    @else
                                        <x-admin.badge variant="neutral">Not Displayed</x-admin.badge>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="openHistoryModal({{ $ver->product_id }})">
                                            History
                                        </x-admin.button>
                                        @can('product-verifications.update')
                                            <x-admin.button type="button" variant="primary" size="sm" wire:click="openVerifyModal({{ $ver->product_id }})">
                                                Update
                                            </x-admin.button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $verifications->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal name="record-product-verification-modal" title="Record Product Verification" maxWidth="lg">
        <form wire:submit="saveVerification" class="space-y-4 text-sm">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Product</label>
                <select wire:model="productId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">Select product...</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->sku }})</option>
                    @endforeach
                </select>
                @error('productId') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                @error('product_id') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Agronomist</label>
                <select wire:model="agronomistId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">Select agronomist...</option>
                    @foreach ($agronomists as $agr)
                        <option value="{{ $agr->id }}">
                            {{ $agr->name }} ({{ $agr->agronomist_code }}){{ $agr->is_active ? '' : ' [Inactive]' }}
                        </option>
                    @endforeach
                </select>
                @error('agronomistId') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                @error('agronomist_id') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Verification Status</label>
                    <select wire:model="status" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                        @foreach ($statusOptions as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Verification Date</label>
                    <input type="date" wire:model="verifiedAt" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                    @error('verifiedAt') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Verification Note</label>
                <textarea wire:model="verificationNote" rows="3" placeholder="Inspection remarks, residue/organic check summary..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                @error('verificationNote') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Optional Supporting Document / Image (JPEG, PNG, WebP, PDF)</label>
                <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" wire:model="documentUpload" class="block w-full text-xs text-[var(--nb-text-secondary)]" />
                @error('documentUpload') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', { name: 'record-product-verification-modal' })">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm">Save Verification</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <x-admin.modal name="verification-history-modal" title="Verification History" maxWidth="xl">
        @if ($historyRecords->isEmpty())
            <p class="text-sm text-[var(--nb-text-secondary)]">No verification history available.</p>
        @else
            <div class="divide-y divide-[var(--nb-border)] text-sm">
                @foreach ($historyRecords as $item)
                    <div class="py-3 flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $item->agronomist?->name }}</div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">
                                Date: {{ $item->verified_at?->format('d M Y') ?? '—' }}
                                • Recorded by: {{ $item->createdBy?->name ?? 'System' }}
                            </div>
                            @if ($item->verification_note)
                                <div class="mt-1 text-xs text-[var(--nb-text-primary)]">{{ $item->verification_note }}</div>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <x-admin.badge :variant="$item->status->badgeColor()">{{ $item->status->label() }}</x-admin.badge>
                            @if ($item->is_current)
                                <x-admin.badge variant="info">Current</x-admin.badge>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-admin.modal>
</div>
