<?php

namespace App\Livewire\Admin\Categories;

use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogueMediaService;
use App\Services\CategoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $hierarchyFilter = 'all';

    public bool $reorderMode = false;

    // Form Modal State
    public ?int $editingCategoryId = null;

    public string $name = '';

    public string $name_kn = '';

    public string $slug = '';

    public string $parent_id = '';

    public string $description = '';

    public int $display_order = 1;

    public bool $is_featured = false;

    public bool $is_active = true;

    public mixed $imageUpload = null;

    public ?string $existingImagePath = null;

    public bool $removeExistingImage = false;

    // Details Modal State
    public ?Category $viewingCategory = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Category::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedHierarchyFilter(): void
    {
        $this->resetPage();
    }

    public function updatedName(string $value): void
    {
        if (! $this->editingCategoryId && trim($this->slug) === '') {
            $this->slug = Str::slug($value);
        }
    }

    public function toggleReorderMode(): void
    {
        Gate::authorize('reorder', Category::class);
        $this->reorderMode = ! $this->reorderMode;
    }

    public function moveOrder(int $categoryId, string $direction, CategoryService $service): void
    {
        $service->moveOrder(auth()->user(), $categoryId, $direction);
        $this->dispatch('naati-toast', type: 'success', title: 'Sequence Updated', message: 'Category display priority updated.');
    }

    public function openCreateModal(): void
    {
        Gate::authorize('create', Category::class);

        $this->resetForm();
        $this->display_order = Category::query()->count() + 1;
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'category-form-modal');
    }

    public function openEditModal(int $categoryId): void
    {
        $category = Category::query()->findOrFail($categoryId);
        Gate::authorize('update', $category);

        $this->resetValidation();
        $this->editingCategoryId = $category->id;
        $this->name = $category->name;
        $this->name_kn = (string) ($category->name_kn ?? '');
        $this->slug = $category->slug;
        $this->parent_id = $category->parent_id !== null ? (string) $category->parent_id : '';
        $this->description = (string) ($category->description ?? '');
        $this->display_order = $category->display_order;
        $this->is_featured = $category->is_featured;
        $this->is_active = $category->is_active;
        $this->existingImagePath = $category->image_path;
        $this->removeExistingImage = false;
        $this->imageUpload = null;

        $this->dispatch('open-modal', name: 'category-form-modal');
    }

    public function openViewModal(int $categoryId): void
    {
        $category = Category::query()->with('parent:id,name')->withCount('products')->findOrFail($categoryId);
        Gate::authorize('view', $category);

        $this->viewingCategory = $category;
        $this->dispatch('open-modal', name: 'category-view-modal');
    }

    public function clearUploadedImage(): void
    {
        $this->imageUpload = null;
        $this->resetErrorBag('imageUpload');
    }

    public function markRemoveExistingImage(): void
    {
        $this->removeExistingImage = true;
        $this->existingImagePath = null;
        $this->imageUpload = null;
    }

    public function save(CategoryService $service, CatalogueMediaService $media): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_kn' => ['nullable', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:140'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'display_order' => ['integer', 'min:1', 'max:99999'],
            'is_featured' => ['boolean'],
            'is_active' => ['boolean'],
            'imageUpload' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.CatalogueMediaService::MAX_FILE_SIZE_KB],
        ]);

        $editingCategory = $this->editingCategoryId ? Category::query()->findOrFail($this->editingCategoryId) : null;
        $previousPath = $editingCategory?->image_path;
        $nextImagePath = $this->removeExistingImage ? null : $previousPath;
        $newlyStoredPath = null;

        try {
            if ($this->imageUpload !== null) {
                $stored = $media->storeImage($this->imageUpload, CatalogueMediaService::DIRECTORY_CATEGORIES, 'imageUpload');
                $newlyStoredPath = $stored['path'];
                $nextImagePath = $newlyStoredPath;
            }

            $payload = [
                'name' => $this->name,
                'name_kn' => $this->name_kn,
                'slug' => $this->slug ?: Str::slug($this->name),
                'parent_id' => $this->parent_id !== '' ? (int) $this->parent_id : null,
                'description' => $this->description,
                'image_path' => $nextImagePath,
                'display_order' => $this->display_order,
                'is_featured' => $this->is_featured,
                'is_active' => $this->is_active,
            ];

            if ($editingCategory) {
                $service->update(auth()->user(), $editingCategory, $payload);
                $message = 'Category updated successfully.';
            } else {
                $service->create(auth()->user(), $payload);
                $message = 'Category created successfully.';
            }
        } catch (ValidationException $e) {
            if ($newlyStoredPath !== null) {
                $media->deleteIfUnreferenced($newlyStoredPath, $service->allReferencedImagePaths());
            }
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        if ($previousPath && $previousPath !== $nextImagePath) {
            $media->deleteIfUnreferenced($previousPath, $service->allReferencedImagePaths());
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'category-form-modal');
        $this->dispatch('naati-toast', type: 'success', title: 'Category Management', message: $message);
    }

    public function toggleStatus(int $categoryId, CategoryService $service): void
    {
        $category = Category::query()->findOrFail($categoryId);

        try {
            $updated = $service->toggleStatus(auth()->user(), $category);
            $stateLabel = $updated->is_active ? 'activated' : 'deactivated';
            $this->dispatch('naati-toast', type: $updated->is_active ? 'success' : 'warning', title: 'Visibility Updated', message: "{$updated->name} {$stateLabel}.");
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Deactivation Blocked', message: collect($e->errors())->flatten()->first() ?? 'Cannot update category status.');
        }
    }

    public function deleteCategory(int $categoryId, CategoryService $service, CatalogueMediaService $media): void
    {
        $category = Category::query()->findOrFail($categoryId);

        try {
            $service->delete(auth()->user(), $category, $media);
            $this->dispatch('naati-toast', type: 'success', title: 'Category Deleted', message: "{$category->name} deleted.");
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Deletion Blocked', message: collect($e->errors())->flatten()->first() ?? 'Cannot delete category.');
        }
    }

    public function render(CatalogueMediaService $media): View
    {
        $totalCategories = Category::query()->count();
        $activeCount = Category::query()->where('is_active', true)->count();
        $inactiveCount = $totalCategories - $activeCount;
        $featuredCount = Category::query()->where('is_featured', true)->count();
        $assignedProductsCount = Product::query()->count();
        $rootCount = Category::query()->whereNull('parent_id')->count();
        $avgPerNode = $totalCategories > 0 ? round($assignedProductsCount / $totalCategories, 1) : 0;

        $categories = Category::query()
            ->with('parent:id,name')
            ->withCount(['products', 'children'])
            ->when($this->statusFilter === 'active', static fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', static fn ($q) => $q->where('is_active', false))
            ->when($this->hierarchyFilter === 'root', static fn ($q) => $q->whereNull('parent_id'))
            ->when($this->hierarchyFilter === 'sub', static fn ($q) => $q->whereNotNull('parent_id'))
            ->when(trim($this->search) !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(static function ($sub) use ($term): void {
                    $sub->where('name', 'like', $term)
                        ->orWhere('name_kn', 'like', $term)
                        ->orWhere('slug', 'like', $term);
                });
            })
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate(10);

        $parentOptions = [];
        foreach (Category::query()->orderBy('display_order')->orderBy('name')->get() as $cat) {
            if ($this->editingCategoryId !== null && $cat->id === $this->editingCategoryId) {
                continue;
            }
            $prefix = str_repeat('— ', $cat->depth);
            $parentOptions[(string) $cat->id] = $prefix.$cat->name;
        }

        return view('livewire.admin.categories.index', [
            'categories' => $categories,
            'parentOptions' => $parentOptions,
            'stats' => [
                'total' => $totalCategories,
                'active' => $activeCount,
                'inactive' => $inactiveCount,
                'featured' => $featuredCount,
                'assigned_products' => $assignedProductsCount,
                'avg_per_node' => $avgPerNode,
                'root_count' => $rootCount,
            ],
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => 'Category Management',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Categories'],
            ],
        ]);
    }

    private function resetForm(): void
    {
        $this->editingCategoryId = null;
        $this->name = '';
        $this->name_kn = '';
        $this->slug = '';
        $this->parent_id = '';
        $this->description = '';
        $this->display_order = 1;
        $this->is_featured = false;
        $this->is_active = true;
        $this->imageUpload = null;
        $this->existingImagePath = null;
        $this->removeExistingImage = false;
    }
}
