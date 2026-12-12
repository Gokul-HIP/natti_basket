<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Home extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.home')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Naati Basket — Farm-fresh vegetables in Bengaluru',
                'description' => 'Fresh, naati vegetables sourced from local farmers and delivered to your doorstep in Bengaluru.',
                'bodyClass' => '',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                ],
                'pageScript' => 'home',
                'robots' => null,
            ]);
    }
}
