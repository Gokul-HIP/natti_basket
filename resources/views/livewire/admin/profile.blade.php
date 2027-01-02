<div class="space-y-6">
    <x-admin.page-header
        title="My Profile & Security"
        subtitle="Manage your permitted contact details and password. Role and privilege fields are administrator-controlled."
        :breadcrumbs="[['label' => 'Administration'], ['label' => 'My Profile']]"
    />

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <!-- Left: Editable Profile & Password Forms -->
        <div class="xl:col-span-7 space-y-6">
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-5">
                <div class="border-b border-border-subtle pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Profile Photo</h2>
                    <p class="font-body-sm text-outline">JPG, PNG or WebP, up to 2 MB (minimum 100 × 100 px).</p>
                </div>

                <div
                    class="flex flex-col sm:flex-row sm:items-center gap-5"
                    x-data="{ previewUrl: null }"
                >
                    <div class="relative shrink-0">
                        <template x-if="previewUrl">
                            <img :src="previewUrl" alt="Selected profile photo preview" class="w-24 h-24 rounded-full object-cover border border-border-subtle" />
                        </template>
                        <template x-if="!previewUrl">
                            <x-admin.avatar :user="$user" size="xl" />
                        </template>
                    </div>

                    <div class="space-y-2.5 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-control border border-input-border bg-card text-body-sm font-semibold text-primary hover:bg-surface-container-low cursor-pointer transition-colors">
                                <span class="material-symbols-outlined text-[16px]">upload</span>
                                <span>{{ $user->profile_photo_path ? 'Change photo' : 'Upload photo' }}</span>
                                <input
                                    type="file"
                                    wire:model="photo"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="sr-only"
                                    x-on:change="const f = $event.target.files[0]; previewUrl = f ? URL.createObjectURL(f) : null;"
                                />
                            </label>

                            @if ($photo !== null)
                                <x-admin.button type="button" wire:click="savePhoto" x-on:click="previewUrl = null" variant="primary" size="sm" icon="save">
                                    Save Photo
                                </x-admin.button>
                            @endif

                            @if ($user->profile_photo_path)
                                <x-admin.button type="button" wire:click="removePhoto" x-on:click="previewUrl = null" variant="secondary" size="sm" icon="delete">
                                    Remove photo
                                </x-admin.button>
                            @endif
                        </div>

                        <p class="font-body-sm text-outline">JPG, PNG or WebP, up to 2 MB</p>
                        @error('photo')
                            <p class="text-xs font-medium text-error" role="alert">{{ $message }}</p>
                        @enderror
                        <div wire:loading wire:target="photo,savePhoto" class="text-xs text-outline">Processing photo…</div>
                    </div>
                </div>
            </div>

            <form wire:submit="updateProfile" class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-5">
                <div class="border-b border-border-subtle pb-3">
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
                            class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                        ></textarea>
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-admin.button type="submit" variant="primary" size="sm" icon="save">
                        Save Profile
                    </x-admin.button>
                </div>
            </form>

            <form wire:submit="updatePassword" class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-5">
                <div class="border-b border-border-subtle pb-3">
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
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <div class="flex items-center justify-between border-b border-border-subtle pb-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <x-admin.avatar :user="$user" size="md" />
                        <h2 class="font-headline-md text-primary font-bold truncate">Role &amp; Account Security</h2>
                    </div>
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

            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="font-headline-md text-primary font-bold">Effective Permissions</h3>
                    <x-admin.badge variant="neutral">{{ count($effectivePermissions) }}</x-admin.badge>
                </div>

                <div class="flex flex-wrap gap-1.5">
                    @forelse ($effectivePermissions as $permission)
                        <span class="px-2 py-0.5 rounded-md bg-surface-container-low border border-border-subtle font-data-mono text-xs text-primary">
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
