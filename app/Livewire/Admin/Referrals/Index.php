<?php

namespace App\Livewire\Admin\Referrals;

use App\Enums\ReferralStatus;
use App\Enums\WalletTransactionSource;
use App\Enums\WalletTransactionType;
use App\Models\Referral;
use App\Models\WalletTransaction;
use App\Services\ReferralService;
use App\Services\ReferralSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public bool $referralEnabled = false;

    public string $referrerRewardRupees = '0';

    public string $referredRewardRupees = '0';

    public string $minFirstOrderRupees = '0';

    public string $maxRewardsPerReferrer = '0';

    public string $shareMessage = '';

    public string $search = '';

    /** all, or a ReferralStatus value */
    public string $statusFilter = 'all';

    public ?int $rejectingId = null;

    public string $rejectReason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('referral.view'), 403);

        $this->loadSettings();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->statusFilter = 'all';
        $this->resetPage();
    }

    /**
     * Open the settings popup with the saved values, so a cancelled edit never shows up again.
     */
    public function openSettings(): void
    {
        abort_unless(auth()->user()->can('referral.manage'), 403);

        $this->resetErrorBag();
        $this->loadSettings();
        $this->dispatch('open-modal', 'referral-settings-modal');
    }

    public function saveSettings(ReferralSettings $settings): void
    {
        abort_unless(auth()->user()->can('referral.manage'), 403);

        $validated = $this->validate([
            'referralEnabled' => ['boolean'],
            'referrerRewardRupees' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'referredRewardRupees' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'minFirstOrderRupees' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'maxRewardsPerReferrer' => ['required', 'integer', 'min:0', 'max:100000'],
            'shareMessage' => ['nullable', 'string', 'max:'.ReferralSettings::SHARE_MESSAGE_MAX_LENGTH],
        ], [
            'referrerRewardRupees.required' => 'Enter the referrer reward (0 pays nothing).',
            'referredRewardRupees.required' => 'Enter the friend reward (0 pays only the referrer).',
            'minFirstOrderRupees.required' => 'Enter the minimum first order amount (0 means no minimum).',
            'maxRewardsPerReferrer.required' => 'Enter the cap per referrer (0 means unlimited).',
        ]);

        try {
            $settings->update(auth()->user(), [
                'enabled' => (bool) $validated['referralEnabled'],
                'referrer_reward_paise' => (int) round(((float) $validated['referrerRewardRupees']) * 100),
                'referred_reward_paise' => (int) round(((float) $validated['referredRewardRupees']) * 100),
                'min_first_order_paise' => (int) round(((float) $validated['minFirstOrderRupees']) * 100),
                'max_rewards_per_referrer' => (int) $validated['maxRewardsPerReferrer'],
                'share_message' => (string) ($validated['shareMessage'] ?? ''),
            ]);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $this->loadSettings();

        $this->dispatch('close-modal', 'referral-settings-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Referral Settings Saved', message: 'The referral settings were updated.');
    }

    public function startReject(int $referralId): void
    {
        abort_unless(auth()->user()->can('referral.manage'), 403);

        $this->rejectingId = $referralId;
        $this->rejectReason = '';
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'reject-referral-modal');
    }

    public function confirmReject(ReferralService $referrals): void
    {
        abort_unless(auth()->user()->can('referral.manage'), 403);

        $this->validate([
            'rejectReason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'rejectReason.required' => 'Give a reason for rejecting this referral.',
            'rejectReason.min' => 'Give a reason of at least 3 characters.',
        ]);

        $referral = Referral::query()->findOrFail($this->rejectingId);

        try {
            $referrals->reject(auth()->user(), $referral, $this->rejectReason);
        } catch (ValidationException $exception) {
            $this->addError('rejectReason', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        $this->rejectingId = null;
        $this->rejectReason = '';
        $this->dispatch('close-modal', 'reject-referral-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Referral Rejected', message: 'The referral will not be paid.');
    }

    public function render(): View
    {
        return view('livewire.admin.referrals.index', [
            'referrals' => $this->referralQuery()->paginate(15),
            'totals' => $this->totals(),
            'statusLine' => $this->statusLine(),
            'statusOptions' => ['all' => 'All statuses'] + ReferralStatus::options(),
            'canManage' => auth()->user()->can('referral.manage'),
            'canViewCustomers' => auth()->user()->can('customers.view'),
        ])->layout('layouts.admin', [
            'title' => 'Referrals',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Promotions'],
                ['label' => 'Referrals'],
            ],
        ]);
    }

    /**
     * The saved settings in one line, shown to everyone who can view the page.
     */
    private function statusLine(): string
    {
        if (! ReferralSettings::enabled()) {
            return 'Referral program: Off';
        }

        return 'Referral program: On · Referrer '.ReferralService::formatRupees(ReferralSettings::referrerRewardPaise())
            .' · Friend '.ReferralService::formatRupees(ReferralSettings::referredRewardPaise());
    }

    private function loadSettings(): void
    {
        $rupees = static fn (int $paise): string => $paise % 100 === 0 ? (string) intdiv($paise, 100) : number_format($paise / 100, 2, '.', '');

        $this->referralEnabled = ReferralSettings::enabled();
        $this->referrerRewardRupees = $rupees(ReferralSettings::referrerRewardPaise());
        $this->referredRewardRupees = $rupees(ReferralSettings::referredRewardPaise());
        $this->minFirstOrderRupees = $rupees(ReferralSettings::minimumFirstOrderPaise());
        $this->maxRewardsPerReferrer = (string) ReferralSettings::maxRewardsPerReferrer();
        $this->shareMessage = ReferralSettings::shareMessageTemplate();
    }

    /**
     * @return array{total: int, pending: int, rewarded: int, reversed: int, paid_paise: int}
     */
    private function totals(): array
    {
        $counts = Referral::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $count = fn (ReferralStatus $status): int => (int) ($counts[$status->value] ?? 0);

        $credit = WalletTransactionType::Credit->value;
        $net = WalletTransaction::query()
            ->where('source', WalletTransactionSource::Referral->value)
            ->selectRaw('COALESCE(SUM(CASE WHEN type = ? THEN amount_paise ELSE -amount_paise END), 0) as net', [$credit])
            ->value('net');

        return [
            'total' => (int) $counts->sum(),
            'pending' => $count(ReferralStatus::Pending),
            'rewarded' => $count(ReferralStatus::Rewarded),
            'reversed' => $count(ReferralStatus::Reversed),
            'paid_paise' => max(0, (int) $net),
        ];
    }

    private function referralQuery(): Builder
    {
        $term = trim($this->search);

        return Referral::query()
            ->with([
                'referrer:id,name,mobile_number',
                'referrer.customerProfile:id,user_id',
                'referredUser:id,name,mobile_number',
                'referredUser.customerProfile:id,user_id',
                'firstOrder:id,order_code',
            ])
            ->when($this->statusFilter !== 'all' && ReferralStatus::tryFrom($this->statusFilter) !== null, fn (Builder $query): Builder => $query->where('status', $this->statusFilter))
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(function (Builder $sub) use ($like): void {
                    $sub->where('code_used', 'like', $like)
                        ->orWhereHas('referrer', fn (Builder $user): Builder => $user->where('name', 'like', $like)->orWhere('mobile_number', 'like', $like))
                        ->orWhereHas('referredUser', fn (Builder $user): Builder => $user->where('name', 'like', $like)->orWhere('mobile_number', 'like', $like));
                });
            })
            ->orderByDesc('id');
    }
}
