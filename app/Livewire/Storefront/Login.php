<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Login extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.login')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Sign In — Naati Basket',
                'description' => 'Sign in to your Naati Basket account and continue shopping fresh.',
                'bodyClass' => 'page-body page-body--auth page-login',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'auth-pages',
                ],
                'pageScript' => 'login',
                'robots' => 'noindex',
            ]);
    }
}
