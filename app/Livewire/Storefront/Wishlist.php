<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Wishlist extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.wishlist')
            ->layout('storefrontend.layouts.app', [
                'title' => 'My Wishlist — Naati Basket',
                'description' => 'Your saved farm-fresh favourites from Naati Basket.',
                'bodyClass' => 'page-body page-wishlist',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'account-pages',
                ],
                'pageScript' => 'wishlist',
                'robots' => 'noindex',
            ]);
    }
}
