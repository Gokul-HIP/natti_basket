<div class="space-y-6">
    <x-admin.page-header
        title="Agronomists"
        subtitle="Manage qualified agronomist profiles, credentials, and product verification eligibility."
    >
        @can('agronomists.create')
            <x-admin.button href="{{ route('admin.agronomists.create') }}" variant="primary" icon="person_add">
                Add Agronomist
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
                    placeholder="Name, code, qualification..."
                    class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Status</label>
                <select wire:model.live="status" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($agronomists->isEmpty())
            <x-admin.empty-state
                icon="verified_user"
                title="No agronomists found"
                description="Add an agronomist profile to begin product verification."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Agronomist</th>
                            <th class="px-4 py-3">Qualification & Credentials</th>
                            <th class="px-4 py-3">Verified Products</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($agronomists as $agronomist)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @php $photoUrl = $agronomist->photo_url; @endphp
                                        <div class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] text-[var(--nb-text-secondary)]">
                                            @if ($photoUrl)
                                                <img
                                                    src="{{ $photoUrl }}"
                                                    alt="{{ $agronomist->name }}"
                                                    class="h-full w-full object-cover"
                                                    onerror="console.warn('Failed to load agronomist photo:', this.src);this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');"
                                                />
                                                <span class="hidden flex h-full w-full items-center justify-center">
                                                    <x-admin.lucide name="user-round" class="h-5 w-5" />
                                                </span>
                                            @else
                                                <x-admin.lucide name="user-round" class="h-5 w-5" />
                                            @endif
                                        </div>
                                        <div>
                                            <a href="{{ route('admin.agronomists.show', $agronomist) }}" class="font-semibold text-[var(--nb-brand-secondary)] hover:underline">
                                                {{ $agronomist->name }}
                                            </a>
                                            <div class="text-xs text-[var(--nb-text-secondary)]">{{ $agronomist->agronomist_code }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $agronomist->qualification }}</div>
                                    @if ($agronomist->credentials)
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $agronomist->credentials }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">
                                    {{ $agronomist->current_verified_products_count }}
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$agronomist->is_active ? 'success' : 'danger'">
                                        {{ $agronomist->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @can('agronomists.toggle-status')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleStatus({{ $agronomist->id }})">
                                                {{ $agronomist->is_active ? 'Deactivate' : 'Activate' }}
                                            </x-admin.button>
                                        @endcan
                                        @can('agronomists.update')
                                            <x-admin.button href="{{ route('admin.agronomists.edit', $agronomist) }}" variant="secondary" size="sm">
                                                Edit
                                            </x-admin.button>
                                        @endcan
                                        <x-admin.button href="{{ route('admin.agronomists.show', $agronomist) }}" variant="primary" size="sm">
                                            View
                                        </x-admin.button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $agronomists->links() }}
            </div>
        @endif
    </x-admin.card>
</div>
