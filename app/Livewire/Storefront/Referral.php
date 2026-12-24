<?php

namespace App\Livewire\Storefront;

use App\Services\ReferralService;
use App\Services\ReferralSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * "Refer & Earn": the customer's own code and share links, plus a masked list of the friends they referred.
 * The page does not exist (404) while the program is switched off.
 */
class Referral extends Component
{
    public function mount(): void
    {
        abort_unless(ReferralSettings::enabled(), 404);

        if (Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.referral')]), navigate: false);
        }
    }

    public function render(ReferralService $referrals): View
    {
        abort_unless(ReferralSettings::enabled(), 404);

        $user = Auth::user();
        $summary = $user?->customerProfile !== null ? $referrals->summaryFor($user) : null;

        return view('storefrontend.pages.referral', [
            'summary' => $summary,
            'minFirstOrderPaise' => ReferralSettings::minimumFirstOrderPaise(),
            'maxRewardsPerReferrer' => ReferralSettings::maxRewardsPerReferrer(),
        ])
            ->layout('storefrontend.layouts.app', [
                'title' => 'Refer & Earn — '.brand()->name(),
                'description' => 'Share '.brand()->name().' and earn referral rewards.',
                'bodyClass' => 'page-body page-referral',
                'styles' => ['tokens', 'base', 'layout', 'components', 'pages', 'account-hub', 'referral'],
                'pageScript' => 'referral',
                'robots' => 'noindex',
            ]);
    }
}
