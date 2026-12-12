<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Checkout extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.checkout')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Checkout — Naati Basket',
                'description' => 'Complete your farm-fresh vegetable basket order with Naati Basket.',
                'bodyClass' => 'page-body page-checkout',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'checkout-pages',
                ],
                'pageScript' => 'checkout',
                'robots' => 'noindex',
            ]);
    }
}
