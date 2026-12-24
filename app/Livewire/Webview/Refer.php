<?php

namespace App\Livewire\Webview;

use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Services\CartService;
use App\Services\ReferralService;
use App\Services\ReferralSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Read-only referral page for the webview: the code, the share link and a WhatsApp share button of the customer
 * behind the webview session only. Hidden (404) while the program is switched off.
 */
class Refer extends Component
{
    use InteractsWithWebview;

    public function render(ReferralService $referrals, CartService $carts): View
    {
        $user = $this->webviewUser();

        abort_unless(ReferralSettings::enabled(), 404);

        return view('webview.pages.refer', [
            'summary' => $referrals->summaryFor($user),
            'minFirstOrderPaise' => ReferralSettings::minimumFirstOrderPaise(),
            'maxRewardsPerReferrer' => ReferralSettings::maxRewardsPerReferrer(),
        ])->layout('webview.layouts.app', [
            'title' => 'Refer & Earn — '.brand()->name(),
            'bodyClass' => 'page-refer',
            'styles' => ['pages', 'account-hub', 'referral'],
            'scripts' => ['referral'],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
        ]);
    }
}
