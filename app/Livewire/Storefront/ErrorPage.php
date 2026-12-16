<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class ErrorPage extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.error')
            ->layout('storefrontend.layouts.app', [
                'title' => 'This page didn\'t load — '.brand()->name(),
                'description' => 'Something went wrong on our end. You can try refreshing or head back home.',
                'bodyClass' => 'page-body',
                'styles' => [
                    0 => 'tokens',
                    1 => 'base',
                    2 => 'layout',
                    3 => 'components',
                    4 => 'pages',
                ],
                'pageScript' => null,
                'robots' => 'noindex',
            ]);
    }
}
