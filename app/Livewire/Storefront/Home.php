<?php

namespace App\Livewire\Storefront;

use App\Models\Category;
use App\Services\CartService;
use App\Services\StorefrontCatalogueService;
use App\Services\WeeklyBasketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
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

    #[Url(as: 'page', except: 1)]
    public int $page = 1;

    public ?int $basketDetailId = null;

    public string $basketFlash = '';

    public string $basketFlashTone = 'info';

    public function setFilter(string $filter): void
    {
        $allowed = ['all', 'naati', 'under50', 'leafy'];

        if (str_starts_with($filter, 'category:')) {
            $this->selectMainCategory(substr($filter, strlen('category:')));

            return;
        }

        if ($filter === 'all') {
            $this->clearCatalogueFilters();

            return;
        }

        $this->filter = in_array($filter, $allowed, true) ? $filter : 'all';
    }

    public function selectMainCategory(string $slug): void
    {
        $slug = trim($slug);

        if ($slug === '') {
            return;
        }

        $main = Category::query()->active()->whereNull('parent_id')->where('slug', $slug)->first()
            ?? Category::query()->active()->where('slug', $slug)->first();

        if ($main === null) {
            return;
        }

        $isOpenForThis = $this->category === $main->slug
            || $this->categoryBelongsToParent($this->category, $main);

        if ($isOpenForThis) {
            $this->category = '';

            return;
        }

        $this->category = $main->slug;
    }

    public function selectSubCategory(string $parentSlug, string $childSlug): void
    {
        $parentSlug = trim($parentSlug);
        $childSlug = trim($childSlug);

        if ($parentSlug === '' || $childSlug === '') {
            return;
        }

        if ($this->category === $childSlug) {
            $this->category = $parentSlug;

            return;
        }

        $child = Category::query()->active()->where('slug', $childSlug)->first();

        if ($child === null) {
            return;
        }

        $this->category = $child->slug;
    }

    public function clearCatalogueFilters(): void
    {
        $this->filter = 'all';
        $this->category = '';
        $this->search = '';
    }

    public function clearCategoryFilter(): void
    {
        $this->category = '';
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

    public function openBasketDetail(int $basketId, WeeklyBasketService $weeklyBaskets): void
    {
        $payload = collect($weeklyBaskets->presentForStorefront())->firstWhere('id', $basketId);
        if ($payload === null) {
            $this->basketFlash = 'That weekly basket is no longer available.';
            $this->basketFlashTone = 'error';

            return;
        }

        $this->basketDetailId = $basketId;
        $this->basketFlash = '';
    }

    public function closeBasketDetail(): void
    {
        $this->basketDetailId = null;
    }

    public function addWeeklyBasket(int $basketId, WeeklyBasketService $weeklyBaskets, CartService $carts): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login'));

            return;
        }

        try {
            $weeklyBaskets->addToCart($user, $basketId, 1);
            $summary = $carts->summarizeForUser($user);
            $this->dispatch('cart-updated', count: $summary['total_quantity']);
            $this->basketDetailId = null;
            $this->basketFlash = 'Weekly basket added to your cart.';
            $this->basketFlashTone = 'success';
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Unable to add that basket.';
            $this->basketFlash = (string) $message;
            $this->basketFlashTone = 'error';
        }
    }

    public function render(StorefrontCatalogueService $catalogue, WeeklyBasketService $weeklyBaskets): View
    {
        $pageNumber = max(1, $this->page);
        $result = $catalogue->paginateProducts(
            filter: $this->filter,
            categorySlug: $this->category !== '' ? $this->category : null,
            search: $this->search,
            sort: $this->sort,
            inStockOnly: false,
            page: $pageNumber,
            perPage: 12,
        );
        $products = collect($result['data']);
        $pagination = $result['meta'];

        $categories = $catalogue->categoryCards();
        $initialOpenCategoryId = null;

        if ($this->category !== '') {
            foreach ($categories as $categoryCard) {
                if (($categoryCard['slug'] ?? '') === $this->category) {
                    $initialOpenCategoryId = $categoryCard['id'];
                    break;
                }

                foreach ($categoryCard['children'] ?? [] as $child) {
                    if (($child['slug'] ?? '') === $this->category) {
                        $initialOpenCategoryId = $categoryCard['id'];
                        break 2;
                    }
                }
            }
        }

        $allActive = $this->filter === 'all' && $this->category === '' && $this->search === '';
        $weeklyBasketCards = $weeklyBaskets->presentForStorefront();
        $basketQtyMap = Auth::check()
            ? collect($weeklyBaskets->presentCartLinesForUser(Auth::user()))
                ->mapWithKeys(fn (array $line): array => [(int) $line['weekly_basket_id'] => (int) $line['quantity']])
                ->all()
            : [];
        $basketDetail = null;
        if ($this->basketDetailId !== null) {
            $basketDetail = collect($weeklyBasketCards)->firstWhere('id', $this->basketDetailId);
            if ($basketDetail === null) {
                $this->basketDetailId = null;
            }
        }

        return view('storefrontend.pages.home', [
            'catalogueProducts' => $products,
            'catalogueCategories' => $categories,
            'initialOpenCategoryId' => $initialOpenCategoryId,
            'allFiltersCleared' => $allActive,
            'weeklyBaskets' => $weeklyBasketCards,
            'basketQtyMap' => $basketQtyMap,
            'basketDetail' => $basketDetail,
            'basketFlash' => $this->basketFlash,
            'basketFlashTone' => $this->basketFlashTone,
            'catalogueMeta' => [
                'filter' => $this->filter,
                'category' => $this->category,
                'search' => $this->search,
                'sort' => $this->sort,
                'count' => $pagination['total'],
                'pagination' => $pagination,
                'variantsSupported' => false,
            ],
            'pagination' => $pagination,
        ])->layout('storefrontend.layouts.app', [
            'title' => brand()->name().' — Farm-fresh vegetables in Bengaluru',
            'description' => 'Fresh, naati vegetables sourced from local farmers and delivered to your doorstep in Bengaluru.',
            'bodyClass' => '',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'shop-pages',
            ],
            'pageScript' => 'home',
            'robots' => null,
        ]);
    }

    private function categoryBelongsToParent(string $categorySlug, Category $parent): bool
    {
        if ($categorySlug === '') {
            return false;
        }

        $child = Category::query()->active()->where('slug', $categorySlug)->first();

        if ($child === null) {
            return false;
        }

        return in_array((int) $child->id, $parent->descendantIdsIncludingSelf(), true)
            && (int) $child->id !== (int) $parent->id;
    }
}
