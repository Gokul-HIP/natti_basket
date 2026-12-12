<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Cart extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.cart')
            ->layout('storefrontend.layouts.app', [
                'title' => 'My Basket — Naati Basket',
                'description' => 'Review your farm-fresh basket and unlock free gifts.',
                'bodyClass' => 'page-body page-cart',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'shop-pages',
                ],
                'pageScript' => 'cart',
                'robots' => null,
            ]);
    }
}
