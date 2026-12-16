<?php

namespace App\Livewire\Storefront;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class NotFound extends Component
{
    public function render(): View
    {
        return view('storefrontend.pages.404')
            ->layout('storefrontend.layouts.app', [
                'title' => 'Page not found — '.brand()->name(),
                'description' => 'The page you\'re looking for doesn\'t exist or has been moved.',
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
