<div class="space-y-6" data-testid="admin-referrals-page">
    @php
        $money = static fn (int $paise): string => '₹'.number_format($paise / 100, 2);
        $inputClass = 'w-full max-w-xs rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15';
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-headline-lg text-primary">Referrals</h1>
            <p class="mt-0.5 font-body-md text-on-surface-variant">
                Customers share a code. When the friend's first order is delivered, the wallet rewards are credited once, and taken back if that order is refunded.
            </p>
            <p class="mt-1 text-body-sm text-outline" data-testid="referral-status-line">{{ $statusLine }}</p>
        </div>
        @if ($canManage)
            <x-admin.button variant="outline" size="sm" icon="settings" wire:click="openSettings" data-testid="referral-settings-button">Settings</x-admin.button>
        @endif
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5" data-testid="referral-totals">
        <x-admin.stat-card label="Total referrals" :value="(string) $totals['total']" icon="group_add" data-testid="referral-total" />
        <x-admin.stat-card label="Pending" :value="(string) $totals['pending']" caption="Waiting for a first delivery" icon="hourglass_top" data-testid="referral-pending" />
        <x-admin.stat-card label="Rewarded" :value="(string) $totals['rewarded']" icon="redeem" data-testid="referral-rewarded" />
        <x-admin.stat-card label="Reversed" :value="(string) $totals['reversed']" icon="undo" data-testid="referral-reversed" />
        <x-admin.stat-card label="Rewards paid" :value="$money($totals['paid_paise'])" caption="Net of reversals" icon="savings" data-testid="referral-paid" />
    </div>

    <!-- Settings popup -->
    @if ($canManage)
    <x-admin.modal name="referral-settings-modal" title="Referral Settings" maxWidth="2xl" :confirm-close="true">
    <form wire:submit="saveSettings" id="referral-settings-form" class="space-y-4" data-testid="referral-settings-card">
        <p class="font-body-sm text-outline">Codes already applied keep earning their reward after delivery, even if you switch the program off later. Reward amounts are fixed when the first order is delivered.</p>

        <div class="flex items-center justify-between gap-4 rounded-xl border border-border-subtle bg-surface-subtle p-3">
            <div>
                <div class="font-semibold text-primary">Referral program is {{ $referralEnabled ? 'on' : 'off' }}</div>
                <p class="text-body-sm text-outline">When off, customers see no referral pages or code fields and new codes cannot be applied.</p>
            </div>
            @if ($canManage)
                <x-admin.toggle wire:model.live="referralEnabled" aria-label="Referral program enabled" data-testid="referral-enabled-switch" />
            @else
                <x-admin.badge :variant="$referralEnabled ? 'ready' : 'neutral'" :dot="true">{{ $referralEnabled ? 'On' : 'Off' }}</x-admin.badge>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="space-y-1.5">
                <label for="referral_referrer_reward" class="block font-label-md text-on-surface font-semibold">Referrer reward (₹)</label>
                <input id="referral_referrer_reward" type="number" min="0" step="0.01" wire:model="referrerRewardRupees" @disabled(! $canManage) data-testid="referral-referrer-reward" class="{{ $inputClass }}" />
                <p class="text-body-sm text-outline">Credited to the customer who shared the code.</p>
                @error('referrerRewardRupees') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="space-y-1.5">
                <label for="referral_referred_reward" class="block font-label-md text-on-surface font-semibold">Friend reward (₹)</label>
                <input id="referral_referred_reward" type="number" min="0" step="0.01" wire:model="referredRewardRupees" @disabled(! $canManage) data-testid="referral-referred-reward" class="{{ $inputClass }}" />
                <p class="text-body-sm text-outline">Credited to the new customer. 0 pays only the referrer.</p>
                @error('referredRewardRupees') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="space-y-1.5">
                <label for="referral_min_first_order" class="block font-label-md text-on-surface font-semibold">Minimum first order (₹)</label>
                <input id="referral_min_first_order" type="number" min="0" step="0.01" wire:model="minFirstOrderRupees" @disabled(! $canManage) data-testid="referral-min-order" class="{{ $inputClass }}" />
                <p class="text-body-sm text-outline">Items total after discounts, without the delivery fee. 0 means no minimum.</p>
                @error('minFirstOrderRupees') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="space-y-1.5">
                <label for="referral_max_rewards" class="block font-label-md text-on-surface font-semibold">Rewards per referrer (cap)</label>
                <input id="referral_max_rewards" type="number" min="0" step="1" wire:model="maxRewardsPerReferrer" @disabled(! $canManage) data-testid="referral-max-rewards" class="{{ $inputClass }}" />
                <p class="text-body-sm text-outline">Most rewarded referrals one customer can earn. 0 means unlimited.</p>
                @error('maxRewardsPerReferrer') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="space-y-1.5">
            <label for="referral_share_message" class="block font-label-md text-on-surface font-semibold">WhatsApp share message</label>
            <textarea id="referral_share_message" rows="3" wire:model="shareMessage" @disabled(! $canManage) data-testid="referral-share-message" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"></textarea>
            <p class="text-body-sm text-outline">Use {brand}, {code}, {link} and {reward}. Leave blank for the default message. The link is added if you leave it out.</p>
            @error('shareMessage') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
        </div>

    </form>
        <x-slot:footer>
            <x-admin.button variant="outline" size="sm" @click="requestClose()" data-testid="referral-settings-cancel">Cancel</x-admin.button>
            <x-admin.button type="submit" form="referral-settings-form" variant="primary" size="sm" icon="save" wire:loading.attr="disabled" wire:target="saveSettings" data-testid="referral-settings-save">Save Settings</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
    @endif

    <!-- Filters -->
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
        <div class="grid grid-cols-1 items-center gap-3 md:grid-cols-6 xl:grid-cols-12">
            <div class="md:col-span-4 xl:col-span-6">
                <x-admin.input wire:model.live.debounce.400ms="search" icon="search" placeholder="Search customer name, mobile or code..." aria-label="Search referrals" />
            </div>
            <div class="md:col-span-2 xl:col-span-3">
                <x-admin.select wire:model.live="statusFilter" :options="$statusOptions" aria-label="Filter by status" />
            </div>
            <div class="flex justify-end md:col-span-6 xl:col-span-3">
                <x-admin.button variant="outline" size="sm" icon="refresh" wire:click="resetFilters" title="Reset filters" aria-label="Reset filters" />
            </div>
        </div>
    </div>

    <!-- Referral table -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden" data-testid="referral-table">
        @if ($referrals->count() > 0)
            <x-admin.table :headers="['Referrer', 'Referred customer', 'Code', 'Status', 'First order', 'Rewards', 'Dates', 'Actions']">
                @foreach ($referrals as $referral)
                    <tr wire:key="referral-{{ $referral->id }}" class="hover:bg-surface-container-low/40 transition-colors" data-testid="referral-row">
                        <td class="min-w-[160px] px-3 py-3.5">
                            @if ($canViewCustomers && $referral->referrer?->customerProfile)
                                <a class="font-semibold text-primary underline" href="{{ route('admin.customers.show', $referral->referrer->customerProfile->id) }}">{{ $referral->referrer->name }}</a>
                            @else
                                <span class="font-semibold text-primary">{{ $referral->referrer?->name }}</span>
                            @endif
                        </td>
                        <td class="min-w-[160px] px-3 py-3.5">
                            @if ($canViewCustomers && $referral->referredUser?->customerProfile)
                                <a class="font-semibold text-primary underline" href="{{ route('admin.customers.show', $referral->referredUser->customerProfile->id) }}">{{ $referral->referredUser->name }}</a>
                            @else
                                <span class="font-semibold text-primary">{{ $referral->referredUser?->name }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5 font-data-mono text-body-sm">{{ $referral->code_used }}</td>
                        <td class="whitespace-nowrap px-3 py-3.5">
                            <x-admin.badge :variant="$referral->status->badgeVariant()" :dot="true">{{ $referral->status->label() }}</x-admin.badge>
                            @if ($referral->status === \App\Enums\ReferralStatus::Rejected && filled($referral->rejected_reason))
                                <p class="mt-1 max-w-[220px] text-body-sm text-outline" data-testid="referral-rejected-reason">{{ $referral->rejected_reason }}</p>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5 text-body-sm">
                            @if ($referral->firstOrder)
                                <a class="underline" href="{{ route('admin.orders.show', $referral->firstOrder->id) }}">{{ $referral->firstOrder->order_code }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5 font-data-mono text-body-sm">
                            @if (in_array($referral->status, [\App\Enums\ReferralStatus::Rewarded, \App\Enums\ReferralStatus::Reversed], true))
                                {{ $money((int) $referral->referrer_reward_paise) }} / {{ $money((int) $referral->referred_reward_paise) }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5 text-body-sm text-on-surface-variant">
                            <div>Joined {{ $referral->created_at?->timezone('Asia/Kolkata')->format('j M Y') }}</div>
                            @if ($referral->rewarded_at)
                                <div>Rewarded {{ $referral->rewarded_at->timezone('Asia/Kolkata')->format('j M Y') }}</div>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5">
                            @if ($canManage && $referral->status === \App\Enums\ReferralStatus::Pending)
                                <x-admin.button variant="outline" size="sm" icon="block" wire:click="startReject({{ $referral->id }})" data-testid="referral-reject">Reject</x-admin.button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            @if ($referrals->hasPages())
                <div class="px-4 py-3 border-t border-border-subtle">
                    {{ $referrals->links() }}
                </div>
            @endif
        @else
            <div class="p-8">
                <x-admin.empty-state icon="group_add" title="No referrals found" description="Referrals appear here once a customer uses a code." />
            </div>
        @endif
    </div>

    <!-- Reject Modal -->
    <x-admin.modal name="reject-referral-modal" title="Reject Referral" maxWidth="md">
        <form wire:submit="confirmReject" class="space-y-4">
            <p class="text-body-sm text-on-surface-variant">A rejected referral never pays a reward. This cannot be undone.</p>
            <div class="space-y-1.5">
                <label for="referral_reject_reason" class="block font-label-md text-on-surface font-semibold">Reason</label>
                <textarea id="referral_reject_reason" rows="3" wire:model="rejectReason" data-testid="referral-reject-reason" class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"></textarea>
                @error('rejectReason') <p class="text-body-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'reject-referral-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm" data-testid="referral-reject-confirm">Reject referral</x-admin.button>
            </div>
        </form>
    </x-admin.modal>
</div>
