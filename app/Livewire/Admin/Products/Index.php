<?php

namespace App\Livewire\Admin\Products;

use App\Models\Product;
use App\Services\CatalogueMediaService;
use App\Services\CategoryService;
use App\Services\ProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = '';

    public string $statusFilter = 'all';

    public string $sortBy = 'latest';

    public int $perPage = 10;

    public function mount(): void
    {
        Gate::authorize('viewAny', Product::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSortBy(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->categoryFilter = '';
        $this->statusFilter = 'all';
        $this->sortBy = 'latest';
        $this->resetPage();
    }

    public function toggleLive(int $productId, ProductService $service): void
    {
        $product = Product::query()->findOrFail($productId);

        try {
            $updated = $service->toggleLive(auth()->user(), $product);
            $label = $updated->is_active ? 'Live on storefront' : 'Marked inactive';
            $this->dispatch('naati-toast', type: $updated->is_active ? 'success' : 'warning', title: 'Status Updated', message: "{$updated->name}: {$label}.");
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Toggle Blocked', message: collect($e->errors())->flatten()->first() ?? 'Cannot update status.');
        }
    }

    public function exportCsv(): StreamedResponse
    {
        Gate::authorize('viewAny', Product::class);

        $products = $this->filteredQuery()->get();
        $filename = 'naatibasket-products-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($products): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['SKU', 'Product Name (EN)', 'Product Name (KN)', 'Category', 'Quantity', 'Unit', 'Selling Price (INR)', 'Actual Price (INR)', 'Live', 'Featured']);

            foreach ($products as $p) {
                fputcsv($handle, [
                    $p->sku,
                    $p->name,
                    $p->name_kn ?? '',
                    $p->category?->name ?? 'Uncategorized',
                    $p->unit_quantity,
                    $p->unit_of_measure?->value ?? '',
                    number_format($p->selling_price_paise / 100, 2, '.', ''),
                    number_format($p->actual_price_paise / 100, 2, '.', ''),
                    $p->is_active ? 'Active' : 'Inactive',
                    $p->is_featured ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(CatalogueMediaService $media, CategoryService $categoryService): View
    {
        $total = Product::query()->count();
        $activeCount = Product::query()->where('is_active', true)->count();
        $inactiveCount = $total - $activeCount;
        $featuredCount = Product::query()->where('is_featured', true)->count();
        $activePercent = $total > 0 ? round(($activeCount / $total) * 100, 1) : 0;

        $products = $this->filteredQuery($categoryService)->paginate($this->perPage);

        $categoryOptions = $categoryService->activeHierarchyOptions();

        return view('livewire.admin.products.index', [
            'products' => $products,
            'categoryOptions' => $categoryOptions,
            'stats' => [
                'total' => $total,
                'active' => $activeCount,
                'inactive' => $inactiveCount,
                'featured' => $featuredCount,
                'active_percent' => $activePercent,
            ],
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => 'Product Catalogue',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Products'],
            ],
        ]);
    }

    private function filteredQuery(?CategoryService $categoryService = null): Builder
    {
        $categoryService ??= app(CategoryService::class);
        $matchingCategoryIds = $this->categoryFilter !== ''
            ? $categoryService->descendantIdsInclusive((int) $this->categoryFilter, activeOnly: true)
            : [];

        $query = Product::query()
            ->with(['category:id,name', 'primaryImage'])
            ->when($this->statusFilter === 'active', static fn (Builder $q): Builder => $q->where('products.is_active', true))
            ->when($this->statusFilter === 'inactive', static fn (Builder $q): Builder => $q->where('products.is_active', false))
            ->when($this->statusFilter === 'featured', static fn (Builder $q): Builder => $q->where('products.is_featured', true))
            ->when($this->categoryFilter !== '', static fn (Builder $q): Builder => $q->whereIn('products.category_id', $matchingCategoryIds))
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(static function (Builder $sub) use ($term): void {
                    $sub->where('products.name', 'like', $term)
                        ->orWhere('products.name_kn', 'like', $term)
                        ->orWhere('products.sku', 'like', $term);
                });
            });

        return match ($this->sortBy) {
            'name_asc' => $query->orderBy('products.name'),
            'category_asc' => $query->leftJoin('categories', 'products.category_id', '=', 'categories.id')
                ->select('products.*')
                ->orderBy('categories.name')
                ->orderBy('products.name'),
            'price_asc' => $query->orderBy('products.selling_price_paise'),
            'price_desc' => $query->orderByDesc('products.selling_price_paise'),
            default => $query->orderByDesc('products.id'),
        };
    }
}
