<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Wallet extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.wallet')
            ->layout('storefrontend.layouts.app', [
                'title' => 'My Wallet — '.brand()->name(),
                'description' => 'View your '.brand()->name().' wallet balance and history.',
                'bodyClass' => 'page-body page-wallet',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'account-hub',
                ],
                'pageScript' => 'wallet',
                'robots' => 'noindex',
            ]);
    }
}
