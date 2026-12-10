<?php

namespace App\Livewire\Admin\Products;

use App\Models\Product;
use App\Services\CatalogueMediaService;
use App\Services\ProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Show extends Component
{
    public Product $product;

    public ?string $selectedImagePath = null;

    public function mount(Product $product): void
    {
        Gate::authorize('view', $product);

        $this->product = $product->load(['category', 'images', 'primaryImage']);
        $this->selectedImagePath = $this->product->primaryImage?->path ?? $this->product->images->first()?->path;
    }

    public function selectImage(string $path): void
    {
        $this->selectedImagePath = $path;
    }

    public function toggleLive(ProductService $service): void
    {
        try {
            $this->product = $service->toggleLive(auth()->user(), $this->product);
            $label = $this->product->is_active ? 'Live on storefront' : 'Marked inactive';
            $this->dispatch('naati-toast', type: $this->product->is_active ? 'success' : 'warning', title: 'Status Updated', message: "{$this->product->name}: {$label}.");
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Toggle Blocked', message: collect($e->errors())->flatten()->first() ?? 'Cannot update status.');
        }
    }

    public function render(CatalogueMediaService $media): View
    {
        $product = $this->product->fresh([
            'category',
            'images',
            'primaryImage',
            'highlights',
            'nutritionFacts',
            'currentVerification.agronomist',
            'recipes',
        ]);

        if ($this->selectedImagePath === null && $product->primaryImage !== null) {
            $this->selectedImagePath = $product->primaryImage->path;
        }

        return view('livewire.admin.products.show', [
            'product' => $product,
            'images' => $product->images,
            'discountPercent' => $product->discountPercentage(),
            'media' => $media,
        ])->layout('layouts.admin', [
            'title' => $product->name,
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Products', 'url' => route('admin.products.index')],
                ['label' => $product->sku],
            ],
        ]);
    }
}
