<div class="space-y-6">
    {{-- Header card --}}
    <div class="rounded-2xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-5 shadow-xs sm:p-6">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                @php $photoUrl = $agronomist->photo_url; @endphp
                <div class="relative flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-full border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] text-xl font-bold text-[var(--nb-brand-secondary)]">
                    @if ($photoUrl)
                        <img
                            src="{{ $photoUrl }}"
                            alt="{{ $agronomist->name }}"
                            class="h-full w-full object-cover"
                            onerror="console.warn('Failed to load agronomist photo:', this.src);this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');"
                        />
                        <span class="hidden flex h-full w-full items-center justify-center">{{ $initials }}</span>
                    @else
                        <span>{{ $initials }}</span>
                    @endif
                </div>

                <div class="min-w-0 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-2xl font-bold tracking-tight text-[var(--nb-text-primary)]">{{ $agronomist->name }}</h1>
                        <x-admin.badge variant="neutral">{{ $agronomist->agronomist_code }}</x-admin.badge>
                        <x-admin.badge :variant="$agronomist->is_active ? 'success' : 'danger'">
                            {{ $agronomist->is_active ? 'Active' : 'Inactive' }}
                        </x-admin.badge>
                    </div>

                    @if ($agronomist->qualification)
                        <p class="text-sm text-[var(--nb-text-secondary)]">{{ $agronomist->qualification }}</p>
                    @endif

                    @if ($credentialChips !== [])
                        <div class="flex flex-wrap gap-1.5 pt-0.5">
                            @foreach ($credentialChips as $chip)
                                <span class="inline-flex items-center rounded-full border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] px-2.5 py-0.5 text-xs font-medium text-[var(--nb-text-secondary)]">
                                    {{ $chip }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 lg:shrink-0">
                @can('agronomists.update')
                    <x-admin.button href="{{ route('admin.agronomists.edit', $agronomist) }}" variant="primary" size="sm">
                        Edit Profile
                    </x-admin.button>
                @endcan
                @can('agronomists.toggle-status')
                    <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleStatus">
                        {{ $agronomist->is_active ? 'Deactivate' : 'Activate' }}
                    </x-admin.button>
                @endcan
                <x-admin.button href="{{ route('admin.agronomists.index') }}" variant="secondary" size="sm">Back</x-admin.button>
            </div>
        </div>
    </div>

    @if ($oneTimeSetupUrl)
        <x-admin.alert variant="info" title="One-Time Portal Setup / Reset Link">
            <div class="space-y-2 text-xs">
                <p>Share this one-time link securely with {{ $agronomist->name }}. It is shown once and is never stored in audit logs.</p>
                <div class="break-all rounded-md border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 font-mono text-[var(--nb-text-primary)]">
                    {{ $oneTimeSetupUrl }}
                </div>
                <div>
                    <x-admin.button type="button" size="sm" variant="secondary" wire:click="dismissSetupUrl">Dismiss</x-admin.button>
                </div>
            </div>
        </x-admin.alert>
    @endif

    {{-- Stat tiles --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-4 shadow-xs">
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Verified Products</div>
            <div class="mt-1.5 text-2xl font-bold tabular-nums text-[var(--nb-text-primary)]" data-testid="stat-verified">{{ $verifiedCount }}</div>
        </div>
        <div class="rounded-2xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-4 shadow-xs">
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Pending</div>
            <div class="mt-1.5 text-2xl font-bold tabular-nums text-[var(--nb-text-primary)]" data-testid="stat-pending">{{ $pendingCount }}</div>
        </div>
        <div class="rounded-2xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-4 shadow-xs">
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Rejected</div>
            <div class="mt-1.5 text-2xl font-bold tabular-nums text-[var(--nb-text-primary)]" data-testid="stat-rejected">{{ $rejectedCount }}</div>
        </div>
        <div class="rounded-2xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-4 shadow-xs">
            <div class="text-xs font-medium uppercase tracking-wide text-[var(--nb-text-secondary)]">Last Verification</div>
            <div class="mt-1.5 text-lg font-bold text-[var(--nb-text-primary)]" data-testid="stat-last-verified">{{ $lastVerifiedAt ?? '—' }}</div>
        </div>
    </div>

    {{-- Main 2-column body --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Left column --}}
        <div class="space-y-6">
            <x-admin.card title="Profile">
                <div class="space-y-4 text-sm">
                    @if ($agronomist->credentials)
                        <div>
                            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Credentials</div>
                            <div class="mt-1 leading-relaxed text-[var(--nb-text-primary)]">{{ $agronomist->credentials }}</div>
                        </div>
                    @endif
                    @if ($agronomist->short_bio)
                        <div>
                            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Biography</div>
                            <div class="mt-1 leading-relaxed text-[var(--nb-text-primary)]">{{ $agronomist->short_bio }}</div>
                        </div>
                    @endif
                    @if (! $agronomist->credentials && ! $agronomist->short_bio)
                        <p class="text-xs text-[var(--nb-text-secondary)]">No additional profile details recorded.</p>
                    @endif
                </div>
            </x-admin.card>

            <x-admin.card title="Portal Login Account">
                <div class="space-y-4 text-sm">
                    @if ($agronomist->user)
                        <div class="space-y-2">
                            <div>
                                <div class="text-xs text-[var(--nb-text-secondary)]">Login Email</div>
                                <div class="break-all font-medium text-[var(--nb-text-primary)]">{{ $agronomist->user->email }}</div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <x-admin.badge :variant="$agronomist->hasActivePortalAccount() ? 'success' : 'warning'">
                                    {{ $agronomist->hasActivePortalAccount() ? 'Portal Eligible' : 'Portal Inactive' }}
                                </x-admin.badge>
                                <x-admin.badge :variant="$agronomist->portal_access_enabled ? 'success' : 'danger'">
                                    Access: {{ $agronomist->portal_access_enabled ? 'Enabled' : 'Suspended' }}
                                </x-admin.badge>
                            </div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">
                                Account Status: {{ $agronomist->user->account_status?->value ?? 'Active' }}
                                @if ($agronomist->account_invited_at)
                                    • Invited {{ $agronomist->account_invited_at->format('d M Y') }}
                                @endif
                                @if ($agronomist->account_suspended_at)
                                    • Suspended {{ $agronomist->account_suspended_at->format('d M Y') }}
                                @endif
                            </div>
                        </div>
                        @can('agronomists.manage-account')
                            <div class="flex flex-wrap gap-2 pt-2">
                                <x-admin.button type="button" size="sm" variant="secondary" wire:click="togglePortalAccess">
                                    {{ $agronomist->portal_access_enabled ? 'Suspend Portal Access' : 'Activate Portal Access' }}
                                </x-admin.button>
                                <x-admin.button type="button" size="sm" variant="secondary" wire:click="initiatePasswordReset">
                                    Password Reset Link
                                </x-admin.button>
                            </div>
                        @endcan
                    @else
                        <p class="text-xs text-[var(--nb-text-secondary)]">
                            No portal login account is linked yet. Create a portal account so this agronomist can sign in and review assigned products.
                        </p>
                        @can('agronomists.manage-account')
                            <x-admin.button type="button" size="sm" variant="primary" wire:click="openCreatePortalModal">
                                Create Portal Account
                            </x-admin.button>
                        @endcan
                    @endif
                </div>
            </x-admin.card>
        </div>

        {{-- Right column: Verification history --}}
        <div class="lg:col-span-2">
            <div class="rounded-2xl border border-[var(--nb-border)] bg-[var(--nb-surface)] shadow-xs">
                <div class="space-y-4 border-b border-[var(--nb-border)] p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-[var(--nb-text-primary)]">Product Verification History</h2>
                            <p class="text-xs text-[var(--nb-text-secondary)]">All products assigned to or verified by {{ $agronomist->name }}</p>
                        </div>
                        <div class="w-full sm:w-64">
                            <input
                                type="text"
                                wire:model.live.debounce.300ms="historySearch"
                                placeholder="Search product name or SKU..."
                                class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-sm text-[var(--nb-text-primary)]"
                            />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Filter verifications">
                        @php
                            $filterTabs = [
                                ['key' => 'all', 'label' => 'All', 'count' => $totalCount],
                                ['key' => 'verified', 'label' => 'Verified', 'count' => $verifiedCount],
                                ['key' => 'pending', 'label' => 'Pending', 'count' => $pendingCount],
                                ['key' => 'rejected', 'label' => 'Rejected', 'count' => $rejectedCount],
                            ];
                        @endphp
                        @foreach ($filterTabs as $ft)
                            <button
                                type="button"
                                role="tab"
                                aria-selected="{{ $historyStatus === $ft['key'] ? 'true' : 'false' }}"
                                wire:click="setHistoryStatus('{{ $ft['key'] }}')"
                                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors {{ $historyStatus === $ft['key']
                                    ? 'border-[var(--nb-brand-secondary)] bg-[var(--nb-brand-secondary)] text-white'
                                    : 'border-[var(--nb-border)] bg-[var(--nb-surface-muted)] text-[var(--nb-text-secondary)] hover:text-[var(--nb-text-primary)]' }}"
                            >
                                <span>{{ $ft['label'] }}</span>
                                <span class="tabular-nums opacity-80">{{ $ft['count'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($verifications->isEmpty())
                    <div class="p-6">
                        <x-admin.empty-state
                            icon="fact_check"
                            title="No matching verifications"
                            description="No products match the selected filter and search."
                        />
                    </div>
                @else
                    <div class="divide-y divide-[var(--nb-border)]">
                        @foreach ($verifications as $ver)
                            @php
                                $product = $ver->product;
                                $thumbUrl = $product?->primaryImage?->path
                                    ? route('admin.catalogue.media', ['path' => $product->primaryImage->path], false)
                                    : null;
                            @endphp
                            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between" wire:key="ver-{{ $ver->id }}">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] text-[var(--nb-text-secondary)]">
                                        @if ($thumbUrl)
                                            <img src="{{ $thumbUrl }}" alt="" class="h-full w-full object-cover" onerror="this.remove();" />
                                        @else
                                            <x-admin.lucide name="package" class="h-4 w-4" />
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        @if ($product)
                                            <a href="{{ route('admin.products.show', $product) }}" class="block truncate text-sm font-semibold text-[var(--nb-brand-secondary)] hover:underline">
                                                {{ $product->name }}
                                            </a>
                                            <div class="text-xs text-[var(--nb-text-secondary)]">{{ $product->sku }}</div>
                                        @else
                                            <span class="text-sm text-[var(--nb-text-secondary)]">Deleted product</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 sm:shrink-0">
                                    <x-admin.badge :variant="$ver->status->badgeColor()">{{ $ver->status->label() }}</x-admin.badge>
                                    <span class="text-xs text-[var(--nb-text-secondary)]">{{ $ver->verified_at?->format('d M Y') ?? '—' }}</span>
                                    <x-admin.badge :variant="$ver->is_current ? 'success' : 'neutral'">
                                        {{ $ver->is_current ? 'Current' : 'Historical' }}
                                    </x-admin.badge>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($verifications->hasPages())
                        <div class="border-t border-[var(--nb-border)] px-5 py-3">
                            {{ $verifications->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <x-admin.modal name="create-portal-account-modal" title="Create Agronomist Portal Account" maxWidth="lg">
        <form wire:submit="createPortalAccount" class="space-y-4">
            <x-admin.input
                label="Login Email"
                type="email"
                wire:model="portalEmail"
                required
                :error="$errors->first('portalEmail')"
            />
            <x-admin.input
                label="Mobile Number (Optional)"
                type="text"
                wire:model="portalMobileNumber"
                :error="$errors->first('portalMobileNumber')"
            />
            <x-admin.input
                label="Temporary Password (Optional)"
                type="password"
                wire:model="portalPassword"
                :error="$errors->first('portalPassword')"
                hint="Leave blank to generate a one-time setup link."
            />
            <div class="flex justify-end gap-2 pt-2">
                <x-admin.button type="button" variant="secondary" @click="$dispatch('close-modal', 'create-portal-account-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary">Create Account</x-admin.button>
            </div>
        </form>
    </x-admin.modal>
</div>
