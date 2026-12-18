<?php

namespace App\Livewire\Storefront;

use App\Models\Product as ProductModel;
use App\Services\StorefrontCatalogueService;
use App\Services\StorefrontRecommendationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Product extends Component
{
    public ?array $catalogueProduct = null;

    public bool $notFound = false;

    #[Locked]
    public ?int $productId = null;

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

        $this->productId = $product->id;
        $payload = $catalogue->toDetailPayload($product);
        $payload['agronomist'] = $catalogue->agronomistPayload($product);
        $this->catalogueProduct = $payload;
    }

    public function render(StorefrontRecommendationService $recommendations): View
    {
        $title = $this->catalogueProduct['name'] ?? 'Product';
        $description = $this->catalogueProduct['blurb']
            ?? 'Farm-fresh produce from '.brand()->name().'.';

        $related = [];
        if ($this->productId !== null) {
            $product = ProductModel::query()->publishable()->find($this->productId);
            if ($product !== null) {
                $related = $recommendations->relatedFor($product, Auth::user());
            }
        }

        return view('storefrontend.pages.product', [
            'catalogueProduct' => $this->catalogueProduct,
            'catalogueRelated' => $related,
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
