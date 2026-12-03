<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function generateNextSku(): string
    {
        $nextId = ((int) Product::query()->max('id')) + 1;

        do {
            $candidate = 'NB-PRD-'.str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            $nextId++;
        } while (Product::query()->where('sku', $candidate)->exists());

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{path: string, mime: string, size: int, original_name: string, is_primary: bool}>  $imageSpecs
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $data, array $imageSpecs = []): Product
    {
        Gate::forUser($actor)->authorize('create', Product::class);

        if (count($imageSpecs) > CatalogueMediaService::MAX_PRODUCT_IMAGES) {
            throw ValidationException::withMessages(['images' => 'Maximum '.CatalogueMediaService::MAX_PRODUCT_IMAGES.' images allowed per product.']);
        }

        $sku = strtoupper(trim((string) ($data['sku'] ?: $this->generateNextSku())));
        $name = trim((string) $data['name']);
        $slug = $this->uniqueSlug(Str::slug((string) (($data['slug'] ?? '') ?: $name)));
        $categoryId = (int) ($data['category_id'] ?? 0);
        $sellingPaise = (int) $data['selling_price_paise'];
        $actualPaise = (int) $data['actual_price_paise'];

        $this->validatePricingAndUnit($sellingPaise, $actualPaise, (float) $data['unit_quantity']);

        $product = DB::transaction(function () use ($actor, $data, $sku, $name, $slug, $categoryId, $sellingPaise, $actualPaise, $imageSpecs): Product {
            if (Product::query()->where('sku', $sku)->exists()) {
                throw ValidationException::withMessages(['sku' => 'This SKU is already assigned to another product.']);
            }

            $category = Category::query()->lockForUpdate()->find($categoryId);
            if ($category === null || ! $category->is_active) {
                throw ValidationException::withMessages(['category_id' => 'Please select an active category.']);
            }

            $product = Product::create([
                'category_id' => $categoryId,
                'sku' => $sku,
                'name' => $name,
                'name_kn' => trim((string) ($data['name_kn'] ?? '')) ?: null,
                'slug' => $slug,
                'short_description' => trim((string) ($data['short_description'] ?? '')) ?: null,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'unit_quantity' => (float) $data['unit_quantity'],
                'unit_of_measure' => $data['unit_of_measure'],
                'selling_price_paise' => $sellingPaise,
                'actual_price_paise' => $actualPaise,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($imageSpecs !== []) {
                $primaryIndex = 0;
                foreach ($imageSpecs as $idx => $spec) {
                    if (! empty($spec['is_primary'])) {
                        $primaryIndex = $idx;
                        break;
                    }
                }

                foreach ($imageSpecs as $idx => $spec) {
                    ProductImage::create([
                        'product_id' => $product->id,
                        'disk' => CatalogueMediaService::DISK,
                        'path' => $spec['path'],
                        'original_name' => $spec['original_name'],
                        'mime_type' => $spec['mime'],
                        'size_bytes' => $spec['size'],
                        'is_primary' => $idx === $primaryIndex,
                        'display_order' => $idx + 1,
                    ]);
                }
            }

            return $product->load(['category', 'images', 'primaryImage']);
        });

        $this->auditLogger->log(
            action: 'product.created',
            subject: $product,
            targetLabel: "{$product->sku} — {$product->name}",
            newState: ['category_id' => $product->category_id, 'selling_price_paise' => $product->selling_price_paise, 'is_active' => $product->is_active],
        );

        return $product;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $keepExistingImageIds
     * @param  list<array{path: string, mime: string, size: int, original_name: string}>  $newImageSpecs
     *
     * @throws ValidationException
     */
    public function update(
        User $actor,
        Product $product,
        array $data,
        array $keepExistingImageIds = [],
        array $newImageSpecs = [],
        string $primaryImageKey = '',
    ): Product {
        Gate::forUser($actor)->authorize('update', $product);

        if (count($keepExistingImageIds) + count($newImageSpecs) > CatalogueMediaService::MAX_PRODUCT_IMAGES) {
            throw ValidationException::withMessages(['images' => 'Maximum '.CatalogueMediaService::MAX_PRODUCT_IMAGES.' images allowed per product.']);
        }

        $sku = strtoupper(trim((string) $data['sku']));
        $name = trim((string) $data['name']);
        $categoryId = (int) ($data['category_id'] ?? 0);
        $sellingPaise = (int) $data['selling_price_paise'];
        $actualPaise = (int) $data['actual_price_paise'];

        $this->validatePricingAndUnit($sellingPaise, $actualPaise, (float) $data['unit_quantity']);

        $previous = [
            'category_id' => $product->category_id,
            'sku' => $product->sku,
            'selling_price_paise' => $product->selling_price_paise,
            'actual_price_paise' => $product->actual_price_paise,
            'is_active' => $product->is_active,
        ];

        $updated = DB::transaction(function () use (
            $actor,
            $product,
            $data,
            $sku,
            $name,
            $categoryId,
            $sellingPaise,
            $actualPaise,
            $keepExistingImageIds,
            $newImageSpecs,
            $primaryImageKey,
        ): Product {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);

            if (Product::query()->where('sku', $sku)->whereKeyNot($locked->id)->exists()) {
                throw ValidationException::withMessages(['sku' => 'This SKU is already assigned to another product.']);
            }

            $category = Category::query()->lockForUpdate()->find($categoryId);
            if ($category === null) {
                throw ValidationException::withMessages(['category_id' => 'Selected category does not exist.']);
            }

            $categoryChanged = $locked->category_id !== $categoryId;
            $nextActive = (bool) ($data['is_active'] ?? $locked->is_active);
            if (($categoryChanged || $nextActive) && ! $category->is_active) {
                throw ValidationException::withMessages(['category_id' => 'Please select an active category.']);
            }

            $locked->update([
                'category_id' => $categoryId,
                'sku' => $sku,
                'name' => $name,
                'name_kn' => trim((string) ($data['name_kn'] ?? '')) ?: null,
                'short_description' => trim((string) ($data['short_description'] ?? '')) ?: null,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'unit_quantity' => (float) $data['unit_quantity'],
                'unit_of_measure' => $data['unit_of_measure'],
                'selling_price_paise' => $sellingPaise,
                'actual_price_paise' => $actualPaise,
                'is_active' => $nextActive,
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'updated_by' => $actor->id,
            ]);

            // Remove deleted existing images
            ProductImage::query()
                ->where('product_id', $locked->id)
                ->when(
                    $keepExistingImageIds !== [],
                    static fn ($q) => $q->whereNotIn('id', $keepExistingImageIds),
                )
                ->delete();

            // Clear all primary flags first to respect product_images_single_primary_unique
            ProductImage::query()
                ->where('product_id', $locked->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            $remainingExisting = ProductImage::query()
                ->where('product_id', $locked->id)
                ->orderBy('display_order')
                ->orderBy('id')
                ->get();

            $createdImages = [];
            $order = 1;
            foreach ($remainingExisting as $img) {
                $img->update(['display_order' => $order++]);
            }

            foreach ($newImageSpecs as $idx => $spec) {
                $createdImages[$idx] = ProductImage::create([
                    'product_id' => $locked->id,
                    'disk' => CatalogueMediaService::DISK,
                    'path' => $spec['path'],
                    'original_name' => $spec['original_name'],
                    'mime_type' => $spec['mime'],
                    'size_bytes' => $spec['size'],
                    'is_primary' => false,
                    'display_order' => $order++,
                ]);
            }

            // Enforce exactly one primary image if any images remain
            $primaryModel = null;
            if (str_starts_with($primaryImageKey, 'existing:')) {
                $targetId = (int) substr($primaryImageKey, 9);
                $primaryModel = $remainingExisting->firstWhere('id', $targetId);
            } elseif (str_starts_with($primaryImageKey, 'staged:')) {
                $targetIdx = (int) substr($primaryImageKey, 7);
                $primaryModel = $createdImages[$targetIdx] ?? null;
            }

            if ($primaryModel === null) {
                $primaryModel = $remainingExisting->first() ?? ($createdImages[0] ?? null);
            }

            if ($primaryModel !== null) {
                $primaryModel->update(['is_primary' => true]);
            }

            return $locked->fresh(['category', 'images', 'primaryImage']);
        });

        $this->auditLogger->log(
            action: 'product.updated',
            subject: $updated,
            targetLabel: "{$updated->sku} — {$updated->name}",
            previousState: $previous,
            newState: ['category_id' => $updated->category_id, 'sku' => $updated->sku, 'selling_price_paise' => $updated->selling_price_paise, 'is_active' => $updated->is_active],
        );

        return $updated;
    }

    /**
     * @throws ValidationException
     */
    public function toggleLive(User $actor, Product $product): Product
    {
        Gate::forUser($actor)->authorize('toggleStatus', $product);

        $updated = DB::transaction(function () use ($actor, $product): Product {
            $locked = Product::query()->with('category')->lockForUpdate()->findOrFail($product->id);
            $nextActive = ! $locked->is_active;

            if ($nextActive && ($locked->category === null || ! $locked->category->is_active)) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot activate product while its assigned category is inactive.',
                ]);
            }

            $locked->update([
                'is_active' => $nextActive,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh(['category', 'images', 'primaryImage']);
        });

        $this->auditLogger->log(
            action: $updated->is_active ? 'product.activated' : 'product.deactivated',
            subject: $updated,
            targetLabel: "{$updated->sku} — {$updated->name}",
            previousState: ['is_active' => ! $updated->is_active],
            newState: ['is_active' => $updated->is_active],
        );

        return $updated;
    }

    /**
     * @return list<string>
     */
    public function allReferencedImagePaths(): array
    {
        return ProductImage::query()
            ->pluck('path')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @throws ValidationException
     */
    private function validatePricingAndUnit(int $sellingPaise, int $actualPaise, float $unitQuantity): void
    {
        if ($unitQuantity <= 0) {
            throw ValidationException::withMessages(['unit_quantity' => 'Pack quantity must be greater than zero.']);
        }

        if ($sellingPaise < 0 || $actualPaise < 0) {
            throw ValidationException::withMessages(['selling_price_rupees' => 'Prices cannot be negative.']);
        }

        if ($sellingPaise > $actualPaise) {
            throw ValidationException::withMessages(['selling_price_rupees' => 'Selling price cannot exceed Actual Price (MRP).']);
        }
    }

    private function uniqueSlug(string $baseSlug): string
    {
        $slug = $baseSlug !== '' ? $baseSlug : 'product';
        $candidate = $slug;
        $counter = 2;

        while (Product::query()->where('slug', $candidate)->exists()) {
            $candidate = "{$slug}-{$counter}";
            $counter++;
        }

        return $candidate;
    }
}
