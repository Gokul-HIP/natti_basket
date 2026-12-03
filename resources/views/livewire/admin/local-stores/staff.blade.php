<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">Store Staff — {{ $store->name }}</h1>
            <p class="font-body-md text-on-surface-variant">Staff created here are strictly scoped to <span class="font-data-mono font-semibold text-primary">{{ $store->store_code }}</span>.</p>
        </div>
        <div class="flex items-center gap-2">
            <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.local-stores.show', $store)">Store Details</x-admin.button>
            <x-admin.button variant="primary" icon="person_add" wire:click="openCreateModal">Add Store Staff</x-admin.button>
        </div>
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        @if ($staffProfiles->count() > 0)
            <x-admin.table :headers="['Employee Code', 'Name & Email', 'Mobile', 'Designation', 'Access', 'Actions']">
                @foreach ($staffProfiles as $profile)
                    @php $u = $profile->user; @endphp
                    <tr wire:key="store-staff-{{ $u->id }}">
                        <td class="py-3 px-3 font-data-mono text-body-sm">{{ $profile->employee_code }}</td>
                        <td class="py-3 px-3">
                            <div class="font-semibold text-primary">{{ $u->name }}</div>
                            <div class="text-body-sm text-outline">{{ $u->email }}</div>
                        </td>
                        <td class="py-3 px-3 font-data-mono text-body-sm">{{ $u->mobile_number ?? '—' }}</td>
                        <td class="py-3 px-3 text-body-sm">{{ $profile->designation }}</td>
                        <td class="py-3 px-3">
                            <x-admin.badge :variant="$u->account_status->value === 'active' ? 'ready' : 'neutral'" :dot="true">
                                {{ ucfirst($u->account_status->value) }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3 px-3 whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <x-admin.button variant="outline" size="xs" icon="edit" wire:click="openEditModal({{ $u->id }})">Edit</x-admin.button>
                                <x-admin.button variant="ghost" size="xs" wire:click="toggleStatus({{ $u->id }})">
                                    {{ $u->account_status->value === 'active' ? 'Deactivate' : 'Activate' }}
                                </x-admin.button>
                                <x-admin.button variant="ghost" size="xs" wire:click="openResetPasswordModal({{ $u->id }})">Reset Password</x-admin.button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @else
            <div class="p-8">
                <x-admin.empty-state icon="badge" title="No store staff accounts" description="Create an authorized store manager account assigned to this store." />
            </div>
        @endif
    </div>

    <x-admin.modal name="store-staff-modal" :title="$editingUserId ? 'Edit Store Staff' : 'Add Store Staff'" maxWidth="lg">
        <form wire:submit="save" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-admin.input label="Full Name" name="name" wire:model="name" required />
                <x-admin.input label="Email" name="email" type="email" wire:model="email" required />
                <x-admin.input label="Mobile Number" name="mobile_number" wire:model="mobile_number" />
                <x-admin.input label="Designation" name="designation" wire:model="designation" required />
                @if (! $editingUserId)
                    <div class="sm:col-span-2">
                        <x-admin.input label="Password" name="password" type="password" wire:model="password" required />
                    </div>
                @endif
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-border-subtle">
                <x-admin.button type="button" variant="outline" @click="$dispatch('close-modal', 'store-staff-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" icon="save">Save</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <x-admin.modal name="store-staff-reset-modal" title="Reset Staff Password" maxWidth="sm">
        <form wire:submit="confirmResetPassword" class="space-y-4">
            <p class="text-body-sm text-on-surface-variant">Set a new password for <strong>{{ $resetUserName }}</strong>.</p>
            <x-admin.input label="New Password" name="new_password" type="password" wire:model="new_password" required />
            <div class="flex justify-end gap-2 pt-3 border-t border-border-subtle">
                <x-admin.button type="button" variant="outline" @click="$dispatch('close-modal', 'store-staff-reset-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary">Reset Password</x-admin.button>
            </div>
        </form>
    </x-admin.modal>
</div>
