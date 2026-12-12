<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Orders extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.orders')
            ->layout('storefrontend.layouts.app', [
                'title' => 'My Orders — Naati Basket',
                'description' => 'Track and manage your recent farm-to-kitchen harvest orders.',
                'bodyClass' => 'page-body page-orders',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'account-hub',
                ],
                'pageScript' => 'orders',
                'robots' => 'noindex',
            ]);
    }
}
