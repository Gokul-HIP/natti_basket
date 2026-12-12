<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class OrderConfirmation extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.order-confirmation')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Order Confirmation — Naati Basket',
                'description' => 'Your Naati Basket order confirmation.',
                'bodyClass' => 'page-body page-confirmation',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                    5 => 'checkout-pages',
                ],
                'pageScript' => 'confirmation',
                'robots' => 'noindex',
            ]);
    }
}
