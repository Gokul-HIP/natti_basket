<div class="space-y-6">
    <x-admin.page-header
        :title="$isEditing ? 'Edit Staff Member' : 'Add Staff Member'"
        :subtitle="$isEditing ? 'Update employee details, role assignment, and account lifecycle settings.' : 'Create an operations account and issue a secure one-time password setup link.'"
        :breadcrumbs="[
            ['label' => 'Administration'],
            ['label' => 'Staff Management', 'url' => route('admin.staff.index')],
            ['label' => $isEditing ? 'Edit Staff' : 'Add Staff'],
        ]"
    >
        <x-admin.button variant="outline" size="sm" icon="arrow_back" :href="route('admin.staff.index')" wire:navigate>
            Back to Staff Directory
        </x-admin.button>
    </x-admin.page-header>

    @if (! $isEditing)
        <x-admin.alert type="info" title="Secure Onboarding Workflow">
            No plaintext passwords are generated or emailed. Upon saving, the system dispatches a time-limited activation link so the staff member can set their own password.
        </x-admin.alert>
    @endif

    <form wire:submit="save" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Identity & Contact -->
            <div class="lg:col-span-7 bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-5">
                <div class="border-b border-[#dde5df] pb-3">
                    <h2 class="font-headline-md text-primary font-bold">Account &amp; Personal Details</h2>
                    <p class="font-body-sm text-outline">Shared authentication identity and primary contact information.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <x-admin.input
                            label="Full Name"
                            name="name"
                            wire:model="name"
                            icon="person"
                            placeholder="e.g. Kavya Gowda"
                            required
                        />
                    </div>

                    <x-admin.input
                        label="Work Email Address"
                        name="email"
                        type="email"
                        wire:model="email"
                        icon="mail"
                        placeholder="kavya@naatibasket.com"
                        required
                    />

                    <x-admin.input
                        label="Primary Mobile Number"
                        name="mobile_number"
                        wire:model="mobile_number"
                        icon="call"
                        placeholder="+91 98450 00000"
                        required
                    />

                    <x-admin.input
                        label="Secondary / Emergency Contact"
                        name="alternate_contact_number"
                        wire:model="alternate_contact_number"
                        icon="phone_in_talk"
                        placeholder="Optional alternate phone"
                    />

                    <x-admin.input
                        label="Work Desk Contact Number"
                        name="contact_number"
                        wire:model="contact_number"
                        icon="dialpad"
                        placeholder="Defaults to mobile if blank"
                    />

                    <div class="sm:col-span-2 space-y-1.5">
                        <label for="address" class="block font-label-md text-on-surface font-semibold">Residential / Hub Address</label>
                        <textarea
                            id="address"
                            wire:model="address"
                            rows="3"
                            placeholder="Operational hub or staff address..."
                            class="w-full rounded-lg border border-[#dde5df] bg-surface-container-lowest px-3.5 py-2 text-body-md text-on-surface placeholder:text-outline focus:border-secondary focus:outline-none focus:ring-3 focus:ring-secondary/15"
                        ></textarea>
                        @error('address')
                            <p class="text-body-sm text-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <!-- Employee Profile & Access Control -->
            <div class="lg:col-span-5 space-y-6">
                <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
                    <div class="border-b border-[#dde5df] pb-3">
                        <h2 class="font-headline-md text-primary font-bold">Employee Profile</h2>
                        <p class="font-body-sm text-outline">Unique employee tracking and organizational assignment.</p>
                    </div>

                    <x-admin.input
                        label="Employee Code"
                        name="employee_code"
                        wire:model="employee_code"
                        icon="badge"
                        placeholder="NB-EMP-001"
                        required
                    />

                    <x-admin.input
                        label="Designation"
                        name="designation"
                        wire:model="designation"
                        icon="work"
                        placeholder="e.g. Hub Operations Lead"
                        required
                    />

                    <x-admin.input
                        label="Department"
                        name="department"
                        wire:model="department"
                        icon="apartment"
                        placeholder="e.g. Fulfillment & Dispatch"
                        required
                    />

                    <x-admin.input
                        label="Joining Date"
                        name="joining_date"
                        type="date"
                        wire:model="joining_date"
                        icon="calendar_today"
                    />
                </div>

                <div class="bg-surface-container-lowest rounded-xl border border-[#dde5df] p-6 shadow-botanical space-y-4">
                    <div class="border-b border-[#dde5df] pb-3">
                        <h2 class="font-headline-md text-primary font-bold">Role &amp; Account Lifecycle</h2>
                        <p class="font-body-sm text-outline">Authorization scope and authentication eligibility.</p>
                    </div>

                    <x-admin.select
                        label="Operational Role"
                        name="role"
                        wire:model="role"
                        :options="$roleOptions"
                        placeholder="Select an operational role..."
                        icon="admin_panel_settings"
                        :disabled="! $canAssignRole"
                    />

                    <x-admin.select
                        label="Account Status"
                        name="account_status"
                        wire:model="account_status"
                        :options="$statusOptions"
                        icon="verified_user"
                        :disabled="! $canChangeStatus"
                    />
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <x-admin.button variant="outline" :href="route('admin.staff.index')" wire:navigate>
                Cancel
            </x-admin.button>
            <x-admin.button type="submit" variant="primary" icon="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ $isEditing ? 'Save Staff Changes' : 'Create Staff & Send Setup Link' }}</span>
                <span wire:loading wire:target="save">Saving...</span>
            </x-admin.button>
        </div>
    </form>
</div>
