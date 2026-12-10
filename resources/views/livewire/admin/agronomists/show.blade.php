<div class="space-y-6">
    <x-admin.page-header
        title="{{ $agronomist->name }}"
        subtitle="{{ $agronomist->agronomist_code }} • {{ $agronomist->qualification }}"
    >
        <div class="flex flex-wrap items-center gap-2">
            @can('agronomists.toggle-status')
                <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleStatus">
                    {{ $agronomist->is_active ? 'Deactivate' : 'Activate' }}
                </x-admin.button>
            @endcan
            @can('agronomists.update')
                <x-admin.button href="{{ route('admin.agronomists.edit', $agronomist) }}" variant="primary" size="sm">
                    Edit Profile
                </x-admin.button>
            @endcan
            <x-admin.button href="{{ route('admin.agronomists.index') }}" variant="secondary" size="sm">Back</x-admin.button>
        </div>
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-admin.card title="Profile Details">
            <div class="space-y-4 text-sm">
                <div class="flex items-center gap-4">
                    @if ($agronomist->photo_path)
                        <img src="{{ route('admin.catalogue.media', ['path' => $agronomist->photo_path]) }}" alt="{{ $agronomist->name }}" class="h-16 w-16 rounded-full border border-[var(--nb-border)] object-cover" />
                    @endif
                    <div>
                        <div class="font-semibold text-[var(--nb-text-primary)]">{{ $agronomist->name }}</div>
                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $agronomist->qualification }}</div>
                        <div class="mt-1">
                            <x-admin.badge :variant="$agronomist->is_active ? 'success' : 'danger'">
                                {{ $agronomist->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </div>
                    </div>
                </div>
                @if ($agronomist->credentials)
                    <div>
                        <div class="text-xs text-[var(--nb-text-secondary)]">Credentials</div>
                        <div class="text-[var(--nb-text-primary)]">{{ $agronomist->credentials }}</div>
                    </div>
                @endif
                @if ($agronomist->short_bio)
                    <div>
                        <div class="text-xs text-[var(--nb-text-secondary)]">Biography</div>
                        <div class="text-[var(--nb-text-primary)]">{{ $agronomist->short_bio }}</div>
                    </div>
                @endif
            </div>
        </x-admin.card>

        <div class="lg:col-span-2">
            <x-admin.card title="Product Verification History" :padding="false">
                @if ($agronomist->verifications->isEmpty())
                    <x-admin.empty-state icon="fact_check" title="No verifications yet" description="No products have been linked to this agronomist yet." />
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                            <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                                <tr>
                                    <th class="px-4 py-3">Product</th>
                                    <th class="px-4 py-3">Status</th>
                                    <th class="px-4 py-3">Verified Date</th>
                                    <th class="px-4 py-3">Current</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--nb-border)]">
                                @foreach ($agronomist->verifications as $ver)
                                    <tr>
                                        <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">
                                            {{ $ver->product?->name }} ({{ $ver->product?->sku }})
                                        </td>
                                        <td class="px-4 py-3">
                                            <x-admin.badge :variant="$ver->status->badgeColor()">{{ $ver->status->label() }}</x-admin.badge>
                                        </td>
                                        <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $ver->verified_at?->format('d M Y') ?? '—' }}</td>
                                        <td class="px-4 py-3">
                                            <x-admin.badge :variant="$ver->is_current ? 'success' : 'neutral'">
                                                {{ $ver->is_current ? 'Current' : 'Historical' }}
                                            </x-admin.badge>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.card>
        </div>
    </div>
</div>
