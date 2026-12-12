<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Product extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.product')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Product — Naati Basket',
                'description' => 'Farm-fresh produce from Naati Basket.',
                'bodyClass' => 'page-body page-product',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'shop-pages',
                ],
                'pageScript' => 'product',
                'robots' => null,
            ]);
    }
}
