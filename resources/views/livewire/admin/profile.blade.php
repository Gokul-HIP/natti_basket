<div class="space-y-6">
    <x-admin.page-header
        title="My Profile &amp; Security"
        subtitle="Manage your permitted contact details and password. Role and privilege fields are administrator-controlled."
        :breadcrumbs="[['label' => 'Administration'], ['label' => 'My Profile']]"
    />

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <!-- Left: Editable Profile & Password Forms -->
        <div class="xl:col-span-7 space-y-6">
            <form wire:submit="updateProfile" class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-5">
                <div class="border-b border-[#dde5df] pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Personal Information</h2>
                    <p class="font-body-sm text-outline">Update your display name, email, and contact information.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <x-admin.input label="Full Name" name="name" wire:model="name" icon="person" required />
                    </div>

                    <x-admin.input label="Email Address" name="email" type="email" wire:model="email" icon="mail" required />
                    <x-admin.input label="Mobile Number" name="mobile_number" wire:model="mobile_number" icon="call" />
                    <x-admin.input label="Work Contact" name="contact_number" wire:model="contact_number" icon="dialpad" />
                    <x-admin.input label="Alternate Contact" name="alternate_contact_number" wire:model="alternate_contact_number" icon="phone_in_talk" />

                    <div class="sm:col-span-2 space-y-1.5">
                        <label for="profile_address" class="block font-label-md text-on-surface font-semibold">Address</label>
                        <textarea
                            id="profile_address"
                            wire:model="address"
                            rows="2"
                            class="w-full rounded-lg border border-[#dde5df] bg-surface-container-lowest px-3.5 py-2 text-body-md text-on-surface focus:border-secondary focus:outline-none focus:ring-3 focus:ring-secondary/15"
                        ></textarea>
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-admin.button type="submit" variant="primary" size="sm" icon="save">
                        Save Profile
                    </x-admin.button>
                </div>
            </form>

            <form wire:submit="updatePassword" class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-5">
                <div class="border-b border-[#dde5df] pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Change Password</h2>
                    <p class="font-body-sm text-outline">Use a strong password you do not reuse on other services.</p>
                </div>

                <div class="space-y-4">
                    <x-admin.input
                        label="Current Password"
                        name="current_password"
                        type="password"
                        wire:model="current_password"
                        icon="lock"
                        required
                    />

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-admin.input
                            label="New Password"
                            name="password"
                            type="password"
                            wire:model="password"
                            icon="password"
                            required
                        />
                        <x-admin.input
                            label="Confirm New Password"
                            name="password_confirmation"
                            type="password"
                            wire:model="password_confirmation"
                            icon="lock_reset"
                            required
                        />
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-admin.button type="submit" variant="secondary" size="sm" icon="key">
                        Update Password
                    </x-admin.button>
                </div>
            </form>
        </div>

        <!-- Right: Read-Only Authorization & Security Metadata -->
        <div class="xl:col-span-5 space-y-6">
            <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
                <div class="flex items-center justify-between border-b border-[#dde5df] pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Role &amp; Account Security</h2>
                    <x-admin.badge :variant="$status->badgeVariant()" :dot="true">{{ $status->label() }}</x-admin.badge>
                </div>

                <dl class="space-y-3 text-body-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Assigned Role</dt>
                        <dd><x-admin.badge variant="new">{{ $roleName }}</x-admin.badge></dd>
                    </div>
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
                        <dt class="text-outline">Last Login</dt>
                        <dd class="font-data-mono text-on-surface">{{ $user->last_login_at?->format('d M Y, H:i') ?? 'Current session' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Last Login IP</dt>
                        <dd class="font-data-mono text-on-surface">{{ $user->last_login_ip ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-outline">Password Changed</dt>
                        <dd class="font-data-mono text-on-surface">{{ $user->password_changed_at?->diffForHumans() ?? 'Not recorded' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="font-headline-md text-primary font-bold">Effective Permissions</h3>
                    <x-admin.badge variant="neutral">{{ count($effectivePermissions) }}</x-admin.badge>
                </div>

                <div class="flex flex-wrap gap-1.5">
                    @forelse ($effectivePermissions as $permission)
                        <span class="px-2 py-0.5 rounded-md bg-surface-container-low border border-[#dde5df] font-data-mono text-xs text-primary">
                            {{ $permission }}
                        </span>
                    @empty
                        <p class="font-body-sm text-outline">No explicit permissions assigned.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
