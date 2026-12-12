<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Address extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.address')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Delivery Addresses — Naati Basket',
                'description' => 'Manage your Naati Basket delivery addresses.',
                'bodyClass' => 'page-body page-address',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'checkout-pages',
                ],
                'pageScript' => 'address',
                'robots' => 'noindex',
            ]);
    }
}
