<div class="space-y-6">
    <x-admin.page-header
        title="Roles &amp; Permissions"
        subtitle="Manage operational roles, canonical security boundaries, and granular permission grants."
        :breadcrumbs="[['label' => 'Administration'], ['label' => 'Roles & Permissions']]"
    >
        <x-admin.button variant="outline" size="md" icon="grid_on" :href="route('admin.roles.matrix')" wire:navigate>
            Permission Matrix
        </x-admin.button>

        @can('roles.create')
            <x-admin.button variant="primary" size="md" icon="add_moderator" @click="$dispatch('open-modal', 'create-role-modal')">
                Create Custom Role
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-4 shadow-botanical">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-w-2xl">
            <x-admin.input
                wire:model.live.debounce.250ms="search"
                icon="search"
                placeholder="Search roles..."
                aria-label="Search roles"
            />

            <x-admin.select
                wire:model.live="typeFilter"
                :options="['canonical' => 'Canonical System Roles', 'custom' => 'Custom Roles']"
                placeholder="All Role Types"
                icon="filter_list"
                aria-label="Filter role type"
            />
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        @forelse ($roles as $role)
            @php
                $isCanonical = in_array($role->name, $canonicalNames, true);
                $isSuperAdmin = $role->name === $superAdminName;
            @endphp
            <div wire:key="role-card-{{ $role->id }}" class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-5 shadow-botanical flex flex-col justify-between gap-4">
                <div class="space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="font-headline-md text-primary font-bold">{{ $role->name }}</h2>
                            <span class="font-data-mono text-body-sm text-outline">Guard: {{ $role->guard_name }}</span>
                        </div>
                        <x-admin.badge :variant="$isSuperAdmin ? 'new' : ($isCanonical ? 'assigned' : 'neutral')">
                            {{ $isSuperAdmin ? 'System Root' : ($isCanonical ? 'Canonical' : 'Custom') }}
                        </x-admin.badge>
                    </div>

                    <p class="font-body-sm text-on-surface-variant">
                        {{ $descriptions[$role->name] ?? 'Custom operational role configured with explicit permission grants.' }}
                    </p>
                </div>

                <div class="space-y-3 pt-3 border-t border-[#dde5df]">
                    <div class="flex items-center justify-between text-body-sm">
                        <span class="text-outline">Assigned Staff</span>
                        <span class="font-data-mono font-bold text-primary">{{ $role->users_count }}</span>
                    </div>
                    <div class="flex items-center justify-between text-body-sm">
                        <span class="text-outline">Permission Scope</span>
                        <span class="font-data-mono font-bold text-secondary">
                            {{ $isSuperAdmin ? 'Unrestricted (Gate)' : $role->permissions_count.' permissions' }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1">
                        <x-admin.button variant="secondary" size="xs" icon="tune" :href="route('admin.roles.show', $role)" wire:navigate>
                            {{ $isSuperAdmin ? 'View Role' : 'Manage Permissions' }}
                        </x-admin.button>

                        <div class="flex items-center gap-1">
                            @can('update', $role)
                                @if (! $isCanonical)
                                    <x-admin.button variant="ghost" size="xs" icon="edit" wire:click="startEdit({{ $role->id }})" title="Edit role" />
                                @endif
                            @endcan

                            @can('delete', $role)
                                @if (! $isCanonical)
                                    <x-admin.button variant="ghost" size="xs" icon="delete" wire:click="prepareDelete({{ $role->id }})" title="Delete role" />
                                @endif
                            @endcan
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="md:col-span-2 xl:col-span-3 bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6">
                <x-admin.empty-state icon="verified_user" title="No matching roles" description="Adjust your search or role type filter." />
            </div>
        @endforelse
    </div>

    <!-- Create Role Modal -->
    <x-admin.modal name="create-role-modal" title="Create Custom Role" maxWidth="md">
        <form wire:submit="createRole" class="space-y-4">
            <x-admin.input
                label="Role Name"
                name="newRoleName"
                wire:model="newRoleName"
                icon="add_moderator"
                placeholder="e.g. Quality Inspector"
                required
            />
            <div class="flex justify-end gap-2 pt-2">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'create-role-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm">Create Role</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <!-- Edit Role Modal -->
    <x-admin.modal name="edit-role-modal" title="Edit Role Name" maxWidth="md">
        <form wire:submit="updateRole" class="space-y-4">
            <x-admin.input
                label="Role Name"
                name="editingRoleName"
                wire:model="editingRoleName"
                icon="edit"
                required
            />
            <div class="flex justify-end gap-2 pt-2">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'edit-role-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm">Save Changes</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <!-- Delete Role Modal -->
    <x-admin.modal name="delete-role-modal" title="Delete Custom Role" maxWidth="md">
        <div class="space-y-3">
            <p class="font-body-md text-on-surface">
                Are you sure you want to permanently delete this custom role? Roles with assigned users cannot be deleted.
            </p>
            @error('role')
                <x-admin.alert type="error">{{ $message }}</x-admin.alert>
            @enderror
        </div>
        <x-slot:footer>
            <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'delete-role-modal')">Cancel</x-admin.button>
            <x-admin.button variant="danger" size="sm" wire:click="deleteRole">Delete Role</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
