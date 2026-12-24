<?php

namespace App\Livewire\Storefront;

use App\Models\Product;
use App\Services\CartService;
use App\Services\StorefrontCatalogueService;
use App\Services\WishlistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Wishlist extends Component
{
    public string $filter = 'all';

    public string $sort = 'recent';

    public function mount(): void
    {
        if (! Auth::check()) {
            $this->redirect(route('login', ['redirect' => route('storefront.wishlist')]), navigate: false);
        }
    }

    public function remove(string $slug, WishlistService $wishlists): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login'), navigate: false);

            return;
        }

        $product = Product::query()->where('slug', $slug)->first();
        if ($product !== null) {
            $wishlists->remove($user, $product);
        }

        $slugs = $wishlists->savedSlugsForUser($user);
        $this->dispatch('wishlist-updated', count: count($slugs), slugs: $slugs, slug: $slug, saved: false);
    }

    public function render(WishlistService $wishlists, StorefrontCatalogueService $catalogue, CartService $carts): View
    {
        $user = Auth::user();
        $items = [];
        $cartQtyMap = $user !== null ? $carts->quantityMapForUser($user) : [];

        if ($user !== null) {
            $items = $wishlists->listForUser($user)
                ->map(function ($row) use ($catalogue): array {
                    $payload = $catalogue->toCardPayload($row->product);
                    $payload['addedAt'] = $row->created_at
                        ? ((int) $row->created_at->getTimestamp() * 1000)
                        : 0;
                    $payload['wishlistId'] = $row->id;

                    return $payload;
                })
                ->values()
                ->all();
        }

        $filtered = $this->filterAndSort($items);
        $wishlistSlugs = array_values(array_filter(array_column($items, 'slug')));

        return view('storefrontend.pages.wishlist', [
            'wishlistItems' => $filtered,
            'wishlistCount' => count($items),
            'cartQtyMap' => $cartQtyMap,
            'catalogueProducts' => $filtered,
            'catalogueProduct' => null,
            'catalogueNotFound' => false,
            'catalogueCategories' => [],
            'catalogueMeta' => [
                'filter' => $this->filter,
                'sort' => $this->sort,
                'count' => count($items),
                'authenticated' => $user !== null,
            ],
            'wishlistSlugs' => $wishlistSlugs,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'My Wishlist — '.brand()->name(),
            'description' => 'Your saved farm-fresh favourites from '.brand()->name().'.',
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

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function filterAndSort(array $items): array
    {
        $filtered = array_values(array_filter($items, function (array $item): bool {
            if ($this->filter === 'in_stock') {
                return true;
            }
            if ($this->filter === 'out_of_stock') {
                return false;
            }

            return true;
        }));

        usort($filtered, function (array $a, array $b): int {
            return match ($this->sort) {
                'price_asc' => ($a['price'] <=> $b['price']) ?: strcmp((string) $a['name'], (string) $b['name']),
                'price_desc' => ($b['price'] <=> $a['price']) ?: strcmp((string) $a['name'], (string) $b['name']),
                'name' => strcmp((string) $a['name'], (string) $b['name']),
                default => ($b['addedAt'] <=> $a['addedAt']) ?: strcmp((string) $a['name'], (string) $b['name']),
            };
        });

        return $filtered;
    }
}
