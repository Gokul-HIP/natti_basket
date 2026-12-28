<?php

namespace App\Livewire\Admin\Products;

use App\Enums\NutritionServingBasis;
use App\Enums\NutritionType;
use App\Enums\ProductCashbackType;
use App\Enums\UnitOfMeasure;
use App\Models\Product;
use App\Services\CatalogueMediaService;
use App\Services\CategoryService;
use App\Services\ProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    public ?int $productId = null;

    public string $name = '';

    public string $name_kn = '';

    public string $sku = '';

    public string $short_description = '';

    public string $description = '';

    public string $shelf_life = '';

    public string $category_id = '';

    public string $unit_quantity = '1';

    public string $unit_of_measure = 'kg';

    public string $selling_price_rupees = '';

    public string $actual_price_rupees = '';

    public string $cashback_type = 'none';

    /** Percent of the paid line value, 0-100 (stored as basis points). */
    public string $cashback_percent = '';

    /** Rupees per unit (stored as paise). */
    public string $cashback_fixed_rupees = '';

    public bool $is_active = true;

    public bool $is_featured = false;

    /** @var list<TemporaryUploadedFile> */
    public array $pendingUploads = [];

    /** @var list<array{id: int, path: string, original_name: ?string, is_primary: bool}> */
    public array $existingImages = [];

    /** @var list<TemporaryUploadedFile> */
    public array $stagedImages = [];

    /** @var list<string> */
    public array $removedExistingPaths = [];

    /** Key of primary image: "existing:{id}" or "staged:{index}" */
    public string $primaryImageKey = '';

    /** @var list<array{title: string, description: string, icon_path: string, icon_original_name: string, is_active: bool}> */
    public array $highlights = [];

    /** @var array<int, TemporaryUploadedFile|null> */
    public array $highlightIconUploads = [];

    public string $nutrition_serving_basis = '';

    public string $nutrition_source_note = '';

    public bool $nutrition_approved = false;

    public bool $nutritionApprovedTouched = false;

    /** @var list<array{nutrition_type: string, value: string}> */
    public array $nutritionFacts = [];

    /**
     * Configurable selling packages. Empty keeps legacy single pack pricing.
     *
     * @var list<array{id: ?int, quantity: string, unit_of_measure: string, selling_price_rupees: string, actual_price_rupees: string, is_default: bool}>
     */
    public array $packages = [];

    public function mount(?Product $product = null, ?ProductService $service = null): void
    {
        $service ??= app(ProductService::class);

        if ($product !== null && $product->exists) {
            Gate::authorize('update', $product);
            $product->load(['images', 'highlights', 'nutritionFacts', 'packages']);

            $this->productId = $product->id;
            $this->name = $product->name;
            $this->name_kn = (string) ($product->name_kn ?? '');
            $this->sku = $product->sku;
            $this->short_description = (string) ($product->short_description ?? '');
            $this->description = (string) ($product->description ?? '');
            $this->shelf_life = (string) ($product->shelf_life ?? '');
            $this->category_id = (string) $product->category_id;
            $this->unit_quantity = rtrim(rtrim(number_format((float) $product->unit_quantity, 3, '.', ''), '0'), '.');
            $this->unit_of_measure = $product->unit_of_measure?->value ?? UnitOfMeasure::Kilogram->value;
            $this->selling_price_rupees = number_format($product->selling_price_paise / 100, 2, '.', '');
            $this->actual_price_rupees = number_format($product->actual_price_paise / 100, 2, '.', '');
            $this->cashback_type = $product->cashback_type?->value ?? ProductCashbackType::None->value;
            if ($this->cashback_type === ProductCashbackType::Percent->value) {
                $this->cashback_percent = rtrim(rtrim(number_format($product->cashback_value / 100, 2, '.', ''), '0'), '.');
            } elseif ($this->cashback_type === ProductCashbackType::Fixed->value) {
                $this->cashback_fixed_rupees = number_format($product->cashback_value / 100, 2, '.', '');
            }
            $this->is_active = $product->is_active;
            $this->is_featured = $product->is_featured;
            $this->nutrition_serving_basis = (string) ($product->nutrition_serving_basis?->value ?? '');
            $this->nutrition_source_note = (string) ($product->nutrition_source_note ?? '');
            $this->nutrition_approved = (bool) $product->nutrition_approved;

            $this->highlights = $product->highlights->map(static fn ($h): array => [
                'row_key' => 'hl-'.$h->id,
                'title' => $h->title,
                'description' => (string) ($h->description ?? ''),
                'icon_path' => (string) ($h->icon_path ?? ''),
                'icon_original_name' => (string) ($h->icon_original_name ?? ''),
                'is_active' => $h->is_active,
                'remove_icon' => false,
            ])->all();

            $this->nutritionFacts = $product->nutritionFacts->map(static fn ($f): array => [
                'nutrition_type' => $f->nutrition_type->value,
                'value' => $f->formattedValue(),
            ])->all();

            $this->existingImages = $product->images->map(static fn ($img): array => [
                'id' => $img->id,
                'path' => $img->path,
                'original_name' => $img->original_name,
                'is_primary' => $img->is_primary,
            ])->all();

            foreach ($this->existingImages as $img) {
                if ($img['is_primary']) {
                    $this->primaryImageKey = 'existing:'.$img['id'];
                    break;
                }
            }
            if ($this->primaryImageKey === '' && $this->existingImages !== []) {
                $this->primaryImageKey = 'existing:'.$this->existingImages[0]['id'];
            }

            $this->packages = $product->packages->map(static fn ($package): array => [
                'id' => $package->id,
                'quantity' => rtrim(rtrim(number_format((float) $package->quantity, 3, '.', ''), '0'), '.'),
                'unit_of_measure' => $package->unit_of_measure?->value ?? UnitOfMeasure::Kilogram->value,
                'selling_price_rupees' => number_format($package->selling_price_paise / 100, 2, '.', ''),
                'actual_price_rupees' => number_format($package->actual_price_paise / 100, 2, '.', ''),
                'is_default' => $package->is_default,
            ])->all();

            if ($this->packages === []) {
                $this->packages = [[
                    'id' => null,
                    'quantity' => $this->unit_quantity,
                    'unit_of_measure' => $this->unit_of_measure,
                    'selling_price_rupees' => $this->selling_price_rupees,
                    'actual_price_rupees' => $this->actual_price_rupees,
                    'is_default' => true,
                ]];
            }
        } else {
            Gate::authorize('create', Product::class);
            $this->sku = $service->generateNextSku();
            $this->addPackage();
        }
    }

    public function addPackage(): void
    {
        $this->packages[] = [
            'id' => null,
            'quantity' => '',
            'unit_of_measure' => $this->unit_of_measure !== '' ? $this->unit_of_measure : UnitOfMeasure::Kilogram->value,
            'selling_price_rupees' => '',
            'actual_price_rupees' => '',
            'is_default' => $this->packages === [],
        ];
    }

    public function removePackage(int $index): void
    {
        if (! isset($this->packages[$index])) {
            return;
        }

        $wasDefault = (bool) ($this->packages[$index]['is_default'] ?? false);
        unset($this->packages[$index]);
        $this->packages = array_values($this->packages);

        if ($wasDefault && $this->packages !== []) {
            $this->packages[0]['is_default'] = true;
        }
    }

    public function setDefaultPackage(int $index): void
    {
        if (! isset($this->packages[$index])) {
            return;
        }

        foreach ($this->packages as $i => $package) {
            $this->packages[$i]['is_default'] = $i === $index;
        }
    }

    public function movePackageUp(int $index): void
    {
        if ($index <= 0 || ! isset($this->packages[$index])) {
            return;
        }

        [$this->packages[$index - 1], $this->packages[$index]] = [$this->packages[$index], $this->packages[$index - 1]];
    }

    public function movePackageDown(int $index): void
    {
        if (! isset($this->packages[$index + 1])) {
            return;
        }

        [$this->packages[$index], $this->packages[$index + 1]] = [$this->packages[$index + 1], $this->packages[$index]];
    }

    public function updatedPendingUploads(): void
    {
        $this->resetErrorBag('images');
        $incoming = is_array($this->pendingUploads) ? $this->pendingUploads : [$this->pendingUploads];

        foreach ($incoming as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            if ((count($this->existingImages) + count($this->stagedImages)) >= CatalogueMediaService::MAX_PRODUCT_IMAGES) {
                $this->addError('images', 'You can upload at most '.CatalogueMediaService::MAX_PRODUCT_IMAGES.' images per product.');
                break;
            }

            if ($file->getSize() > CatalogueMediaService::MAX_FILE_SIZE_KB * 1024) {
                $this->addError('images', "'{$file->getClientOriginalName()}' exceeds the 2 MB limit.");

                continue;
            }

            $realPath = $file->getRealPath();
            $finfo = $realPath ? new \finfo(FILEINFO_MIME_TYPE) : null;
            $mime = ($realPath && $finfo) ? $finfo->file($realPath) : null;
            $imgInfo = $realPath ? @getimagesize($realPath) : false;

            if (! is_string($mime) || ! in_array($mime, CatalogueMediaService::ALLOWED_MIMES, true) || $imgInfo === false) {
                $this->addError('images', "'{$file->getClientOriginalName()}' is not a valid JPEG, PNG, or WebP image.");

                continue;
            }

            $isDuplicate = false;
            foreach ($this->stagedImages as $staged) {
                if ($staged->getClientOriginalName() === $file->getClientOriginalName() && $staged->getSize() === $file->getSize()) {
                    $isDuplicate = true;
                    break;
                }
            }
            if ($isDuplicate) {
                continue;
            }

            $newIndex = count($this->stagedImages);
            $this->stagedImages[] = $file;

            if ($this->primaryImageKey === '') {
                $this->primaryImageKey = 'staged:'.$newIndex;
            }
        }

        $this->pendingUploads = [];
    }

    public function setPrimaryImage(string $key): void
    {
        $this->primaryImageKey = $key;
    }

    public function removeStagedImage(int $index): void
    {
        if (! isset($this->stagedImages[$index])) {
            return;
        }

        $wasPrimary = $this->primaryImageKey === 'staged:'.$index;
        unset($this->stagedImages[$index]);
        $this->stagedImages = array_values($this->stagedImages);

        if ($wasPrimary) {
            $this->ensureFallbackPrimary();
        } elseif (str_starts_with($this->primaryImageKey, 'staged:')) {
            $oldIdx = (int) substr($this->primaryImageKey, 7);
            if ($oldIdx > $index) {
                $this->primaryImageKey = 'staged:'.($oldIdx - 1);
            }
        }
    }

    public function removeExistingImage(int $imageId): void
    {
        $remaining = [];
        foreach ($this->existingImages as $img) {
            if ($img['id'] === $imageId) {
                if ($img['path'] !== '') {
                    $this->removedExistingPaths[] = $img['path'];
                }

                continue;
            }
            $remaining[] = $img;
        }

        $this->existingImages = $remaining;

        if ($this->primaryImageKey === 'existing:'.$imageId) {
            $this->ensureFallbackPrimary();
        }
    }

    public function addHighlight(): void
    {
        $this->highlights[] = [
            'row_key' => 'hl-new-'.bin2hex(random_bytes(4)),
            'title' => '',
            'description' => '',
            'icon_path' => '',
            'icon_original_name' => '',
            'is_active' => true,
            'remove_icon' => false,
        ];
    }

    public function updatedHighlightIconUploads(mixed $value, string $key): void
    {
        $index = (int) $key;
        $this->resetErrorBag("highlights.{$index}.icon");

        if (! $value instanceof UploadedFile) {
            return;
        }

        if ($value->getSize() > (CatalogueMediaService::MAX_FILE_SIZE_KB * 1024)) {
            $this->highlightIconUploads[$index] = null;
            $this->addError("highlights.{$index}.icon", 'Highlight icon exceeds the 2 MB limit.');
            $this->dispatch('naati-toast', type: 'error', title: 'Invalid Highlight Icon', message: 'Highlight icon exceeds the 2 MB limit.');

            return;
        }

        $realPath = $value->getRealPath();
        $imgInfo = $realPath ? @getimagesize($realPath) : false;
        if ($imgInfo === false || ! in_array($imgInfo['mime'] ?? '', CatalogueMediaService::ALLOWED_MIMES, true)) {
            $this->highlightIconUploads[$index] = null;
            $this->addError("highlights.{$index}.icon", 'Highlight icon must be a valid JPEG, PNG, or WebP image.');
            $this->dispatch('naati-toast', type: 'error', title: 'Invalid Highlight Icon', message: 'Highlight icon must be a valid JPEG, PNG, or WebP image.');

            return;
        }

        if (isset($this->highlights[$index])) {
            $this->highlights[$index]['remove_icon'] = false;
        }
    }

    public function removeHighlightIcon(int $index): void
    {
        if (! isset($this->highlights[$index])) {
            return;
        }

        $this->resetErrorBag("highlights.{$index}.icon");

        if (($this->highlightIconUploads[$index] ?? null) !== null) {
            $this->highlightIconUploads[$index] = null;
            $this->dispatch('naati-toast', type: 'info', title: 'Icon Selection Cleared', message: 'Selected highlight icon preview cleared.');

            return;
        }

        if (! empty($this->highlights[$index]['icon_path']) && empty($this->highlights[$index]['remove_icon'])) {
            $this->highlights[$index]['remove_icon'] = true;
            $this->dispatch('naati-toast', type: 'info', title: 'Icon Marked for Removal', message: 'Existing highlight icon will be removed when you save.');
        }
    }

    public function restoreHighlightIcon(int $index): void
    {
        if (! isset($this->highlights[$index])) {
            return;
        }

        $this->highlights[$index]['remove_icon'] = false;
    }

    public function removeHighlight(int $index): void
    {
        if (! isset($this->highlights[$index])) {
            return;
        }
        $existingPath = (string) ($this->highlights[$index]['icon_path'] ?? '');
        if ($existingPath !== '') {
            $this->removedExistingPaths[] = $existingPath;
        }
        unset($this->highlights[$index], $this->highlightIconUploads[$index]);
        $this->highlights = array_values($this->highlights);
        $this->highlightIconUploads = array_values($this->highlightIconUploads);
    }

    public function moveHighlightUp(int $index): void
    {
        if ($index <= 0 || ! isset($this->highlights[$index])) {
            return;
        }
        [$this->highlights[$index - 1], $this->highlights[$index]] = [$this->highlights[$index], $this->highlights[$index - 1]];
        [$this->highlightIconUploads[$index - 1], $this->highlightIconUploads[$index]] = [$this->highlightIconUploads[$index] ?? null, $this->highlightIconUploads[$index - 1] ?? null];
    }

    public function moveHighlightDown(int $index): void
    {
        if (! isset($this->highlights[$index + 1])) {
            return;
        }
        [$this->highlights[$index], $this->highlights[$index + 1]] = [$this->highlights[$index + 1], $this->highlights[$index]];
        [$this->highlightIconUploads[$index], $this->highlightIconUploads[$index + 1]] = [$this->highlightIconUploads[$index + 1] ?? null, $this->highlightIconUploads[$index] ?? null];
    }

    public function updatedNutritionApproved(): void
    {
        $this->nutritionApprovedTouched = true;
    }

    public function addNutritionFact(): void
    {
        $this->nutritionFacts[] = [
            'nutrition_type' => '',
            'value' => '',
        ];
    }

    public function removeNutritionFact(int $index): void
    {
        if (! isset($this->nutritionFacts[$index])) {
            return;
        }
        unset($this->nutritionFacts[$index]);
        $this->nutritionFacts = array_values($this->nutritionFacts);
    }

    public function save(ProductService $service, CatalogueMediaService $media, bool $addAnother = false): void
    {
        $packagePayload = [];
        foreach ($this->packages as $index => $package) {
            $sellingPackagePaise = (int) round(((float) ($package['selling_price_rupees'] ?? 0)) * 100);
            $actualPackagePaise = (int) round(((float) ($package['actual_price_rupees'] ?? 0)) * 100);

            $packagePayload[] = [
                'id' => $package['id'] ?? null,
                'quantity' => (float) ($package['quantity'] ?? 0),
                'unit_of_measure' => (string) ($package['unit_of_measure'] ?? ''),
                'selling_price_paise' => $sellingPackagePaise,
                'actual_price_paise' => $actualPackagePaise,
                'is_default' => (bool) ($package['is_default'] ?? false),
                'display_order' => $index,
            ];
        }

        if ($packagePayload === []) {
            $this->addError('packages', 'Add at least one package size before saving. Package options are the product pricing source.');

            return;
        }

        $defaultPackage = collect($packagePayload)->firstWhere('is_default', true) ?? $packagePayload[0];
        $this->unit_quantity = rtrim(rtrim(number_format((float) $defaultPackage['quantity'], 3, '.', ''), '0'), '.');
        $this->unit_of_measure = (string) $defaultPackage['unit_of_measure'];
        $this->selling_price_rupees = number_format($defaultPackage['selling_price_paise'] / 100, 2, '.', '');
        $this->actual_price_rupees = number_format($defaultPackage['actual_price_paise'] / 100, 2, '.', '');

        $this->validate([
            'name' => ['required', 'string', 'max:160'],
            'name_kn' => ['nullable', 'string', 'max:200'],
            'sku' => ['required', 'string', 'max:64'],
            'short_description' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:5000'],
            'shelf_life' => ['nullable', 'string', 'max:80'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'unit_quantity' => ['required', 'numeric', 'gt:0'],
            'unit_of_measure' => ['required', 'in:'.implode(',', array_keys(UnitOfMeasure::options()))],
            'selling_price_rupees' => ['required', 'numeric', 'min:0'],
            'actual_price_rupees' => ['required', 'numeric', 'min:0'],
            'cashback_type' => ['required', 'in:'.implode(',', array_keys(ProductCashbackType::options()))],
            'cashback_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cashback_fixed_rupees' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'packages' => ['required', 'array', 'min:1'],
            'packages.*.quantity' => ['required', 'numeric', 'gt:0'],
            'packages.*.unit_of_measure' => ['required', 'in:'.implode(',', array_keys(UnitOfMeasure::options()))],
            'packages.*.selling_price_rupees' => ['required', 'numeric', 'min:0'],
            'packages.*.actual_price_rupees' => ['required', 'numeric', 'min:0'],
        ]);

        if ((count($this->existingImages) + count($this->stagedImages)) > CatalogueMediaService::MAX_PRODUCT_IMAGES) {
            $this->addError('images', 'Maximum '.CatalogueMediaService::MAX_PRODUCT_IMAGES.' images allowed per product.');

            return;
        }

        $sellingPaise = (int) round(((float) $this->selling_price_rupees) * 100);
        $actualPaise = (int) round(((float) $this->actual_price_rupees) * 100);

        if ($sellingPaise > $actualPaise) {
            $this->addError('packages', 'Default package selling price cannot exceed its MRP.');

            return;
        }

        $newlyStoredPaths = [];
        $newImageSpecs = [];

        try {
            foreach ($this->stagedImages as $idx => $file) {
                $stored = $media->storeImage($file, CatalogueMediaService::DIRECTORY_PRODUCTS, 'images');
                $newlyStoredPaths[] = $stored['path'];
                $newImageSpecs[$idx] = [
                    'path' => $stored['path'],
                    'mime' => $stored['mime'],
                    'size' => $stored['size'],
                    'original_name' => $stored['original_name'],
                    'is_primary' => $this->primaryImageKey === 'staged:'.$idx,
                ];
            }

            $preparedHighlights = $this->highlights;
            foreach ($preparedHighlights as $hIdx => $hRow) {
                $upload = $this->highlightIconUploads[$hIdx] ?? null;
                if ($upload instanceof UploadedFile) {
                    $storedIcon = $media->storeImage($upload, CatalogueMediaService::DIRECTORY_HIGHLIGHTS, "highlights.{$hIdx}.icon");
                    $newlyStoredPaths[] = $storedIcon['path'];
                    if (! empty($hRow['icon_path'])) {
                        $this->removedExistingPaths[] = (string) $hRow['icon_path'];
                    }
                    $preparedHighlights[$hIdx]['icon_path'] = $storedIcon['path'];
                    $preparedHighlights[$hIdx]['icon_original_name'] = $storedIcon['original_name'];
                } elseif (! empty($hRow['remove_icon']) && ! empty($hRow['icon_path'])) {
                    $this->removedExistingPaths[] = (string) $hRow['icon_path'];
                    $preparedHighlights[$hIdx]['icon_path'] = '';
                    $preparedHighlights[$hIdx]['icon_original_name'] = '';
                }
            }

            $payload = [
                'name' => $this->name,
                'name_kn' => $this->name_kn,
                'sku' => $this->sku,
                'short_description' => $this->short_description,
                'description' => $this->description,
                'category_id' => (int) $this->category_id,
                'unit_quantity' => (float) $this->unit_quantity,
                'unit_of_measure' => $this->unit_of_measure,
                'selling_price_paise' => $sellingPaise,
                'actual_price_paise' => $actualPaise,
                'cashback_type' => $this->cashback_type,
                'cashback_value' => match ($this->cashback_type) {
                    ProductCashbackType::Percent->value => (int) round(((float) $this->cashback_percent) * 100),
                    ProductCashbackType::Fixed->value => (int) round(((float) $this->cashback_fixed_rupees) * 100),
                    default => 0,
                },
                'shelf_life' => trim($this->shelf_life) !== '' ? trim($this->shelf_life) : null,
                'is_active' => $this->is_active,
                'is_featured' => $this->is_featured,
                'packages' => $packagePayload,
            ];

            $actor = auth()->user();
            $currentProduct = $this->productId !== null ? Product::query()->findOrFail($this->productId) : null;

            if (! $actor?->can('products.manage-nutrition') && $this->nutrition_approved !== (bool) ($currentProduct?->nutrition_approved ?? false)) {
                abort(403);
            }

            if ($actor?->can('products.manage-highlights')) {
                $payload['highlights'] = $preparedHighlights;
            }
            if ($actor?->can('products.manage-nutrition')) {
                $payload['nutrition_serving_basis'] = $this->nutrition_serving_basis;
                $payload['nutrition_source_note'] = $this->nutrition_source_note;
                $payload['nutrition_facts'] = $this->nutritionFacts;
                $payload['nutrition_approved'] = $this->nutrition_approved;
                $payload['nutrition_approved_confirmed'] = $this->nutritionApprovedTouched && $this->nutrition_approved;
            }

            if ($this->productId !== null) {
                $product = Product::query()->findOrFail($this->productId);
                $keepIds = array_map(static fn (array $img): int => $img['id'], $this->existingImages);
                $saved = $service->update(
                    actor: auth()->user(),
                    product: $product,
                    data: $payload,
                    keepExistingImageIds: $keepIds,
                    newImageSpecs: array_values($newImageSpecs),
                    primaryImageKey: $this->primaryImageKey,
                );
            } else {
                $saved = $service->create(
                    actor: auth()->user(),
                    data: $payload,
                    imageSpecs: array_values($newImageSpecs),
                );
            }
        } catch (ValidationException $e) {
            foreach ($newlyStoredPaths as $newPath) {
                $media->deleteIfUnreferenced($newPath, $service->allReferencedImagePaths());
            }
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        } catch (\Throwable $e) {
            foreach ($newlyStoredPaths as $newPath) {
                $media->deleteIfUnreferenced($newPath, $service->allReferencedImagePaths());
            }
            $this->dispatch('naati-toast', type: 'error', title: 'Save Failed', message: 'Could not save product. Original images and icons were preserved.');

            throw $e;
        }

        // Safely clean up removed physical files ONLY after DB transaction commits
        $referencedPaths = $service->allReferencedImagePaths();
        foreach ($this->removedExistingPaths as $removedPath) {
            $media->deleteIfUnreferenced($removedPath, $referencedPaths);
        }

        if ($addAnother && $this->productId === null) {
            $this->resetForAnother($service);
            $this->dispatch('naati-toast', type: 'success', title: 'Product Saved', message: "{$saved->name} saved. Ready to add another.");

            return;
        }

        if ($service->lastNutritionAutoRevoked) {
            session()->flash('naati_toast', [
                'type' => 'warning',
                'title' => 'Nutrition Approval Reset',
                'message' => 'Nutrition values changed, so approval was reset. Tick Approved to publish.',
            ]);
            session()->flash('warning', 'Nutrition values changed, so approval was reset. Tick Approved to publish.');
        } else {
            session()->flash('naati_toast', [
                'type' => 'success',
                'title' => $this->productId ? 'Product Updated' : 'Product Created',
                'message' => "{$saved->name} ({$saved->sku}) saved successfully.",
            ]);
        }

        $this->redirectRoute('admin.products.show', ['product' => $saved], navigate: true);
    }

    public function render(CatalogueMediaService $media, CategoryService $categoryService): View
    {
        $categoryOptions = $categoryService->activeHierarchyOptions(includeKannada: true);

        return view('livewire.admin.products.form', [
            'categoryOptions' => $categoryOptions,
            'unitOptions' => UnitOfMeasure::options(),
            'servingBasisOptions' => NutritionServingBasis::options(),
            'nutritionTypeOptions' => NutritionType::options(),
            'nutritionUnitMap' => NutritionType::unitMap(),
            'media' => $media,
            'maxImages' => CatalogueMediaService::MAX_PRODUCT_IMAGES,
        ])->layout('layouts.admin', [
            'title' => $this->productId ? 'Edit Product' : 'Add New Product',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Products', 'url' => route('admin.products.index')],
                ['label' => $this->productId ? 'Edit' : 'Add New Product'],
            ],
        ]);
    }

    private function ensureFallbackPrimary(): void
    {
        if ($this->existingImages !== []) {
            $this->primaryImageKey = 'existing:'.$this->existingImages[0]['id'];

            return;
        }

        if ($this->stagedImages !== []) {
            $this->primaryImageKey = 'staged:0';

            return;
        }

        $this->primaryImageKey = '';
    }

    private function resetForAnother(ProductService $service): void
    {
        $this->name = '';
        $this->name_kn = '';
        $this->sku = $service->generateNextSku();
        $this->short_description = '';
        $this->description = '';
        $this->shelf_life = '';
        $this->category_id = '';
        $this->unit_quantity = '1';
        $this->unit_of_measure = UnitOfMeasure::Kilogram->value;
        $this->selling_price_rupees = '';
        $this->actual_price_rupees = '';
        $this->cashback_type = ProductCashbackType::None->value;
        $this->cashback_percent = '';
        $this->cashback_fixed_rupees = '';
        $this->is_active = true;
        $this->is_featured = false;
        $this->pendingUploads = [];
        $this->existingImages = [];
        $this->stagedImages = [];
        $this->removedExistingPaths = [];
        $this->primaryImageKey = '';
        $this->highlights = [];
        $this->highlightIconUploads = [];
        $this->nutrition_serving_basis = '';
        $this->nutrition_source_note = '';
        $this->nutrition_approved = false;
        $this->nutritionApprovedTouched = false;
        $this->nutritionFacts = [];
        $this->packages = [];
        $this->addPackage();
        $this->resetValidation();
    }
}
