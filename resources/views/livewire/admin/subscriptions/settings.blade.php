<div class="space-y-5" data-testid="admin-subscription-settings-page">
    @if (! $embedded)
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="font-headline-lg text-primary">Subscription Settings</h1>
                <p class="mt-0.5 font-body-md text-on-surface-variant">
                    Configure daily subscription rules, member pricing tiers, delivery slots, and holiday dates.
                </p>
            </div>
            @if ($isVisibleToCustomers)
                <x-admin.badge variant="ready" :dot="true" data-testid="subscription-availability-badge">Visible to customers</x-admin.badge>
            @elseif ($enabled)
                <x-admin.badge variant="warning" :dot="true" data-testid="subscription-availability-badge">Not visible yet</x-admin.badge>
            @else
                <x-admin.badge variant="neutral" :dot="true" data-testid="subscription-availability-badge">Subscriptions Disabled</x-admin.badge>
            @endif
        </div>
    @endif

    {{-- Availability Checklist --}}
    <div
        class="rounded-xl border p-4 {{ $isVisibleToCustomers ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }}"
        data-testid="subscription-availability-checklist"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="font-semibold {{ $isVisibleToCustomers ? 'text-emerald-900' : 'text-amber-900' }}">
                @if ($isVisibleToCustomers)
                    Visible to customers
                @else
                    Not visible to customers
                @endif
            </div>
            @if ($isVisibleToCustomers)
                <x-admin.badge variant="ready" :dot="true">Live</x-admin.badge>
            @else
                <x-admin.badge variant="warning" :dot="true">{{ count($availabilityIssues) }} {{ count($availabilityIssues) === 1 ? 'issue' : 'issues' }}</x-admin.badge>
            @endif
        </div>
        @if (! $isVisibleToCustomers)
            <ul class="mt-2 space-y-1 text-body-sm text-amber-900">
                @foreach ($availabilityIssues as $issue)
                    <li class="flex items-center justify-between gap-2">
                        <span>• {{ $issue['label'] }}</span>
                        <a
                            href="#sub-sec-{{ $issue['section'] }}"
                            class="font-semibold underline hover:no-underline"
                        >Fix</a>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-1 text-body-sm text-emerald-800">All checks pass: feature enabled, tier 1 active, and at least one active slot mapped.</p>
        @endif
    </div>

    {{-- General Settings --}}
    <div id="sub-sec-general" class="bg-card rounded-card border border-card-border p-5 shadow-card scroll-mt-4">
        <div class="mb-4 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-primary">General Rules</h2>
                <p class="text-body-sm text-outline">All dates and cut-off times use Asia/Kolkata (IST).</p>
            </div>
        </div>

        @if (session('subscription_settings_status'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-body-sm font-medium text-emerald-800" data-testid="subscription-settings-saved-flash">
                {{ session('subscription_settings_status') }}
            </div>
        @endif

        <form wire:submit="saveSettings" class="space-y-5" data-testid="subscription-settings-form">
            <div class="flex items-center justify-between gap-4 rounded-xl border border-border-subtle bg-surface-subtle p-3.5">
                <div>
                    <div class="font-semibold text-primary">Enable Subscriptions</div>
                    <p class="text-body-sm text-outline">When off, customers cannot start new subscriptions.</p>
                </div>
                <x-admin.toggle wire:model.live="enabled" aria-label="Enable subscriptions" data-testid="subscription-enabled-toggle" />
            </div>

            <div class="grid gap-4" style="grid-template-columns: minmax(0, 1fr);">
                <div class="space-y-1.5">
                    <label for="sub_plan_days" class="block font-label-md font-semibold text-on-surface">Plan delivery days</label>
                    <input
                        id="sub_plan_days"
                        type="number"
                        min="1"
                        max="365"
                        wire:model="planDays"
                        class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    />
                    <p class="text-body-sm text-outline">Default is 30 delivered days per plan.</p>
                    @error('planDays') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="sub_week_start_day" class="block font-label-md font-semibold text-on-surface">Week start day</label>
                    <x-admin.select id="sub_week_start_day" wire:model="weekStartDay" :options="$weekdays" aria-label="Week start day" />
                    <p class="text-body-sm text-outline">Used for the “Next week” start date option.</p>
                    @error('weekStartDay') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1.5">
                    <label class="block font-label-md font-semibold text-on-surface">Same-day cut-off for tomorrow (optional)</label>
                    <x-admin.time-12h id="sub_same_day_cutoff" model="sameDayCutoffTime" :optional="true" />
                    <p class="text-body-sm text-outline">Blank means no cut-off.</p>
                    @error('sameDayCutoffTime') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1.5">
                    <label class="block font-label-md font-semibold text-on-surface">Pause / resume notice cut-off</label>
                    <x-admin.time-12h id="sub_notice_cutoff" model="noticeCutoffTime" />
                    <p class="text-body-sm text-outline">After {{ \App\Support\Time12h::format($noticeCutoffTime) ?: '8:00 PM' }}, changes start from the day after tomorrow.</p>
                    @error('noticeCutoffTime') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="sub_max_pause_days" class="block font-label-md font-semibold text-on-surface">Max pause days (optional)</label>
                    <input
                        id="sub_max_pause_days"
                        type="number"
                        min="1"
                        max="365"
                        placeholder="Blank = unlimited"
                        wire:model="maxPauseDays"
                        class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    />
                    <p class="text-body-sm text-outline">Leave blank for unlimited vacation days.</p>
                    @error('maxPauseDays') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid gap-4" style="grid-template-columns: minmax(0, 1fr);">
                <div class="rounded-xl border border-border-subtle bg-surface-subtle p-3.5 space-y-3">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <div class="font-semibold text-primary">One-time delivery charge</div>
                            <p class="text-body-sm text-outline">Optional fee added once to the subscription price.</p>
                        </div>
                        <x-admin.toggle wire:model.live="deliveryChargeEnabled" aria-label="Enable one-time delivery charge" />
                    </div>
                    <div class="space-y-1">
                        <label for="sub_delivery_charge" class="block text-body-sm font-medium text-on-surface">Amount (₹)</label>
                        <input
                            id="sub_delivery_charge"
                            type="number"
                            min="0"
                            step="0.01"
                            wire:model="deliveryChargeRupees"
                            class="w-full max-w-xs rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                        />
                        @error('deliveryChargeRupees') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-between gap-4 rounded-xl border border-border-subtle bg-surface-subtle p-3.5">
                    <div>
                        <div class="font-semibold text-primary">Auto-assign local store</div>
                        <p class="text-body-sm text-outline">Automatically match new subscriptions to a local store covering the customer’s area.</p>
                    </div>
                    <x-admin.toggle wire:model.live="autoAssignStore" aria-label="Auto-assign local store" />
                </div>
            </div>

            <div class="flex justify-end border-t border-border-subtle pt-4">
                <x-admin.button type="submit" variant="primary" size="sm" icon="save" wire:loading.attr="disabled" wire:target="saveSettings" data-testid="save-subscription-settings">
                    Save Settings
                </x-admin.button>
            </div>
        </form>
    </div>

    {{-- Price Tiers --}}
    <div id="sub-sec-tiers" class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4 scroll-mt-4">
        <div>
            <h2 class="text-base font-semibold text-primary">Member Price Tiers</h2>
            <p class="text-body-sm text-outline">
                Price for 1..N members. For member counts above the highest configured tier N, the formula is
                <code>price(N) + (members - N) × price(1)</code>.
            </p>
        </div>

        @if (session('subscription_tiers_status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-body-sm font-medium text-emerald-800">
                {{ session('subscription_tiers_status') }}
            </div>
        @endif

        <form wire:submit="saveTier" class="grid items-end gap-3" style="grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));">
            <div class="space-y-1">
                <label for="tier_members" class="block text-body-sm font-medium text-on-surface">Members</label>
                <input id="tier_members" type="number" min="1" max="50" wire:model="tierMembers" placeholder="e.g. 1" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md" />
                @error('tierMembers') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="space-y-1">
                <label for="tier_price" class="block text-body-sm font-medium text-on-surface">Price (₹)</label>
                <input id="tier_price" type="number" min="0" step="0.01" wire:model="tierPriceRupees" placeholder="e.g. 1500" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md" />
                @error('tierPriceRupees') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-center gap-2 pb-2">
                <x-admin.toggle wire:model="tierIsActive" aria-label="Tier active" />
                <span class="text-body-sm text-on-surface-variant">Active</span>
            </div>
            <div>
                <x-admin.button type="submit" variant="primary" size="sm" icon="add">Save Tier</x-admin.button>
            </div>
        </form>

        @if ($tiers->isNotEmpty())
            <x-admin.table :headers="['Members', 'Price', 'Status', 'Actions']">
                @foreach ($tiers as $tier)
                    <tr wire:key="tier-{{ $tier->id }}">
                        <td class="px-3 py-2.5 font-semibold text-primary">{{ $tier->members }}</td>
                        <td class="px-3 py-2.5">₹{{ number_format($tier->price_paise / 100, 2) }}</td>
                        <td class="px-3 py-2.5">
                            <x-admin.badge :variant="$tier->is_active ? 'ready' : 'neutral'">{{ $tier->is_active ? 'Active' : 'Inactive' }}</x-admin.badge>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center gap-2">
                                <x-admin.button variant="outline" size="xs" wire:click="toggleTier({{ $tier->id }})">{{ $tier->is_active ? 'Disable' : 'Enable' }}</x-admin.button>
                                <x-admin.button variant="outline" size="xs" wire:click="deleteTier({{ $tier->id }})">Remove</x-admin.button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @else
            <p class="text-body-sm text-outline">No price tiers configured yet.</p>
        @endif
    </div>

    {{-- Delivery Slots --}}
    <div id="sub-sec-slots" class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4 scroll-mt-4">
        <div>
            <h2 class="text-base font-semibold text-primary">Delivery Slots</h2>
            <p class="text-body-sm text-outline">
                When mapped to an Order slot, customers see that Order slot’s standard window (single source of truth).
                Start/end times below are used as an internal fallback for unmapped slots.
            </p>
        </div>

        @if (session('subscription_slots_status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-body-sm font-medium text-emerald-800">
                {{ session('subscription_slots_status') }}
            </div>
        @endif

        <form wire:submit="saveSlot" class="space-y-4">
            <div class="grid gap-3" style="grid-template-columns: minmax(0, 1fr);">
                <div class="space-y-1">
                    <label for="slot_name" class="block text-body-sm font-medium text-on-surface">Slot name</label>
                    <input id="slot_name" type="text" wire:model="slotName" placeholder="e.g. Morning" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md" />
                    @error('slotName') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label for="slot_order_slot" class="block text-body-sm font-medium text-on-surface">Order slot</label>
                    <x-admin.select id="slot_order_slot" wire:model.live="slotOrderSlot" :options="$orderSlotOptions" placeholder="Unmapped" aria-label="Order delivery slot mapping" />
                    @if ($slotOrderSlot !== '' && isset($orderSlotWindows[$slotOrderSlot]))
                        <p class="text-body-sm text-outline">Customer window: <strong>{{ $orderSlotWindows[$slotOrderSlot] }}</strong></p>
                    @endif
                    @error('slotOrderSlot') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid gap-3" style="grid-template-columns: minmax(0, 1fr);">
                <div class="space-y-1">
                    <label class="block text-body-sm font-medium text-on-surface">Fallback start time</label>
                    <x-admin.time-12h id="slot_starts" model="slotStartsAt" />
                    @error('slotStartsAt') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="block text-body-sm font-medium text-on-surface">Fallback end time</label>
                    <x-admin.time-12h id="slot_ends" model="slotEndsAt" />
                    @error('slotEndsAt') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-wrap items-end gap-4">
                <div class="w-36 space-y-1">
                    <label for="slot_capacity" class="block text-body-sm font-medium text-on-surface">Capacity</label>
                    <input id="slot_capacity" type="number" min="1" wire:model="slotCapacity" placeholder="Unlimited" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md" />
                    @error('slotCapacity') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-center gap-2 pb-2">
                    <x-admin.toggle wire:model="slotIsActive" aria-label="Slot active" />
                    <span class="text-body-sm text-on-surface-variant">Active</span>
                </div>
                <div class="flex items-center gap-2">
                    <x-admin.button type="submit" variant="primary" size="sm" icon="save">{{ $editingSlotId ? 'Update' : 'Add Slot' }}</x-admin.button>
                    @if ($editingSlotId)
                        <x-admin.button type="button" variant="outline" size="sm" wire:click="resetSlotForm">Cancel</x-admin.button>
                    @endif
                </div>
            </div>
        </form>

        @if ($deliverySlots->isNotEmpty())
            <x-admin.table :headers="['Name', 'Order Slot', 'Window', 'Capacity', 'Status', 'Actions']">
                @foreach ($deliverySlots as $slot)
                    <tr wire:key="slot-{{ $slot->id }}">
                        <td class="px-3 py-2.5 font-semibold text-primary">{{ $slot->name }}</td>
                        <td class="px-3 py-2.5">
                            @if ($slot->order_slot)
                                <x-admin.badge variant="info">{{ $orderSlotOptions[$slot->order_slot] ?? $slot->order_slot }}</x-admin.badge>
                            @else
                                <x-admin.badge variant="warning">Unmapped</x-admin.badge>
                            @endif
                        </td>
                        <td class="px-3 py-2.5">{{ $slot->displayWindow() }}</td>
                        <td class="px-3 py-2.5">{{ $slot->capacity ?? 'Unlimited' }}</td>
                        <td class="px-3 py-2.5">
                            <x-admin.badge :variant="$slot->is_active ? 'ready' : 'neutral'">{{ $slot->is_active ? 'Active' : 'Inactive' }}</x-admin.badge>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center gap-2">
                                <x-admin.button variant="outline" size="xs" wire:click="editSlot({{ $slot->id }})">Edit</x-admin.button>
                                <x-admin.button variant="outline" size="xs" wire:click="toggleSlot({{ $slot->id }})">{{ $slot->is_active ? 'Disable' : 'Enable' }}</x-admin.button>
                                <x-admin.button variant="outline" size="xs" wire:click="deleteSlot({{ $slot->id }})">Delete</x-admin.button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @else
            <p class="text-body-sm text-outline">No delivery slots configured yet.</p>
        @endif
    </div>

    {{-- Holidays --}}
    <div id="sub-sec-holidays" class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4 scroll-mt-4">
        <div>
            <h2 class="text-base font-semibold text-primary">Holiday Dates</h2>
            <p class="text-body-sm text-outline">Adding a holiday skips scheduled deliveries on that date and extends each affected subscription by 1 day.</p>
        </div>

        @if (session('subscription_holidays_status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-body-sm font-medium text-emerald-800">
                {{ session('subscription_holidays_status') }}
            </div>
        @endif

        <form wire:submit="addHoliday" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-3">
            <div class="space-y-1">
                <label for="holiday_date" class="block text-body-sm font-medium text-on-surface">Date</label>
                <input id="holiday_date" type="date" wire:model="holidayDate" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md" />
                @error('holidayDate') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="space-y-1">
                <label for="holiday_reason" class="block text-body-sm font-medium text-on-surface">Reason (optional)</label>
                <input id="holiday_reason" type="text" wire:model="holidayReason" placeholder="e.g. Festival" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md" />
                @error('holidayReason') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <x-admin.button type="submit" variant="primary" size="sm" icon="event_busy">Add Holiday</x-admin.button>
            </div>
        </form>

        @if ($holidays->isNotEmpty())
            <x-admin.table :headers="['Date', 'Reason', 'Actions']">
                @foreach ($holidays as $holiday)
                    <tr wire:key="holiday-{{ $holiday->id }}">
                        <td class="px-3 py-2.5 font-semibold text-primary">{{ $holiday->date->toDateString() }}</td>
                        <td class="px-3 py-2.5">{{ $holiday->reason ?: '—' }}</td>
                        <td class="px-3 py-2.5">
                            <x-admin.button variant="outline" size="xs" wire:click="deleteHoliday({{ $holiday->id }})">Remove</x-admin.button>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @else
            <p class="text-body-sm text-outline">No holiday dates configured.</p>
        @endif
    </div>
</div>
