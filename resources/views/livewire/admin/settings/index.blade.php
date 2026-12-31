<div class="space-y-6">
    <x-admin.page-header
        title="System Settings"
        subtitle="Control brand identity, order minimum thresholds, and application-level maintenance mode."
    />

    {{-- Brand Card --}}
    <x-admin.card title="Brand" subtitle="Configure your storefront & admin brand name, uploaded logo, and homepage intro animation">
        @php
            $hasTempBrandLogo = $brandLogoUpload instanceof \Illuminate\Http\UploadedFile;
            $hasSavedBrandLogo = $existingBrandLogoUrl && ! $removeBrandLogo;
        @endphp
        <form wire:submit="saveBrandSettings" class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="space-y-4">
                <x-admin.input
                    label="Brand Name"
                    name="brandName"
                    wire:model="brandName"
                    maxlength="60"
                    placeholder="Naati Fresh"
                    required
                    :disabled="auth()->user()?->cannot('settings.update')"
                />

                <div class="flex items-center justify-between gap-4 rounded-control border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3.5">
                    <div>
                        <div class="text-sm font-semibold text-[var(--nb-text-primary)]">
                            Show logo intro when the website opens
                        </div>
                        <div class="mt-0.5 text-xs text-[var(--nb-text-secondary)]">
                            Plays once per browser session on the Home page when a brand logo is uploaded.
                        </div>
                    </div>
                    <x-admin.toggle
                        :checked="$brandIntroEnabled"
                        label="Show logo intro when the website opens"
                        wire:click="toggleBrandIntro"
                        :disabled="auth()->user()?->cannot('settings.update')"
                    />
                </div>

                @can('settings.update')
                    <div class="pt-1">
                        <x-admin.button type="submit" wire:loading.attr="disabled" variant="primary" size="sm">
                            Save Brand Settings
                        </x-admin.button>
                    </div>
                @endcan
            </div>

            <div class="space-y-3">
                <label class="block text-xs font-semibold text-[var(--nb-text-primary)]">Brand Logo</label>
                <div class="flex flex-col sm:flex-row sm:items-center gap-4 rounded-control border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4">
                    <div class="nb-checkerboard h-24 w-40 shrink-0 overflow-hidden rounded-control border border-[var(--nb-border-strong)] flex items-center justify-center p-2">
                        @if ($hasTempBrandLogo)
                            <img src="{{ $brandLogoUpload->temporaryUrl() }}" alt="Selected brand logo preview" class="max-h-full max-w-full object-contain" />
                        @elseif ($hasSavedBrandLogo)
                            <img src="{{ $existingBrandLogoUrl }}" alt="{{ $brandName }}" class="max-h-full max-w-full object-contain" />
                        @else
                            <div class="flex flex-col items-center gap-1 text-[var(--nb-text-muted)]">
                                <x-admin.lucide name="image" class="h-6 w-6" />
                                <span class="text-[11px] font-medium">No logo</span>
                            </div>
                        @endif
                    </div>

                    <div class="min-w-0 flex-1 space-y-2">
                        <p class="text-xs text-[var(--nb-text-secondary)]">
                            Use a transparent PNG, at least 1000px wide. (PNG, WebP, or JPG • min 600px wide • max 2 MB • no SVG)
                        </p>

                        @if ($removeBrandLogo && $existingBrandLogoUrl)
                            <x-admin.badge variant="warning">Pending Removal — save to apply</x-admin.badge>
                        @endif

                        @can('settings.update')
                            <div class="flex flex-wrap items-center gap-2">
                                <label
                                    for="brand-logo-input"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-[var(--nb-border-strong)] bg-[var(--nb-surface)] px-3 text-xs font-semibold text-[var(--nb-text-primary)] hover:border-secondary transition-colors cursor-pointer"
                                >
                                    <x-admin.lucide name="upload" class="h-3.5 w-3.5 text-secondary" />
                                    <span>{{ ($hasTempBrandLogo || $hasSavedBrandLogo) ? 'Replace' : 'Upload Logo' }}</span>
                                    <input
                                        id="brand-logo-input"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        wire:model="brandLogoUpload"
                                        class="sr-only"
                                    />
                                </label>

                                @if ($hasTempBrandLogo || $hasSavedBrandLogo)
                                    <x-admin.button type="button" variant="secondary" size="sm" wire:click="removeBrandLogoAction">
                                        <span class="inline-flex items-center gap-1.5 text-danger">
                                            <x-admin.lucide name="trash-2" class="h-3.5 w-3.5" />
                                            <span>{{ $hasTempBrandLogo ? 'Clear' : 'Remove' }}</span>
                                        </span>
                                    </x-admin.button>
                                @elseif ($removeBrandLogo && $existingBrandLogoUrl)
                                    <x-admin.button type="button" variant="secondary" size="sm" wire:click="restoreBrandLogo">
                                        Keep Existing
                                    </x-admin.button>
                                @endif
                            </div>
                        @endcan

                        <div wire:loading wire:target="brandLogoUpload" class="text-xs font-medium text-secondary">
                            Validating logo preview...
                        </div>
                        @error('brandLogoUpload') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </form>
    </x-admin.card>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Section 1: Order Settings --}}
        <x-admin.card title="1. Order Settings" subtitle="Minimum order value applies after discounts and excludes delivery charges">
            <form wire:submit="saveMinimumOrderValue" class="space-y-4">
                <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 text-xs">
                    <span class="text-[var(--nb-text-secondary)]">Current Configured Value:</span>
                    <span class="ml-1 font-bold text-[var(--nb-text-primary)]">₹{{ number_format((float) $minimumOrderValueRupees, 2) }}</span>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">
                        Minimum Order Value (₹)
                    </label>
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="minimumOrderValueRupees"
                        @cannot('settings.update') disabled @endcannot
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    />
                    @error('minimumOrderValueRupees') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                <p class="text-xs text-[var(--nb-text-secondary)]">
                    Default: ₹1,000.00. Checked against discounted product subtotal (subtotal − discount) excluding delivery charges. Existing historical orders are never recalculated.
                </p>

                @can('settings.update')
                    <x-admin.button type="submit" wire:loading.attr="disabled" variant="primary" size="sm">Save Order Settings</x-admin.button>
                @endcan
            </form>
        </x-admin.card>

        {{-- Section 2: Maintenance Mode --}}
        <x-admin.card title="2. Maintenance Mode" subtitle="Enable maintenance mode and choose which areas are restricted">
            <form wire:submit="saveMaintenanceMode" class="space-y-4">
                <div class="flex items-center justify-between gap-4 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                    <div>
                        <div class="flex items-center gap-2 text-sm font-semibold text-[var(--nb-text-primary)]">
                            <span>Maintenance Status</span>
                            <x-admin.badge :variant="$maintenanceEnabled ? 'warning' : 'success'">
                                {{ $maintenanceEnabled ? 'Enabled' : 'Disabled' }}
                            </x-admin.badge>
                        </div>
                        <div class="mt-0.5 text-xs text-[var(--nb-text-secondary)]">
                            Check to enable maintenance mode for the selected target areas below.
                        </div>
                    </div>
                    <label class="inline-flex cursor-pointer items-center gap-2 select-none">
                        <input
                            type="checkbox"
                            wire:model.live="maintenanceEnabled"
                            @disabled(auth()->user()?->cannot('settings.update'))
                            class="h-4 w-4 rounded border border-[var(--nb-border-strong)] accent-[var(--nb-brand-secondary)] cursor-pointer disabled:cursor-not-allowed disabled:opacity-50"
                        />
                        <span class="text-xs font-semibold text-[var(--nb-text-primary)]">
                            {{ $maintenanceEnabled ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-medium text-[var(--nb-text-secondary)]">Apply Maintenance To</label>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                            <input
                                type="checkbox"
                                wire:model="maintenanceScopeAdminDashboard"
                                @disabled(auth()->user()?->cannot('settings.update'))
                                class="mt-0.5 h-4 w-4 shrink-0 rounded border border-[var(--nb-border-strong)] accent-[var(--nb-brand-secondary)] cursor-pointer disabled:cursor-not-allowed disabled:opacity-50"
                            />
                            <span class="min-w-0">
                                <span class="block text-xs font-semibold text-[var(--nb-text-primary)]">Other Admin Dashboard Roles</span>
                                <span class="mt-0.5 block text-[11px] text-[var(--nb-text-secondary)]">Restrict non-Super Admin / Admin staff roles in the admin dashboard.</span>
                            </span>
                        </label>

                        <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                            <input
                                type="checkbox"
                                wire:model="maintenanceScopeStorefront"
                                @disabled(auth()->user()?->cannot('settings.update'))
                                class="mt-0.5 h-4 w-4 shrink-0 rounded border border-[var(--nb-border-strong)] accent-[var(--nb-brand-secondary)] cursor-pointer disabled:cursor-not-allowed disabled:opacity-50"
                            />
                            <span class="min-w-0">
                                <span class="block text-xs font-semibold text-[var(--nb-text-primary)]">Frontend Store</span>
                                <span class="mt-0.5 block text-[11px] text-[var(--nb-text-secondary)]">Show the maintenance page to customers on the storefront.</span>
                            </span>
                        </label>
                    </div>
                    @error('maintenanceScopeAdminDashboard') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="maintenance-end-time" class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Maintenance End Time (Optional)</label>
                    <input
                        id="maintenance-end-time"
                        type="datetime-local"
                        wire:model="maintenanceEndTime"
                        @disabled(auth()->user()?->cannot('settings.update'))
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)] disabled:cursor-not-allowed disabled:opacity-60"
                    />
                    <p class="mt-1 text-[11px] text-[var(--nb-text-secondary)]">
                        Optional. Maintenance ends automatically at this time (and shows &ldquo;Expected back by ...&rdquo;). Leave blank to end maintenance manually.
                    </p>
                    @error('maintenanceEndTime') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Maintenance Message</label>
                    <textarea
                        rows="3"
                        wire:model="maintenanceMessage"
                        @disabled(auth()->user()?->cannot('settings.update'))
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    ></textarea>
                    @error('maintenanceMessage') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                @can('settings.update')
                    <x-admin.button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:confirm="Save maintenance mode settings? Selected areas will be restricted immediately when enabled."
                        variant="primary"
                        size="sm"
                    >
                        Save Maintenance Settings
                    </x-admin.button>
                @endcan
            </form>
        </x-admin.card>
    </div>

    {{-- Section 3: Audit & Last Updated Information --}}
    <x-admin.card title="3. Audit & Last Updated Information" subtitle="Latest recorded maintenance configuration metadata">
        <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
            <div>
                <div class="text-xs text-[var(--nb-text-secondary)]">Current Status</div>
                <div class="mt-1 font-medium text-[var(--nb-text-primary)]">{{ $maintenanceEnabled ? 'Maintenance Enabled' : 'Normal Operations' }}</div>
            </div>
            <div>
                <div class="text-xs text-[var(--nb-text-secondary)]">Last Updated By</div>
                <div class="mt-1 font-medium text-[var(--nb-text-primary)]">{{ $maintenanceUpdatedBy ?? 'System Default' }}</div>
            </div>
            <div>
                <div class="text-xs text-[var(--nb-text-secondary)]">Last Updated At</div>
                <div class="mt-1 font-medium text-[var(--nb-text-primary)]">{{ $maintenanceUpdatedAt ?? 'Not modified yet' }}</div>
            </div>
        </div>
    </x-admin.card>

    {{-- Section 4: OTP & Password Recovery Channels --}}
    <x-admin.card title="4. OTP & Password Recovery Channels" subtitle="Choose how sign-in and password reset codes are delivered">
        <div class="mb-4 flex flex-wrap gap-3 text-xs font-medium" data-testid="otp-settings-status">
            <span class="rounded-full px-3 py-1 {{ ($otpEmailConfigured ?? false) ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">
                Email: {{ ($otpEmailConfigured ?? false) ? 'configured' : 'not configured' }}
            </span>
            <span class="rounded-full px-3 py-1 {{ ($otpWhatsappTemplateSet ?? false) ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">
                WhatsApp: {{ ($otpWhatsappTemplateSet ?? false) ? 'template set' : 'not set' }}
            </span>
        </div>

        <form wire:submit="saveOtpSettings" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">OTP Channel</label>
                    <select
                        wire:model="otpChannel"
                        @disabled(auth()->user()?->cannot('settings.update'))
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    >
                        <option value="email">Email (default)</option>
                        <option value="whatsapp">WhatsApp (fallback to Email)</option>
                        <option value="both">Both (customer chooses)</option>
                    </select>
                    @error('otpChannel') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">WhatsApp Template Name</label>
                    <input
                        type="text"
                        wire:model="whatsappTemplateName"
                        placeholder="e.g. naati_login_otp"
                        @disabled(auth()->user()?->cannot('settings.update'))
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    />
                    @error('whatsappTemplateName') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Template Language</label>
                    <input
                        type="text"
                        wire:model="whatsappTemplateLanguage"
                        placeholder="en"
                        @disabled(auth()->user()?->cannot('settings.update'))
                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    />
                    @error('whatsappTemplateLanguage') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>
            </div>

            @can('settings.update')
                <x-admin.button type="submit" wire:loading.attr="disabled" variant="primary" size="sm">
                    Save OTP Settings
                </x-admin.button>
            @endcan
        </form>
    </x-admin.card>
</div>
