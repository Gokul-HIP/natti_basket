<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Profile extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.profile')
            ->layout('storefrontend.layouts.app', [
                'title' => 'My Profile — Naati Basket',
                'description' => 'Manage your Naati Basket profile and preferences.',
                'bodyClass' => 'page-body page-profile',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'account-hub',
                ],
                'pageScript' => 'profile',
                'robots' => 'noindex',
            ]);
    }
}
