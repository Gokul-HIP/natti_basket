<div class="space-y-6">
    <x-admin.page-header
        :title="$role->name"
        subtitle="Inspect assigned staff members and configure module-level operational permissions."
        :breadcrumbs="[
            ['label' => 'Administration'],
            ['label' => 'Roles & Permissions', 'url' => route('admin.roles.index')],
            ['label' => $role->name],
        ]"
    >
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.roles.index')" wire:navigate>
            All Roles
        </x-admin.button>
        <x-admin.button variant="outline" size="sm" icon="grid_on" :href="route('admin.roles.matrix')" wire:navigate>
            Permission Matrix
        </x-admin.button>
    </x-admin.page-header>

    @if ($isSuperAdminRole)
        <x-admin.alert type="info" title="Super Admin Protected Role">
            Super Admin holds complete system access through Laravel's <code>Gate::before</code> security rule and cannot be restricted, renamed, or deleted.
        </x-admin.alert>
    @elseif ($isCustomerRole)
        <x-admin.alert type="warning" title="Protected Customer Role — Zero Admin Permissions">
            The Customer role identifies storefront and assisted customer accounts on the shared <code>users</code> table. It intentionally holds zero administrative permissions and cannot access <code>/admin/*</code>.
        </x-admin.alert>
    @elseif (! $canAssignPermissions)
        <x-admin.alert type="warning" title="Read-Only Permission View">
            You do not hold <code>roles.assign-permissions</code> authorization to modify permissions on this role.
        </x-admin.alert>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <!-- Permission Checklist -->
        <div class="xl:col-span-8 bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-5">
            <div class="flex items-center justify-between gap-3 border-b border-[#dde5df] pb-3">
                <div>
                    <h2 class="font-headline-md text-primary font-bold">Permission Assignment</h2>
                    <p class="font-body-sm text-outline">
                        Select explicit action permissions. Ordinary admins can only grant permissions within their own authorization scope.
                    </p>
                </div>
                @if ($canAssignPermissions)
                    <x-admin.button variant="primary" size="sm" icon="save" wire:click="savePermissions">
                        Save Permissions
                    </x-admin.button>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach ($modules as $module)
                    <div class="rounded-xl border border-[#dde5df] bg-surface-container-low/30 p-4 space-y-3">
                        <h3 class="font-title-sm text-primary font-bold">{{ $module['module'] }}</h3>

                        <div class="space-y-2.5">
                            @foreach ($module['permissions'] as $perm)
                                @php
                                    $actorCanGrant = $canAssignPermissions && auth()->user()->can($perm['name']);
                                @endphp
                                <label class="flex items-start gap-2.5 {{ $actorCanGrant ? 'cursor-pointer' : 'opacity-75 cursor-not-allowed' }}">
                                    <input
                                        type="checkbox"
                                        value="{{ $perm['name'] }}"
                                        wire:model="selectedPermissions"
                                        @disabled($isSuperAdminRole || ! $actorCanGrant)
                                        @checked($isSuperAdminRole || in_array($perm['name'], $selectedPermissions, true))
                                        class="mt-1 h-4 w-4 rounded border-[#c1c8c2] text-secondary focus:ring-secondary/30"
                                    />
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="font-body-sm font-semibold text-on-surface">{{ $perm['label'] }}</span>
                                            @if (! empty($perm['critical']))
                                                <x-admin.badge variant="warning">Critical</x-admin.badge>
                                            @endif
                                        </div>
                                        <p class="text-xs text-outline">{{ $perm['name'] }}</p>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Assigned Users List -->
        <div class="xl:col-span-4 bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
            <div class="flex items-center justify-between border-b border-[#dde5df] pb-3">
                <h2 class="font-headline-md text-primary font-bold">Assigned Users</h2>
                <x-admin.badge variant="assigned">{{ $assignedUsers->count() }}</x-admin.badge>
            </div>

            @if ($assignedUsers->count() > 0)
                <div class="space-y-2.5">
                    @foreach ($assignedUsers as $assignedUser)
                        <a
                            wire:key="role-user-{{ $assignedUser->id }}"
                            href="{{ route('admin.staff.show', $assignedUser) }}"
                            wire:navigate
                            class="flex items-center justify-between gap-3 p-3 rounded-xl bg-surface-container-low/50 hover:bg-surface-container-low border border-[#dde5df]/70 transition-colors"
                        >
                            <div class="min-w-0">
                                <p class="font-semibold text-body-sm text-primary truncate">{{ $assignedUser->name }}</p>
                                <p class="text-xs text-outline truncate">{{ $assignedUser->email }}</p>
                            </div>
                            <x-admin.badge :variant="$assignedUser->resolvedStatus()->badgeVariant()">
                                {{ $assignedUser->resolvedStatus()->label() }}
                            </x-admin.badge>
                        </a>
                    @endforeach
                </div>
            @else
                <x-admin.empty-state
                    icon="person_off"
                    title="No Staff Assigned"
                    description="No users are currently assigned to this role."
                />
            @endif
        </div>
    </div>
</div>
