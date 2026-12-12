<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Register extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.register')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Create Your Account — Naati Basket',
                'description' => 'Join Naati Basket and enjoy fresh vegetables harvested at dawn, delivered straight to your kitchen.',
                'bodyClass' => 'page-body page-body--auth page-register',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'auth-pages',
                ],
                'pageScript' => 'register',
                'robots' => 'noindex',
            ]);
    }
}
