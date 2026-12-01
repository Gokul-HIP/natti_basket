<div class="space-y-6">
    <x-admin.page-header
        title="Staff Management"
        subtitle="Manage operations accounts, employee profiles, role assignments, and account lifecycle statuses."
        :breadcrumbs="[['label' => 'Administration'], ['label' => 'Staff Management']]"
    >
        @can('staff.create')
            <x-admin.button variant="primary" size="md" icon="person_add" :href="route('admin.staff.create')" wire:navigate>
                Add Staff Member
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    @if (session('staff_setup_url'))
        <x-admin.alert type="warning" title="Development Mode (Mail Driver: log) — One-Time Activation Link">
            <p>
                Password setup email for <strong>{{ session('staff_setup_email') }}</strong> was written to the application log.
                You can also share this one-time activation link directly in local development:
            </p>
            <p class="mt-2 font-data-mono text-xs break-all bg-surface-container-lowest p-2 rounded border border-[#dde5df]">
                {{ session('staff_setup_url') }}
            </p>
        </x-admin.alert>
    @endif

    @if ($devSetupLink)
        <x-admin.alert type="warning" title="Development Mode (Mail Driver: log) — Password Reset Link">
            <p>One-time reset link for <strong>{{ $devSetupRecipient }}</strong>:</p>
            <p class="mt-2 font-data-mono text-xs break-all bg-surface-container-lowest p-2 rounded border border-[#dde5df]">
                {{ $devSetupLink }}
            </p>
        </x-admin.alert>
    @endif

    <!-- Summary KPI Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-admin.stat-card label="Total Accounts" :value="(string) $stats['total']" icon="group" caption="Shared identity directory" />
        <x-admin.stat-card label="Active Staff" :value="(string) $stats['active']" badge="Authenticated" badge-variant="ready" caption="Permitted to sign in" />
        <x-admin.stat-card label="Pending Activation" :value="(string) $stats['pending']" badge="Setup Link" badge-variant="preparing" caption="Awaiting initial password setup" />
        <x-admin.stat-card label="Inactive / Suspended" :value="(string) $stats['restricted']" badge="Blocked" badge-variant="danger" caption="Login & sessions blocked" />
    </div>

    <!-- Filters Bar -->
    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-4 shadow-botanical space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
            <x-admin.input
                wire:model.live.debounce.300ms="search"
                icon="search"
                placeholder="Search name, email, mobile, code..."
                aria-label="Search staff"
            />

            <x-admin.select
                wire:model.live="roleFilter"
                :options="$roleOptions"
                placeholder="All Roles"
                icon="badge"
                aria-label="Filter by role"
            />

            <x-admin.select
                wire:model.live="statusFilter"
                :options="$statusOptions"
                placeholder="All Statuses"
                icon="verified_user"
                aria-label="Filter by status"
            />

            <x-admin.select
                wire:model.live="departmentFilter"
                :options="$departmentOptions"
                placeholder="All Departments"
                icon="apartment"
                aria-label="Filter by department"
            />
        </div>
    </div>

    <!-- Staff Directory Table -->
    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
        @if ($staffMembers->count() > 0)
            <x-admin.table>
                <x-slot:head>
                    <th class="py-2.5 px-3">Emp Code</th>
                    <th class="py-2.5 px-3">
                        <button type="button" wire:click="sortBy('name')" class="inline-flex items-center gap-1 uppercase cursor-pointer hover:text-primary">
                            <span>Staff Member</span>
                            <span class="material-symbols-outlined text-[14px]">unfold_more</span>
                        </button>
                    </th>
                    <th class="py-2.5 px-3">Mobile</th>
                    <th class="py-2.5 px-3">Role</th>
                    <th class="py-2.5 px-3">Designation &amp; Dept</th>
                    <th class="py-2.5 px-3">Status</th>
                    <th class="py-2.5 px-3">Joining</th>
                    <th class="py-2.5 px-3">
                        <button type="button" wire:click="sortBy('last_login_at')" class="inline-flex items-center gap-1 uppercase cursor-pointer hover:text-primary">
                            <span>Last Login</span>
                            <span class="material-symbols-outlined text-[14px]">unfold_more</span>
                        </button>
                    </th>
                    <th class="py-2.5 px-3 text-right">Actions</th>
                </x-slot:head>

                @foreach ($staffMembers as $member)
                    @php
                        $status = $member->resolvedStatus();
                        $profile = $member->staffProfile;
                        $roleName = $member->getRoleNames()->first() ?? 'Unassigned';
                    @endphp
                    <tr wire:key="staff-row-{{ $member->id }}" class="hover:bg-surface transition-colors">
                        <td class="py-3 px-3 font-data-mono font-bold text-primary whitespace-nowrap">
                            {{ $profile?->employee_code ?? '—' }}
                        </td>
                        <td class="py-3 px-3">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-full bg-surface-container-low text-primary-container font-bold text-xs flex items-center justify-center shrink-0">
                                    {{ $member->initials() }}
                                </div>
                                <div class="min-w-0">
                                    <a href="{{ route('admin.staff.show', $member) }}" wire:navigate class="font-semibold text-primary hover:text-secondary truncate block">
                                        {{ $member->name }}
                                    </a>
                                    <span class="text-outline text-body-sm truncate block">{{ $member->email }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="py-3 px-3 font-data-mono text-on-surface whitespace-nowrap">
                            {{ $member->mobile_number ?? $profile?->contact_number ?? '—' }}
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap">
                            <x-admin.badge :variant="$roleName === $superAdminRoleName ? 'new' : 'assigned'">
                                {{ $roleName }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3 px-3">
                            <div class="text-on-surface font-medium">{{ $profile?->designation ?? '—' }}</div>
                            <div class="text-outline text-body-sm">{{ $profile?->department ?? '—' }}</div>
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap">
                            <x-admin.badge :variant="$status->badgeVariant()" :dot="true">
                                {{ $status->label() }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3 px-3 font-data-mono text-body-sm text-on-surface-variant whitespace-nowrap">
                            {{ $profile?->joining_date?->format('d M Y') ?? '—' }}
                        </td>
                        <td class="py-3 px-3 font-data-mono text-body-sm text-outline whitespace-nowrap">
                            {{ $member->last_login_at?->diffForHumans() ?? 'Never' }}
                        </td>
                        <td class="py-3 px-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1">
                                <x-admin.button variant="ghost" size="xs" icon="visibility" :href="route('admin.staff.show', $member)" wire:navigate title="View details" />

                                @can('update', $member)
                                    <x-admin.button variant="ghost" size="xs" icon="edit" :href="route('admin.staff.edit', $member)" wire:navigate title="Edit staff" />
                                @endcan

                                @can('resetPassword', $member)
                                    <x-admin.button
                                        variant="ghost"
                                        size="xs"
                                        icon="lock_reset"
                                        wire:click="sendPasswordReset({{ $member->id }})"
                                        title="Send password reset link"
                                    />
                                @endcan

                                @can('changeStatus', $member)
                                    @if ($member->id !== auth()->id())
                                        @if ($status !== \App\Enums\AccountStatus::Active)
                                            <x-admin.button
                                                variant="secondary"
                                                size="xs"
                                                wire:click="prepareStatusChange({{ $member->id }}, 'active')"
                                            >
                                                Activate
                                            </x-admin.button>
                                        @else
                                            <x-admin.button
                                                variant="outline"
                                                size="xs"
                                                wire:click="prepareStatusChange({{ $member->id }}, 'inactive')"
                                            >
                                                Deactivate
                                            </x-admin.button>
                                            <x-admin.button
                                                variant="danger"
                                                size="xs"
                                                wire:click="prepareStatusChange({{ $member->id }}, 'suspended')"
                                            >
                                                Suspend
                                            </x-admin.button>
                                        @endif
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            <x-admin.pagination :paginator="$staffMembers" />
        @else
            <x-admin.empty-state
                icon="group_off"
                title="No matching staff accounts found"
                description="Adjust your filters or add a new operations staff member."
            />
        @endif
    </div>

    <!-- Status Confirmation Modal -->
    <x-admin.modal name="confirm-staff-status" title="Confirm Account Status Change" maxWidth="md">
        <div class="space-y-4">
            <p class="font-body-md text-on-surface">
                Are you sure you want to change this account's status to
                <strong class="uppercase">{{ str_replace('_', ' ', $pendingStatusAction) }}</strong>?
                Inactive and suspended accounts are immediately blocked from signing in or continuing active sessions.
            </p>

            <x-admin.input
                label="Audit Reason (Optional)"
                wire:model="statusReason"
                placeholder="e.g., Shift rotation completed, policy violation, onboarding..."
            />
        </div>

        <x-slot:footer>
            <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'confirm-staff-status')">
                Cancel
            </x-admin.button>
            <x-admin.button
                :variant="$pendingStatusAction === 'suspended' ? 'danger' : 'primary'"
                size="sm"
                wire:click="confirmStatusChange"
            >
                Confirm Change
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
