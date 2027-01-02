<div class="space-y-6" data-testid="admin-subscription-show">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="font-headline-lg text-primary">Subscription #{{ $subscription->id }}</h1>
                <x-admin.badge :variant="$effectiveStatus === \App\Enums\SubscriptionStatus::Active ? 'ready' : ($effectiveStatus === \App\Enums\SubscriptionStatus::Paused ? 'warning' : 'info')">
                    {{ $effectiveStatus->label() }}
                </x-admin.badge>
            </div>
            <p class="mt-0.5 font-body-md text-on-surface-variant">
                {{ $subscription->customer_name }} · {{ $subscription->customer_phone }}
            </p>
        </div>
        <a href="{{ route('admin.subscriptions.index') }}" class="inline-flex items-center gap-1 rounded-control border border-border-subtle px-3 py-2 text-body-sm font-semibold text-primary hover:bg-surface-subtle">
            ← Back to Subscriptions
        </a>
    </div>

    @if (session('subscription_show_status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-body-sm font-medium text-emerald-800">
            {{ session('subscription_show_status') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        {{-- Plan & Payment --}}
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-3 lg:col-span-2">
            <h2 class="text-base font-semibold text-primary">Plan &amp; Payment</h2>
            <dl class="grid grid-cols-2 gap-3 text-body-sm sm:grid-cols-3">
                <div><dt class="text-outline">Members</dt><dd class="font-semibold">{{ $subscription->members }}</dd></div>
                <div><dt class="text-outline">Plan days</dt><dd class="font-semibold">{{ $subscription->plan_days }}</dd></div>
                <div><dt class="text-outline">Slot</dt><dd class="font-semibold">{{ $subscription->slot?->name ?? '—' }} ({{ $subscription->slot?->displayWindow() ?? '—' }})</dd></div>
                <div><dt class="text-outline">Start date</dt><dd class="font-semibold">{{ $subscription->start_date?->format('d M Y') }}</dd></div>
                <div><dt class="text-outline">End date</dt><dd class="font-semibold">{{ $subscription->end_date?->format('d M Y') ?? '—' }}</dd></div>
                <div><dt class="text-outline">Auto-renew</dt><dd class="font-semibold">{{ $subscription->auto_renew ? 'Yes' : 'No' }}</dd></div>
                <div><dt class="text-outline">Plan price</dt><dd class="font-semibold">₹{{ number_format($subscription->price_amount_paise / 100, 2) }}</dd></div>
                <div><dt class="text-outline">Delivery charge</dt><dd class="font-semibold">₹{{ number_format($subscription->delivery_charge_amount_paise / 100, 2) }}</dd></div>
                <div><dt class="text-outline">Total paid</dt><dd class="font-bold text-primary">₹{{ number_format($subscription->total_amount_paise / 100, 2) }}</dd></div>
                <div><dt class="text-outline">Payment ref</dt><dd class="font-mono text-xs">{{ $subscription->payment_reference ?: '—' }}</dd></div>
                <div><dt class="text-outline">Paid at</dt><dd class="font-semibold">{{ $subscription->paid_at?->setTimezone('Asia/Kolkata')->format('d M Y, g:i A') ?? '—' }}</dd></div>
            </dl>
            @if (is_array($subscription->address_snapshot))
                <div class="border-t border-border-subtle pt-3 text-body-sm">
                    <div class="font-semibold text-primary">Delivery address</div>
                    <p class="text-on-surface-variant">
                        {{ $subscription->address_snapshot['address_line_1'] ?? '' }}
                        @if(! empty($subscription->address_snapshot['area'])), {{ $subscription->address_snapshot['area'] }}@endif,
                        {{ $subscription->address_snapshot['city'] ?? '' }} {{ $subscription->address_snapshot['pincode'] ?? '' }}
                    </p>
                </div>
            @endif
        </div>

        {{-- Store assignment --}}
        <div id="assign-store" class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4 scroll-mt-4">
            <h2 class="text-base font-semibold text-primary">Assigned Store</h2>
            <div class="text-body-sm">
                @if ($subscription->localStore)
                    <div class="font-semibold text-on-surface">{{ $subscription->localStore->name }}</div>
                    <x-admin.badge variant="neutral">{{ $subscription->assignment_mode }}</x-admin.badge>
                @else
                    <x-admin.badge variant="warning">Unassigned</x-admin.badge>
                @endif
            </div>

            <form wire:submit="reassignStore" class="space-y-3" data-testid="subscription-reassign-form">
                <div class="space-y-1">
                    <label for="reassign_store" class="block text-body-sm font-medium">Reassign to store</label>
                    <x-admin.select id="reassign_store" wire:model="selectedStoreId" :options="$storeOptions" placeholder="Select store..." />
                    @error('selectedStoreId') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                    @error('store') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 text-body-sm text-on-surface-variant">
                    <input type="checkbox" wire:model.live="overrideAnyStore" />
                    <span>Show any active store (override area coverage)</span>
                </label>
                <x-admin.button type="submit" variant="primary" size="sm" icon="swap_horiz">Save Store Assignment</x-admin.button>
            </form>

            <form wire:submit="changeSlot" class="space-y-3 border-t border-border-subtle pt-4" data-testid="admin-change-slot-form">
                <div class="space-y-1">
                    <label for="change_slot" class="block text-body-sm font-medium">Change delivery slot</label>
                    <x-admin.select id="change_slot" wire:model="selectedSlotId" :options="$slotOptions" placeholder="Select slot..." />
                    @error('slot') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                </div>
                <x-admin.button type="submit" variant="outline" size="sm" icon="schedule">Update Slot</x-admin.button>
            </form>
        </div>
    </div>

    {{-- Delivery schedule --}}
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="border-b border-border-subtle px-5 py-3">
            <h2 class="text-base font-semibold text-primary">Delivery Schedule ({{ $deliveries->count() }} rows)</h2>
        </div>
        @if ($deliveries->isNotEmpty())
            <div class="overflow-x-auto">
                <x-admin.table :headers="['#', 'Date', 'Status', 'Slot', 'Store', 'Order', 'Order creation', 'Delivered at']">
                    @php
                        $todayMarked = false;
                        $tomorrowMarked = false;
                    @endphp
                    @foreach ($deliveries as $row)
                        @php
                            $rowDateStr = $row->delivery_date->toDateString();
                            $isDelivered = $row->status === \App\Enums\SubscriptionDeliveryStatus::Delivered;
                            $rowTintClass = '';
                            $dateChip = null;
                            if (! $isDelivered && ! $todayMarked && $rowDateStr === $todayIstStr) {
                                $rowTintClass = 'bg-amber-50';
                                $dateChip = ['label' => 'Today', 'class' => 'bg-amber-100 text-amber-800'];
                                $todayMarked = true;
                            } elseif (! $isDelivered && ! $tomorrowMarked && $rowDateStr === $tomorrowIstStr) {
                                $rowTintClass = 'bg-emerald-50';
                                $dateChip = ['label' => 'Tomorrow', 'class' => 'bg-emerald-100 text-emerald-800'];
                                $tomorrowMarked = true;
                            }
                        @endphp
                        <tr wire:key="del-{{ $row->id }}" class="{{ $rowTintClass }}">
                            <td class="px-3 py-2 text-body-sm whitespace-nowrap">{{ $row->seq ?? '—' }}</td>
                            <td class="px-3 py-2 text-body-sm font-medium whitespace-nowrap">
                                {{ $row->delivery_date->format('d M Y') }}
                                @if ($dateChip !== null)
                                    <span class="ml-1 inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium {{ $dateChip['class'] }}">{{ $dateChip['label'] }}</span>
                                @endif
                                @if ($row->extension_for_delivery_id !== null)
                                    @php $origRow = $deliveries->firstWhere('id', $row->extension_for_delivery_id); @endphp
                                    <span class="ml-1 inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                                        Replaces {{ $origRow?->delivery_date?->format('j M') ?? '#'.$row->extension_for_delivery_id }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <x-admin.badge variant="neutral">{{ $row->status->label() }}</x-admin.badge>
                                @if ($row->status === \App\Enums\SubscriptionDeliveryStatus::SkippedVacation && $row->updated_date !== null)
                                    <div class="mt-0.5 text-[11px] text-outline">Extended to {{ $row->updated_date->format('d M Y') }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-body-sm whitespace-nowrap">{{ $row->slot?->name ?? '—' }}</td>
                            <td class="px-3 py-2 text-body-sm whitespace-nowrap">{{ $row->localStore?->name ?? 'Unassigned' }}</td>
                            <td class="px-3 py-2 text-body-sm whitespace-nowrap">
                                @if ($row->order !== null)
                                    @if ($canViewOrders)
                                        <a href="{{ route('admin.orders.show', $row->order) }}" class="font-medium text-primary hover:underline">{{ $row->order->order_code }}</a>
                                    @else
                                        <span>{{ $row->order->order_code }}</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-2 text-body-sm whitespace-nowrap">
                                @if ($row->order !== null)
                                    Created {{ $row->order->created_at?->setTimezone('Asia/Kolkata')->format('j M Y, g:i A') ?? '—' }}
                                @elseif ($row->status === \App\Enums\SubscriptionDeliveryStatus::SkippedVacation)
                                    <span class="text-outline">Skipped (vacation)</span>
                                @elseif ($row->generation_status === \App\Enums\SubscriptionDeliveryGenerationStatus::Failed)
                                    <span class="text-xs font-medium text-danger" title="{{ $row->generation_error }}">Failed, will retry</span>
                                    @if ($rowDateStr <= $todayIstStr)
                                        @can('subscriptions.manage')
                                            <div class="mt-1">
                                                <x-admin.button type="button" variant="outline" size="xs" wire:click="createOrderNow({{ $row->id }})">Create order now</x-admin.button>
                                            </div>
                                        @endcan
                                    @endif
                                @elseif ($row->status === \App\Enums\SubscriptionDeliveryStatus::Scheduled)
                                    @if ($rowDateStr <= $todayIstStr)
                                        <div>Creates on next run</div>
                                        @can('subscriptions.manage')
                                            <div class="mt-1">
                                                <x-admin.button type="button" variant="outline" size="xs" wire:click="createOrderNow({{ $row->id }})">Create order now</x-admin.button>
                                            </div>
                                        @endcan
                                    @else
                                        Will be created {{ $dailyOrderService->expectedCreationAt($row)->format('j M Y, g:i A') }}
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-2 text-body-sm whitespace-nowrap">{{ $row->delivered_at?->setTimezone('Asia/Kolkata')->format('d M Y, g:i A') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </x-admin.table>
            </div>
        @else
            <p class="p-5 text-body-sm text-outline">No delivery rows scheduled yet.</p>
        @endif
    </div>

    {{-- Vacations & Activity --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
            <h2 class="text-base font-semibold text-primary">Vacations / Pauses</h2>

            <form wire:submit="addVacation" class="space-y-3 rounded-xl border border-border-subtle bg-surface-subtle p-3.5" data-testid="admin-vacation-form">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="block text-body-sm">
                        <span class="font-medium">From date</span>
                        <input type="date" wire:model="vacFromDate" class="mt-1 w-full rounded-control border border-input-border bg-input-bg px-3 py-1.5 text-body-sm" />
                    </label>
                    <label class="block text-body-sm">
                        <span class="font-medium">To date</span>
                        <input type="date" wire:model="vacToDate" class="mt-1 w-full rounded-control border border-input-border bg-input-bg px-3 py-1.5 text-body-sm" />
                    </label>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="block text-body-sm">
                        <span class="font-medium">Channel</span>
                        <select wire:model="vacChannel" class="mt-1 w-full rounded-control border border-input-border bg-input-bg px-3 py-1.5 text-body-sm">
                            <option value="phone">Phone call</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="other">Other</option>
                        </select>
                    </label>
                    <label class="block text-body-sm">
                        <span class="font-medium">Note</span>
                        <input type="text" wire:model="vacNote" placeholder="Optional reason" class="mt-1 w-full rounded-control border border-input-border bg-input-bg px-3 py-1.5 text-body-sm" />
                    </label>
                </div>
                <label class="flex items-center gap-2 text-body-sm text-on-surface-variant">
                    <input type="checkbox" wire:model="vacOverrideCutoff" />
                    <span>Override notice cut-off</span>
                </label>
                @error('vacation') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
                <x-admin.button type="submit" variant="primary" size="sm" icon="beach_access">Add vacation</x-admin.button>
            </form>

            @if ($subscription->pauses->isNotEmpty())
                <ul class="divide-y divide-border-subtle text-body-sm">
                    @foreach ($subscription->pauses->sortByDesc('from_date') as $pause)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                            <div>
                                <div class="font-medium">{{ $pause->from_date->format('d M Y') }} – {{ $pause->to_date->format('d M Y') }} ({{ $pause->days }}d)</div>
                                <div class="text-outline">
                                    {{ ucfirst($pause->requested_by) }}@if ($pause->channel) · {{ ucfirst($pause->channel) }}@endif
                                    @if ($pause->note) · {{ $pause->note }}@endif
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <x-admin.badge variant="neutral">{{ $pause->status->label() }}</x-admin.badge>
                                @if (in_array($pause->status, [\App\Enums\SubscriptionPauseStatus::Scheduled, \App\Enums\SubscriptionPauseStatus::Active], true))
                                    <x-admin.button variant="outline" size="xs" wire:click="cancelVacation({{ $pause->id }})">Cancel</x-admin.button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-body-sm text-outline">No pauses recorded.</p>
            @endif
        </div>

        <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-3">
            <h2 class="text-base font-semibold text-primary">Activity Timeline</h2>
            @if ($auditLogs->isNotEmpty())
                <ul class="divide-y divide-border-subtle text-body-sm">
                    @foreach ($auditLogs as $log)
                        <li class="py-2">
                            <div class="font-medium text-primary">{{ $log->action }}</div>
                            <div class="text-outline">{{ $log->created_at?->setTimezone('Asia/Kolkata')->format('d M Y, g:i A') }}</div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-body-sm text-outline">No activity logged yet.</p>
            @endif
        </div>
    </div>
</div>
