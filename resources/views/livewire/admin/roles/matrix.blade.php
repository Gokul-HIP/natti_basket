<div class="space-y-6">
    <x-admin.page-header
        title="Permission Matrix"
        subtitle="Cross-role permission governance across all Naatibasket operational modules."
        :breadcrumbs="[
            ['label' => 'Administration'],
            ['label' => 'Roles & Permissions', 'url' => route('admin.roles.index')],
            ['label' => 'Permission Matrix'],
        ]"
    >
        <div class="w-56">
            <x-admin.select
                wire:model.live="moduleFilter"
                :options="$moduleOptions"
                placeholder="All Modules"
                icon="filter_list"
                aria-label="Filter module"
            />
        </div>

        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.roles.index')" wire:navigate>
            Back to Roles
        </x-admin.button>
    </x-admin.page-header>

    <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] shadow-botanical overflow-hidden">
        <x-admin.table>
            <x-slot:head>
                <th class="py-3 px-4 min-w-[240px]">Permission / Module</th>
                @foreach ($roles as $role)
                    <th class="py-3 px-3 text-center whitespace-nowrap">{{ $role->name }}</th>
                @endforeach
            </x-slot:head>

            @foreach ($modules as $module)
                <tr class="bg-surface-container-low/70">
                    <td colspan="{{ $roles->count() + 1 }}" class="py-2 px-4 font-title-sm text-body-sm font-bold text-primary">
                        {{ $module['module'] }}
                    </td>
                </tr>

                @foreach ($module['permissions'] as $perm)
                    <tr wire:key="matrix-perm-{{ $perm['name'] }}" class="hover:bg-surface transition-colors">
                        <td class="py-2.5 px-4">
                            <div class="flex items-center gap-1.5">
                                <span class="font-semibold text-on-surface">{{ $perm['label'] }}</span>
                                @if (! empty($perm['critical']))
                                    <x-admin.badge variant="warning">Critical</x-admin.badge>
                                @endif
                            </div>
                            <span class="font-data-mono text-xs text-outline">{{ $perm['name'] }}</span>
                        </td>

                        @foreach ($roles as $role)
                            @php
                                $isSuperAdmin = $role->name === $superAdminName;
                                $isCustomerRole = $role->name === \App\Enums\CustomerRole::Customer->value;
                                $hasPermission = $isSuperAdmin || (! $isCustomerRole && $role->permissions->contains('name', $perm['name']));
                                $canToggle = ! $isSuperAdmin
                                    && ! $isCustomerRole
                                    && auth()->user()->can('roles.assign-permissions')
                                    && auth()->user()->can($perm['name']);
                            @endphp
                            <td class="py-2.5 px-3 text-center">
                                @if ($isSuperAdmin)
                                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-secondary/15 text-secondary" title="Super Admin (Unrestricted via Gate)">
                                        <span class="material-symbols-outlined text-[16px]">shield_lock</span>
                                    </span>
                                @elseif ($canToggle)
                                    <button
                                        type="button"
                                        wire:click="togglePermission({{ $role->id }}, '{{ $perm['name'] }}')"
                                        class="inline-flex items-center justify-center w-7 h-7 rounded-lg border transition-colors cursor-pointer {{ $hasPermission ? 'bg-secondary text-on-secondary border-secondary' : 'bg-surface-container-lowest text-outline border-[#dde5df] hover:border-secondary' }}"
                                        title="Toggle {{ $perm['name'] }} for {{ $role->name }}"
                                    >
                                        <span class="material-symbols-outlined text-[16px]">
                                            {{ $hasPermission ? 'check' : 'remove' }}
                                        </span>
                                    </button>
                                @else
                                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg {{ $hasPermission ? 'bg-surface-container-low text-secondary' : 'text-outline/50' }}">
                                        <span class="material-symbols-outlined text-[16px]">
                                            {{ $hasPermission ? 'check' : 'remove' }}
                                        </span>
                                    </span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            @endforeach
        </x-admin.table>
    </div>
</div>
