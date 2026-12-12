<?php

namespace App\Livewire\Storefront;

use App\Services\StorefrontCatalogueService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Home extends Component
{
    #[Url(as: 'filter', except: 'all')]
    public string $filter = 'all';

    #[Url(as: 'category', except: '')]
    public string $category = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'sort', except: 'featured')]
    public string $sort = 'featured';

    public function setFilter(string $filter): void
    {
        $allowed = ['all', 'naati', 'under50', 'leafy'];

        if (str_starts_with($filter, 'category:')) {
            $this->filter = $filter;
            $this->category = substr($filter, strlen('category:'));

            return;
        }

        $this->filter = in_array($filter, $allowed, true) ? $filter : 'all';

        if ($this->filter !== 'all') {
            $this->category = '';
        }
    }

    public function updatedSearch(string $value): void
    {
        $this->search = mb_substr(trim($value), 0, 80);
    }

    public function updatedSort(string $value): void
    {
        $this->sort = in_array($value, StorefrontCatalogueService::ALLOWED_SORTS, true)
            ? $value
            : 'featured';
    }

    public function render(StorefrontCatalogueService $catalogue): View
    {
        $products = $catalogue->listProducts(
            filter: $this->filter,
            categorySlug: $this->category !== '' ? $this->category : null,
            search: $this->search,
            sort: $this->sort,
        );

        $categories = $catalogue->categoryCards();

        return view('storefrontend.pages.home', [
            'catalogueProducts' => $products,
            'catalogueCategories' => $categories,
            'catalogueMeta' => [
                'filter' => $this->filter,
                'category' => $this->category,
                'search' => $this->search,
                'sort' => $this->sort,
                'count' => $products->count(),
                'variantsSupported' => false,
            ],
        ])->layout('storefrontend.layouts.app', [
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
