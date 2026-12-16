<?php

namespace App\Livewire\Storefront;

use App\Services\StorefrontCatalogueService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Product extends Component
{
    public ?array $catalogueProduct = null;

    public bool $notFound = false;

    public function mount(StorefrontCatalogueService $catalogue): void
    {
        $identifier = trim((string) request()->query('id', request()->query('slug', '')));

        if ($identifier === '') {
            $this->notFound = true;

            return;
        }

        $product = $catalogue->findPublishable($identifier);

        if ($product === null) {
            $this->notFound = true;

            return;
        }

        $this->catalogueProduct = $catalogue->toDetailPayload($product);
    }

    public function render(): View
    {
        $title = $this->catalogueProduct['name'] ?? 'Product';
        $description = $this->catalogueProduct['blurb']
            ?? 'Farm-fresh produce from '.brand()->name().'.';

        return view('storefrontend.pages.product', [
            'catalogueProduct' => $this->catalogueProduct,
            'catalogueNotFound' => $this->notFound,
        ])->layout('storefrontend.layouts.app', [
            'title' => $this->notFound
                ? 'Product not found — '.brand()->name()
                : $title.' — '.brand()->name(),
            'description' => $description,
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
            'robots' => $this->notFound ? 'noindex' : null,
        ]);
    }
}
