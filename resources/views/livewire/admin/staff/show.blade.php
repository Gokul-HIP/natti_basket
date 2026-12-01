<div class="space-y-6">
    <x-admin.page-header
        :title="$staffUser->name"
        :subtitle="$staffUser->email"
        :badge="$status->label()"
        :breadcrumbs="[
            ['label' => 'Administration'],
            ['label' => 'Staff Management', 'url' => route('admin.staff.index')],
            ['label' => $staffUser->name],
        ]"
    >
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.staff.index')" wire:navigate>
            All Staff
        </x-admin.button>

        @can('update', $staffUser)
            <x-admin.button variant="secondary" size="sm" icon="edit" :href="route('admin.staff.edit', $staffUser)" wire:navigate>
                Edit Staff
            </x-admin.button>
        @endcan

        @can('resetPassword', $staffUser)
            <x-admin.button variant="outline" size="sm" icon="lock_reset" wire:click="sendPasswordReset">
                Send Password Reset
            </x-admin.button>
        @endcan

        @can('changeStatus', $staffUser)
            @if ($staffUser->id !== auth()->id())
                @if ($status !== \App\Enums\AccountStatus::Active)
                    <x-admin.button variant="primary" size="sm" icon="check_circle" wire:click="changeStatus('active')">
                        Activate
                    </x-admin.button>
                @else
                    <x-admin.button variant="danger" size="sm" icon="block" wire:click="changeStatus('suspended')">
                        Suspend
                    </x-admin.button>
                @endif
            @endif
        @endcan
    </x-admin.page-header>

    @if ($devSetupLink)
        <x-admin.alert type="warning" title="Development Mode (Mail Driver: log) — One-Time Reset Link">
            <p class="font-data-mono text-xs break-all bg-surface-container-lowest p-2 rounded border border-[#dde5df]">
                {{ $devSetupLink }}
            </p>
        </x-admin.alert>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left: Personal & Employee Details -->
        <div class="lg:col-span-5 space-y-6">
            <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
                <div class="flex items-center gap-3.5 pb-4 border-b border-[#dde5df]">
                    <div class="w-12 h-12 rounded-2xl bg-primary-container text-on-primary flex items-center justify-center font-headline-md font-bold">
                        {{ $staffUser->initials() }}
                    </div>
                    <div class="min-w-0">
                        <h2 class="font-headline-md text-primary font-bold truncate">{{ $staffUser->name }}</h2>
                        <div class="flex items-center gap-2 mt-1 flex-wrap">
                            <x-admin.badge variant="assigned">{{ $roleName }}</x-admin.badge>
                            <x-admin.badge :variant="$status->badgeVariant()" :dot="true">{{ $status->label() }}</x-admin.badge>
                        </div>
                    </div>
                </div>

                <dl class="space-y-3 text-body-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Employee Code</dt>
                        <dd class="font-data-mono font-semibold text-primary">{{ $profile?->employee_code ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Designation</dt>
                        <dd class="font-semibold text-on-surface">{{ $profile?->designation ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Department</dt>
                        <dd class="font-semibold text-on-surface">{{ $profile?->department ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Primary Mobile</dt>
                        <dd class="font-data-mono text-on-surface">{{ $staffUser->mobile_number ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Alternate Contact</dt>
                        <dd class="font-data-mono text-on-surface">{{ $profile?->alternate_contact_number ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Joining Date</dt>
                        <dd class="font-data-mono text-on-surface">{{ $profile?->joining_date?->format('d M Y') ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Last Login</dt>
                        <dd class="font-data-mono text-on-surface">
                            {{ $staffUser->last_login_at?->format('d M Y, H:i') ?? 'Never' }}
                            @if ($staffUser->last_login_ip)
                                <span class="text-outline">({{ $staffUser->last_login_ip }})</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Account Created</dt>
                        <dd class="font-data-mono text-on-surface">{{ $staffUser->created_at?->format('d M Y') }}</dd>
                    </div>
                </dl>

                @if ($profile?->address)
                    <div class="pt-3 border-t border-[#dde5df]">
                        <p class="font-label-sm uppercase text-outline mb-1">Address</p>
                        <p class="font-body-sm text-on-surface-variant">{{ $profile->address }}</p>
                    </div>
                @endif
            </div>

            <!-- Activity History -->
            <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
                <h3 class="font-headline-md text-primary font-bold">Recent Audit History</h3>

                @if ($auditLogs->count() > 0)
                    <div class="space-y-3">
                        @foreach ($auditLogs as $entry)
                            <div wire:key="staff-audit-{{ $entry->id }}" class="p-3 rounded-lg bg-surface-container-low/60 border border-[#dde5df] text-body-sm space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-data-mono font-semibold text-primary">{{ $entry->action }}</span>
                                    <span class="font-data-mono text-outline text-xs">{{ $entry->created_at?->diffForHumans() }}</span>
                                </div>
                                <p class="text-on-surface-variant">
                                    By: <span class="font-semibold">{{ $entry->actor?->name ?? 'System' }}</span>
                                    @if ($entry->reason)
                                        — "{{ $entry->reason }}"
                                    @endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <x-admin.empty-state
                        icon="history"
                        title="No Audit Events Yet"
                        description="Administrative changes affecting this account will appear here."
                    />
                @endif
            </div>
        </div>

        <!-- Right: Effective Permissions Breakdown -->
        <div class="lg:col-span-7 bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
            <div class="flex items-center justify-between gap-3 border-b border-[#dde5df] pb-3">
                <div>
                    <h2 class="font-headline-md text-primary font-bold">Effective Permissions</h2>
                    <p class="font-body-sm text-outline">
                        {{ $staffUser->isSuperAdmin() ? 'Super Admin holds unrestricted authorization via Gate::before.' : 'Permissions inherited from assigned role and authorized grants.' }}
                    </p>
                </div>
                <x-admin.badge variant="new">{{ count($effectivePermissions) }} Active</x-admin.badge>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach ($modules as $module)
                    @php
                        $modulePerms = array_filter(
                            $module['permissions'],
                            fn (array $perm): bool => in_array($perm['name'], $effectivePermissions, true),
                        );
                    @endphp
                    @if ($modulePerms !== [])
                        <div class="rounded-xl border border-[#dde5df] bg-surface-container-low/40 p-4 space-y-2">
                            <h3 class="font-title-sm text-body-md text-primary font-bold">{{ $module['module'] }}</h3>
                            <ul class="space-y-1.5">
                                @foreach ($modulePerms as $perm)
                                    <li class="flex items-center gap-2 text-body-sm text-on-surface">
                                        <span class="material-symbols-outlined text-[16px] text-secondary">check_circle</span>
                                        <span>{{ $perm['label'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</div>
