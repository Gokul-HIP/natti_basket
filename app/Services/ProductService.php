<?php

namespace App\Services;

use App\Enums\NutritionServingBasis;
use App\Enums\NutritionType;
use App\Enums\ProductCashbackType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductHighlight;
use App\Models\ProductImage;
use App\Models\ProductNutritionFact;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ProductPackageService $packageService,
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

    public bool $lastNutritionAutoRevoked = false;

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
        $cashback = $this->normalizeCashback($data, $sellingPaise, null);

        $hasHighlightsKey = array_key_exists('highlights', $data);
        $hasNutritionKey = array_key_exists('nutrition_facts', $data)
            || array_key_exists('nutrition_serving_basis', $data)
            || array_key_exists('nutrition_source_note', $data)
            || array_key_exists('nutrition_approved', $data);

        if ($hasHighlightsKey && ! $actor->can('products.manage-highlights')) {
            throw new AuthorizationException('You do not have permission to manage product highlights.');
        }

        if ($hasNutritionKey && ! $actor->can('products.manage-nutrition')) {
            throw new AuthorizationException('You do not have permission to manage product nutrition information.');
        }

        $servingBasis = trim((string) ($data['nutrition_serving_basis'] ?? '')) ?: null;
        if ($servingBasis !== null && NutritionServingBasis::tryFrom($servingBasis) === null) {
            throw ValidationException::withMessages(['nutrition_serving_basis' => 'Invalid serving basis selected.']);
        }

        $highlights = $this->validateAndNormalizeHighlights($data['highlights'] ?? []);
        $nutritionFacts = $this->validateAndNormalizeNutritionFacts($data['nutrition_facts'] ?? []);
        $nutritionApproved = (bool) ($data['nutrition_approved'] ?? false);

        $product = DB::transaction(function () use ($actor, $data, $sku, $name, $slug, $categoryId, $sellingPaise, $actualPaise, $cashback, $imageSpecs, $servingBasis, $highlights, $nutritionFacts, $nutritionApproved): Product {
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
                'shelf_life' => array_key_exists('shelf_life', $data)
                    ? (trim((string) ($data['shelf_life'] ?? '')) ?: null)
                    : null,
                'unit_quantity' => (float) $data['unit_quantity'],
                'unit_of_measure' => $data['unit_of_measure'],
                'selling_price_paise' => $sellingPaise,
                'actual_price_paise' => $actualPaise,
                'cashback_type' => $cashback['type'],
                'cashback_value' => $cashback['value'],
                'is_active' => (bool) ($data['is_active'] ?? true),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'nutrition_serving_basis' => $servingBasis,
                'nutrition_source_note' => trim((string) ($data['nutrition_source_note'] ?? '')) ?: null,
                'nutrition_approved' => $nutritionApproved,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($highlights !== []) {
                $this->syncHighlights($product, $highlights);
            }

            if ($nutritionFacts !== []) {
                $this->syncNutritionFacts($product, $nutritionFacts);
            }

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

            if (array_key_exists('packages', $data)) {
                $this->packageService->syncForProduct($product, is_array($data['packages']) ? $data['packages'] : []);
                $product->refresh();
            }

            return $product->load(['category', 'images', 'primaryImage', 'packages']);
        });

        $this->auditLogger->log(
            action: 'product.created',
            subject: $product,
            targetLabel: "{$product->sku} — {$product->name}",
            newState: [
                'category_id' => $product->category_id,
                'selling_price_paise' => $product->selling_price_paise,
                'is_active' => $product->is_active,
                'nutrition_approved' => $product->nutrition_approved,
            ],
        );

        if ($product->nutrition_approved) {
            $this->auditLogger->log(
                action: 'product.nutrition_approved',
                subject: $product,
                targetLabel: "{$product->sku} — {$product->name}",
                previousState: ['nutrition_approved' => false],
                newState: ['nutrition_approved' => true],
                reason: 'Approved on product creation',
            );
        }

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
        $cashback = $this->normalizeCashback($data, $sellingPaise, $product);

        $servingBasis = array_key_exists('nutrition_serving_basis', $data)
            ? (trim((string) ($data['nutrition_serving_basis'] ?? '')) ?: null)
            : $product->nutrition_serving_basis?->value;
        if ($servingBasis !== null && NutritionServingBasis::tryFrom($servingBasis) === null) {
            throw ValidationException::withMessages(['nutrition_serving_basis' => 'Invalid serving basis selected.']);
        }

        $hasHighlightsKey = array_key_exists('highlights', $data);
        $hasNutritionKey = array_key_exists('nutrition_facts', $data);
        $hasAnyNutritionMutation = $hasNutritionKey
            || array_key_exists('nutrition_serving_basis', $data)
            || array_key_exists('nutrition_source_note', $data)
            || array_key_exists('nutrition_approved', $data);

        if ($hasHighlightsKey && ! $actor->can('products.manage-highlights')) {
            throw new AuthorizationException('You do not have permission to manage product highlights.');
        }

        if ($hasAnyNutritionMutation && ! $actor->can('products.manage-nutrition')) {
            throw new AuthorizationException('You do not have permission to manage product nutrition information.');
        }

        $highlights = $hasHighlightsKey ? $this->validateAndNormalizeHighlights($data['highlights'] ?? []) : null;
        $nutritionFacts = $hasNutritionKey ? $this->validateAndNormalizeNutritionFacts($data['nutrition_facts'] ?? []) : null;

        $previous = [
            'category_id' => $product->category_id,
            'sku' => $product->sku,
            'selling_price_paise' => $product->selling_price_paise,
            'actual_price_paise' => $product->actual_price_paise,
            'is_active' => $product->is_active,
        ];

        $result = DB::transaction(function () use (
            $actor,
            $product,
            $data,
            $sku,
            $name,
            $categoryId,
            $sellingPaise,
            $actualPaise,
            $cashback,
            $keepExistingImageIds,
            $newImageSpecs,
            $primaryImageKey,
            $servingBasis,
            $highlights,
            $nutritionFacts,
        ): array {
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

            $previousApproved = (bool) $locked->nutrition_approved;
            $nutritionDataChanged = false;

            if ($servingBasis !== $locked->nutrition_serving_basis?->value) {
                $nutritionDataChanged = true;
            }

            $existingFactsCollection = $locked->nutritionFacts()->get();
            if ($nutritionFacts !== null) {
                $existingFactsMap = $existingFactsCollection
                    ->mapWithKeys(fn (ProductNutritionFact $f): array => [
                        $f->nutrition_type->value => $this->normalizeDecimalString($f->formattedValue()),
                    ])
                    ->sortKeys()
                    ->all();

                $incomingFactsMap = collect($nutritionFacts)
                    ->mapWithKeys(fn (array $f): array => [
                        $f['nutrition_type'] => $this->normalizeDecimalString((string) $f['value']),
                    ])
                    ->sortKeys()
                    ->all();

                if ($existingFactsMap !== $incomingFactsMap) {
                    $nutritionDataChanged = true;
                }
            }

            $effectiveFactsCount = $nutritionFacts !== null
                ? count($nutritionFacts)
                : $existingFactsCollection->count();

            $hasApprovalKey = array_key_exists('nutrition_approved', $data);
            $requestedApproved = $hasApprovalKey ? (bool) $data['nutrition_approved'] : $previousApproved;
            $explicitlyConfirmed = (bool) ($data['nutrition_approved_confirmed'] ?? false);
            $autoRevoked = false;

            if ($requestedApproved && $effectiveFactsCount === 0) {
                throw ValidationException::withMessages([
                    'nutrition_approved' => 'Add at least one nutrition fact before approving.',
                ]);
            }

            if ($nutritionDataChanged && $previousApproved && ! ($requestedApproved && $explicitlyConfirmed)) {
                $nextApproved = false;
                $autoRevoked = true;
            } elseif ($hasApprovalKey) {
                $nextApproved = $requestedApproved;
            } else {
                $nextApproved = $previousApproved;
            }

            $locked->update([
                'category_id' => $categoryId,
                'sku' => $sku,
                'name' => $name,
                'name_kn' => trim((string) ($data['name_kn'] ?? '')) ?: null,
                'short_description' => trim((string) ($data['short_description'] ?? '')) ?: null,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'shelf_life' => array_key_exists('shelf_life', $data)
                    ? (trim((string) ($data['shelf_life'] ?? '')) ?: null)
                    : $locked->shelf_life,
                'unit_quantity' => (float) $data['unit_quantity'],
                'unit_of_measure' => $data['unit_of_measure'],
                'selling_price_paise' => $sellingPaise,
                'actual_price_paise' => $actualPaise,
                'cashback_type' => $cashback['type'],
                'cashback_value' => $cashback['value'],
                'is_active' => $nextActive,
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'nutrition_serving_basis' => $servingBasis,
                'nutrition_source_note' => array_key_exists('nutrition_source_note', $data)
                    ? (trim((string) ($data['nutrition_source_note'] ?? '')) ?: null)
                    : $locked->nutrition_source_note,
                'nutrition_approved' => $nextApproved,
                'updated_by' => $actor->id,
            ]);

            if ($highlights !== null) {
                $this->syncHighlights($locked, $highlights);
            }

            if ($nutritionFacts !== null) {
                $this->syncNutritionFacts($locked, $nutritionFacts);
            }

            if (array_key_exists('packages', $data)) {
                $this->packageService->syncForProduct($locked, is_array($data['packages']) ? $data['packages'] : []);
                $locked->refresh();
            }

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

            return [
                'product' => $locked->fresh(['category', 'images', 'primaryImage', 'packages']),
                'previous_approved' => $previousApproved,
                'auto_revoked' => $autoRevoked,
            ];
        });

        $this->lastNutritionAutoRevoked = (bool) $result['auto_revoked'];

        /** @var Product $updated */
        $updated = $result['product'];

        $this->auditLogger->log(
            action: 'product.updated',
            subject: $updated,
            targetLabel: "{$updated->sku} — {$updated->name}",
            previousState: $previous,
            newState: [
                'category_id' => $updated->category_id,
                'sku' => $updated->sku,
                'selling_price_paise' => $updated->selling_price_paise,
                'is_active' => $updated->is_active,
                'nutrition_approved' => $updated->nutrition_approved,
            ],
        );

        if ($result['previous_approved'] !== $updated->nutrition_approved) {
            $this->auditLogger->log(
                action: $updated->nutrition_approved ? 'product.nutrition_approved' : 'product.nutrition_revoked',
                subject: $updated,
                targetLabel: "{$updated->sku} — {$updated->name}",
                previousState: ['nutrition_approved' => $result['previous_approved']],
                newState: ['nutrition_approved' => $updated->nutrition_approved],
                reason: $result['auto_revoked']
                    ? 'Automatically revoked after nutrition data change'
                    : ($updated->nutrition_approved ? 'Nutrition information approved' : 'Nutrition approval revoked'),
            );
        }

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
            ->merge(ProductHighlight::query()->whereNotNull('icon_path')->pluck('icon_path'))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{title: string, description: ?string, icon_path: ?string, icon_original_name: ?string, display_order: int, is_active: bool}>
     *
     * @throws ValidationException
     */
    private function validateAndNormalizeHighlights(array $rows): array
    {
        $normalized = [];
        $seenTitles = [];

        foreach (array_values($rows) as $index => $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $description = trim((string) ($row['description'] ?? '')) ?: null;

            if ($title === '' && $description === null && empty($row['icon_path'])) {
                continue;
            }

            if ($title === '') {
                throw ValidationException::withMessages(["highlights.{$index}.title" => 'Highlight title is required.']);
            }

            $key = mb_strtolower($title);
            if (isset($seenTitles[$key])) {
                throw ValidationException::withMessages(["highlights.{$index}.title" => "Duplicate highlight \"{$title}\" is not allowed on the same product."]);
            }
            $seenTitles[$key] = true;

            $normalized[] = [
                'title' => $title,
                'description' => $description,
                'icon_path' => isset($row['icon_path']) && $row['icon_path'] !== '' ? (string) $row['icon_path'] : null,
                'icon_original_name' => isset($row['icon_original_name']) && $row['icon_original_name'] !== '' ? (string) $row['icon_original_name'] : null,
                'display_order' => count($normalized) + 1,
                'is_active' => (bool) ($row['is_active'] ?? true),
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{nutrition_type: string, value: string, unit: string}>
     *
     * @throws ValidationException
     */
    private function validateAndNormalizeNutritionFacts(array $rows): array
    {
        $normalized = [];
        $seenTypes = [];

        foreach (array_values($rows) as $index => $row) {
            $typeValue = trim((string) ($row['nutrition_type'] ?? ''));
            $rawValue = trim((string) ($row['value'] ?? ''));

            if ($typeValue === '' && $rawValue === '') {
                continue;
            }

            if ($typeValue === '') {
                throw ValidationException::withMessages(["nutritionFacts.{$index}.nutrition_type" => 'Select a nutrition fact type.']);
            }

            $enum = NutritionType::tryFrom($typeValue);
            if ($enum === null) {
                throw ValidationException::withMessages(["nutritionFacts.{$index}.nutrition_type" => 'Invalid nutrition fact type selected.']);
            }

            if (isset($seenTypes[$enum->value])) {
                throw ValidationException::withMessages(["nutritionFacts.{$index}.nutrition_type" => "Duplicate nutrition fact \"{$enum->label()}\" is not allowed."]);
            }
            $seenTypes[$enum->value] = true;

            if ($rawValue === '' || ! preg_match('/^\d+(\.\d{1,3})?$/', $rawValue)) {
                throw ValidationException::withMessages(["nutritionFacts.{$index}.value" => 'Enter a valid non-negative number (up to 3 decimal places).']);
            }

            $normalized[] = [
                'nutrition_type' => $enum->value,
                'value' => $rawValue,
                'unit' => $enum->unit(),
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{title: string, description: ?string, icon_path: ?string, icon_original_name: ?string, display_order: int, is_active: bool}>  $highlights
     */
    private function syncHighlights(Product $product, array $highlights): void
    {
        ProductHighlight::query()->where('product_id', $product->id)->delete();

        foreach ($highlights as $item) {
            ProductHighlight::query()->create([
                'product_id' => $product->id,
                'title' => $item['title'],
                'description' => $item['description'],
                'icon_disk' => $item['icon_path'] !== null ? CatalogueMediaService::DISK : null,
                'icon_path' => $item['icon_path'],
                'icon_original_name' => $item['icon_original_name'],
                'display_order' => $item['display_order'],
                'is_active' => $item['is_active'],
            ]);
        }
    }

    /**
     * @param  list<array{nutrition_type: string, value: string, unit: string}>  $facts
     */
    private function syncNutritionFacts(Product $product, array $facts): void
    {
        ProductNutritionFact::query()->where('product_id', $product->id)->delete();

        foreach ($facts as $fact) {
            ProductNutritionFact::query()->create([
                'product_id' => $product->id,
                'nutrition_type' => $fact['nutrition_type'],
                'value' => $fact['value'],
                'unit' => $fact['unit'],
            ]);
        }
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

    /**
     * Cashback keys are optional: when absent a new product gets none and an existing product keeps what it has.
     * Percent is stored as basis points (0-10000), fixed as paise per unit and never above the selling price.
     *
     * @param  array<string, mixed>  $data
     * @return array{type: string, value: int}
     *
     * @throws ValidationException
     */
    private function normalizeCashback(array $data, int $sellingPaise, ?Product $existing): array
    {
        if (! array_key_exists('cashback_type', $data) && ! array_key_exists('cashback_value', $data)) {
            return [
                'type' => $existing?->cashback_type?->value ?? ProductCashbackType::None->value,
                'value' => (int) ($existing?->cashback_value ?? 0),
            ];
        }

        $type = ProductCashbackType::tryFrom((string) ($data['cashback_type'] ?? ProductCashbackType::None->value));
        if ($type === null) {
            throw ValidationException::withMessages(['cashback_type' => 'Choose a valid cashback type.']);
        }

        $value = (int) ($data['cashback_value'] ?? 0);

        if ($type === ProductCashbackType::None) {
            return ['type' => $type->value, 'value' => 0];
        }

        if ($type === ProductCashbackType::Percent && ($value < 0 || $value > 10000)) {
            throw ValidationException::withMessages(['cashback_percent' => 'Cashback percent must be between 0 and 100.']);
        }

        if ($type === ProductCashbackType::Fixed && ($value < 0 || $value > $sellingPaise)) {
            throw ValidationException::withMessages(['cashback_fixed_rupees' => 'Fixed cashback cannot be negative or exceed the unit selling price.']);
        }

        return ['type' => $type->value, 'value' => $value];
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

    private function normalizeDecimalString(string $raw): string
    {
        $trimmed = trim($raw);
        if (str_contains($trimmed, '.')) {
            $trimmed = rtrim(rtrim($trimmed, '0'), '.');
        }

        return $trimmed === '' ? '0' : $trimmed;
    }
}
