<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Referral extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.referral')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Refer & Earn — '.brand()->name(),
                'description' => 'Share '.brand()->name().' and earn referral rewards.',
                'bodyClass' => 'page-body page-referral',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'account-hub',
                ],
                'pageScript' => 'referral',
                'robots' => 'noindex',
            ]);
    }
}
