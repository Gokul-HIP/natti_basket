<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <span>Catalogue</span>
                <span>/</span>
                <a href="{{ route('admin.products.index') }}" class="hover:text-primary transition-colors">Products</a>
                <span>/</span>
                <span class="font-semibold text-primary">{{ $productId ? 'Edit Product' : 'Add New Product' }}</span>
            </nav>
            <h1 class="font-headline-lg text-primary">{{ $productId ? 'Edit Product' : 'Add New Product' }}</h1>
            <p class="font-body-md text-on-surface-variant mt-0.5">
                Configure bilingual produce details, images, package selling options, and shelf life.
            </p>
        </div>

        <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.products.index')">
            Back to Catalogue
        </x-admin.button>
    </div>

    <form wire:submit="save" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left Main Column -->
        <div class="lg:col-span-8 space-y-6">
            <!-- Product Information -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Product Information</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-admin.input
                        label="Product Name (English)"
                        name="name"
                        wire:model="name"
                        placeholder="e.g. Tomato (Hybrid)"
                        required
                    />
                    <x-admin.input
                        label="Product Name (Kannada)"
                        name="name_kn"
                        wire:model="name_kn"
                        placeholder="e.g. ಟೊಮೆಟೊ"
                    />
                    <x-admin.input
                        label="SKU"
                        name="sku"
                        wire:model="sku"
                        placeholder="e.g. NB-PRD-0111"
                        required
                    />
                    <x-admin.input
                        label="Short Description"
                        name="short_description"
                        wire:model="short_description"
                        placeholder="Concise summary for product cards"
                    />
                </div>

                <div class="space-y-1.5">
                    <label for="prod_description" class="block font-label-md text-on-surface font-semibold">Product Description</label>
                    <textarea
                        id="prod_description"
                        wire:model="description"
                        rows="4"
                        placeholder="Origin, harvest notes, quality details..."
                        class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    ></textarea>
                    @error('description')
                        <p class="text-body-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <x-admin.input
                    label="Shelf Life"
                    name="shelf_life"
                    wire:model="shelf_life"
                    placeholder="e.g. 3–5 days"
                    data-testid="product-shelf-life"
                />
                <p class="text-body-sm text-outline -mt-2">Shown on the storefront product details. Examples: 3–5 days, 5–7 days, 2 weeks, 30 days.</p>
            </div>

            <!-- Multiple Product Images with Live Preview & Primary Selection -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle pb-3">
                    <div>
                        <h2 class="font-title-md text-primary">Product Images</h2>
                        <p class="text-body-sm text-on-surface-variant">
                            Upload multiple JPEG, PNG, or WebP images (max 2 MB each, up to {{ $maxImages }} images). Select one as the Primary Image.
                        </p>
                    </div>
                    <span class="font-data-mono text-body-sm font-semibold text-secondary">
                        {{ count($existingImages) + count($stagedImages) }} / {{ $maxImages }}
                    </span>
                </div>

                <!-- Drag & Drop / Multi-file Upload Zone -->
                <label
                    for="product-images-input"
                    class="flex flex-col items-center justify-center gap-2 rounded-card border-2 border-dashed border-border-strong bg-surface-subtle/60 hover:bg-surface-subtle hover:border-secondary transition-colors p-6 text-center cursor-pointer"
                >
                    <span class="h-11 w-11 rounded-full bg-card border border-border-subtle flex items-center justify-center text-secondary shadow-xs">
                        <span class="material-symbols-outlined text-[24px]">add_photo_alternate</span>
                    </span>
                    <div>
                        <span class="font-semibold text-primary">Click to upload or add more images</span>
                        <span class="block text-body-sm text-outline">Select multiple files at once or add one at a time • JPEG, PNG, WebP</span>
                    </div>
                    <input
                        id="product-images-input"
                        type="file"
                        wire:model="pendingUploads"
                        multiple
                        accept="image/jpeg,image/png,image/webp"
                        class="sr-only"
                    />
                </label>

                <div wire:loading wire:target="pendingUploads" class="flex items-center gap-2 text-body-sm font-semibold text-secondary">
                    <span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span>
                    <span>Uploading and validating image previews...</span>
                </div>

                @error('images')
                    <x-admin.alert type="danger" title="Image Upload Error">{{ $message }}</x-admin.alert>
                @enderror

                <!-- Unified Thumbnail Gallery (Existing + Newly Staged Previews) -->
                @if ($existingImages !== [] || $stagedImages !== [])
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4 pt-1">
                        @foreach ($existingImages as $img)
                            @php
                                $key = 'existing:' . $img['id'];
                                $isPrimary = $primaryImageKey === $key;
                            @endphp
                            <div
                                wire:key="gallery-{{ $key }}"
                                class="group relative rounded-card overflow-hidden bg-surface-subtle border-2 transition-all {{ $isPrimary ? 'border-secondary ring-2 ring-secondary/20' : 'border-border-subtle' }}"
                            >
                                <div class="aspect-square w-full overflow-hidden">
                                    <img src="{{ $media->urlFor($img['path']) }}" alt="{{ $img['original_name'] ?? 'Product image' }}" class="h-full w-full object-cover" />
                                </div>

                                <button
                                    type="button"
                                    wire:click="removeExistingImage({{ $img['id'] }})"
                                    class="absolute top-2 right-2 h-7 w-7 rounded-full bg-card/95 text-danger hover:bg-danger hover:text-on-error border border-border-subtle flex items-center justify-center shadow-xs transition-colors cursor-pointer"
                                    title="Remove image"
                                    aria-label="Remove existing image"
                                >
                                    <span class="material-symbols-outlined text-[16px]">close</span>
                                </button>

                                @if ($isPrimary)
                                    <span class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-pill px-2 py-0.5 bg-secondary text-on-secondary text-[11px] font-bold shadow-xs">
                                        <span class="material-symbols-outlined text-[12px]">star</span>
                                        Primary
                                    </span>
                                @else
                                    <button
                                        type="button"
                                        wire:click="setPrimaryImage('{{ $key }}')"
                                        class="w-full py-1.5 px-2 text-[12px] font-semibold text-primary bg-card hover:bg-surface-subtle border-t border-border-subtle transition-colors cursor-pointer"
                                    >
                                        Set as Primary
                                    </button>
                                @endif
                            </div>
                        @endforeach

                        @foreach ($stagedImages as $idx => $file)
                            @php
                                $key = 'staged:' . $idx;
                                $isPrimary = $primaryImageKey === $key;
                            @endphp
                            <div
                                wire:key="gallery-{{ $key }}-{{ $file->getFilename() }}"
                                class="group relative rounded-card overflow-hidden bg-surface-subtle border-2 transition-all {{ $isPrimary ? 'border-secondary ring-2 ring-secondary/20' : 'border-border-subtle' }}"
                            >
                                <div class="aspect-square w-full overflow-hidden">
                                    <img src="{{ $file->temporaryUrl() }}" alt="Selected preview" class="h-full w-full object-cover" />
                                </div>

                                <button
                                    type="button"
                                    wire:click="removeStagedImage({{ $idx }})"
                                    class="absolute top-2 right-2 h-7 w-7 rounded-full bg-card/95 text-danger hover:bg-danger hover:text-on-error border border-border-subtle flex items-center justify-center shadow-xs transition-colors cursor-pointer"
                                    title="Remove image"
                                    aria-label="Remove staged image"
                                >
                                    <span class="material-symbols-outlined text-[16px]">close</span>
                                </button>

                                @if ($isPrimary)
                                    <span class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-pill px-2 py-0.5 bg-secondary text-on-secondary text-[11px] font-bold shadow-xs">
                                        <span class="material-symbols-outlined text-[12px]">star</span>
                                        Primary
                                    </span>
                                @else
                                    <button
                                        type="button"
                                        wire:click="setPrimaryImage('{{ $key }}')"
                                        class="w-full py-1.5 px-2 text-[12px] font-semibold text-primary bg-card hover:bg-surface-subtle border-t border-border-subtle transition-colors cursor-pointer"
                                    >
                                        Set as Primary
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Package Sizes / Selling Options (single pricing source) -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4" data-testid="product-packages-section">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3">
                    <div>
                        <h2 class="font-title-md text-primary">Package Sizes / Selling Options</h2>
                        <p class="text-body-sm text-outline">Configure every selling pack here. The default package sets the home-page listing price and unit.</p>
                    </div>
                    <x-admin.button type="button" variant="secondary" size="sm" icon="add" wire:click="addPackage">
                        Add Package
                    </x-admin.button>
                </div>

                @error('packages') <p class="text-xs text-danger" data-testid="packages-error">{{ $message }}</p> @enderror

                @if ($packages === [])
                    <p class="text-body-sm text-outline" data-testid="packages-empty-prompt">Add at least one package option before saving. Legacy catalogue prices stay until packages are configured.</p>
                @else
                    <div class="space-y-3">
                        @foreach ($packages as $index => $package)
                            <div class="rounded-xl border border-border-subtle bg-surface-subtle/40 p-4 space-y-3" data-testid="product-package-row-{{ $index }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-body-sm font-semibold text-primary">Package {{ $index + 1 }}</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($index > 0)
                                            <x-admin.button type="button" variant="secondary" size="sm" icon="arrow_upward" wire:click="movePackageUp({{ $index }})" title="Move up" />
                                        @endif
                                        @if ($index < count($packages) - 1)
                                            <x-admin.button type="button" variant="secondary" size="sm" icon="arrow_downward" wire:click="movePackageDown({{ $index }})" title="Move down" />
                                        @endif
                                        <label class="inline-flex items-center gap-2 text-body-sm text-on-surface">
                                            <input
                                                type="radio"
                                                name="default_package"
                                                class="h-4 w-4 border-border-strong text-secondary"
                                                wire:click="setDefaultPackage({{ $index }})"
                                                @checked($package['is_default'])
                                            />
                                            Default
                                        </label>
                                        <x-admin.button type="button" variant="outline" size="sm" icon="delete" wire:click="removePackage({{ $index }})" title="Remove package" />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                    <div>
                                        <label class="mb-1 block text-body-sm font-semibold text-on-surface">Quantity</label>
                                        <input
                                            type="number"
                                            step="0.001"
                                            min="0.001"
                                            wire:model="packages.{{ $index }}.quantity"
                                            class="w-full rounded-lg border border-border-strong bg-card px-3 py-2 text-body-md"
                                            data-testid="package-quantity-{{ $index }}"
                                        />
                                        @error("packages.{$index}.quantity") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    </div>
                                    <div data-testid="package-unit-wrap-{{ $index }}">
                                        <x-admin.select
                                            label="Unit"
                                            wire:model="packages.{{ $index }}.unit_of_measure"
                                            :options="$unitOptions"
                                            data-testid="package-unit-{{ $index }}"
                                            :error="$errors->first('packages.'.$index.'.unit_of_measure')"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-body-sm font-semibold text-on-surface">Selling Price (₹)</label>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            wire:model="packages.{{ $index }}.selling_price_rupees"
                                            class="w-full rounded-lg border border-border-strong bg-card px-3 py-2 text-body-md"
                                            data-testid="package-selling-{{ $index }}"
                                        />
                                        @error("packages.{$index}.selling_price_paise") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                        @error("packages.{$index}.selling_price_rupees") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-body-sm font-semibold text-on-surface">MRP / Compare (₹)</label>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            wire:model="packages.{{ $index }}.actual_price_rupees"
                                            class="w-full rounded-lg border border-border-strong bg-card px-3 py-2 text-body-md"
                                            data-testid="package-mrp-{{ $index }}"
                                        />
                                        @error("packages.{$index}.actual_price_paise") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                        @error("packages.{$index}.actual_price_rupees") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                                @error("packages.{$index}.id") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            @can('products.manage-highlights')
                <!-- Product Highlights -->
                <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3">
                        <div>
                            <h2 class="font-title-md text-primary">Product Highlights</h2>
                            <p class="text-body-sm text-outline">Add optional highlights such as Farm Fresh, Organically Grown, or Locally Sourced.</p>
                        </div>
                        <x-admin.button type="button" variant="secondary" size="sm" icon="add" wire:click="addHighlight">
                            Add Highlight
                        </x-admin.button>
                    </div>

                    @if ($highlights === [])
                        <p class="text-body-sm text-outline">No highlights added yet. Click "Add Highlight" to add one.</p>
                    @else
                        <div class="space-y-3">
                            @foreach ($highlights as $index => $highlight)
                                <div wire:key="{{ $highlight['row_key'] ?? 'highlight-row-'.$index }}" class="rounded-control border border-border-subtle bg-surface-subtle p-4 space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-label-sm font-semibold text-primary">Highlight #{{ $index + 1 }}</span>
                                        <div class="flex items-center gap-1.5">
                                            @if ($index > 0)
                                                <x-admin.button type="button" variant="secondary" size="sm" icon="arrow_upward" wire:click="moveHighlightUp({{ $index }})" title="Move up" />
                                            @endif
                                            @if ($index < count($highlights) - 1)
                                                <x-admin.button type="button" variant="secondary" size="sm" icon="arrow_downward" wire:click="moveHighlightDown({{ $index }})" title="Move down" />
                                            @endif
                                            <x-admin.button type="button" variant="secondary" size="sm" icon="delete" wire:click="removeHighlight({{ $index }})">
                                                Remove
                                            </x-admin.button>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Highlight Title</label>
                                            <input
                                                type="text"
                                                wire:model="highlights.{{ $index }}.title"
                                                placeholder="e.g. Farm Fresh"
                                                class="w-full rounded-control border border-border-strong bg-card px-3 py-2 text-sm text-primary"
                                            />
                                            @error("highlights.{$index}.title") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                        </div>

                                        <div class="flex items-end">
                                            <label class="flex w-full items-center justify-between rounded-control border border-border-subtle bg-card px-3 py-2 cursor-pointer">
                                                <span class="text-sm font-medium text-primary">Active</span>
                                                <input type="checkbox" wire:model="highlights.{{ $index }}.is_active" class="h-4 w-4 rounded border-border-strong text-secondary" />
                                            </label>
                                        </div>

                                        <div class="sm:col-span-2">
                                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Short Description</label>
                                            <input
                                                type="text"
                                                wire:model="highlights.{{ $index }}.description"
                                                placeholder="e.g. Harvested within 24 hours of delivery"
                                                class="w-full rounded-control border border-border-strong bg-card px-3 py-2 text-sm text-primary"
                                            />
                                            @error("highlights.{$index}.description") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                        </div>

                                        <div class="sm:col-span-2">
                                            @php
                                                $rowKey = $highlight['row_key'] ?? 'highlight-row-'.$index;
                                                $tempIcon = $highlightIconUploads[$index] ?? null;
                                                $hasTempIcon = $tempIcon instanceof \Illuminate\Http\UploadedFile;
                                                $hasSavedIcon = ! empty($highlight['icon_path']) && empty($highlight['remove_icon']);
                                                $pendingIconRemoval = ! empty($highlight['icon_path']) && ! empty($highlight['remove_icon']);
                                            @endphp
                                            <label class="mb-1.5 block text-xs font-medium text-[var(--nb-text-secondary)]">Optional Icon / Image</label>
                                            <div class="flex flex-wrap items-center gap-3 rounded-control border border-border-subtle bg-card p-3">
                                                <div class="h-12 w-12 shrink-0 overflow-hidden rounded-control border border-border-subtle bg-surface-subtle flex items-center justify-center">
                                                    @if ($hasTempIcon)
                                                        <img
                                                            src="{{ $tempIcon->temporaryUrl() }}"
                                                            alt="Selected highlight icon preview"
                                                            class="h-full w-full object-cover"
                                                        />
                                                    @elseif ($hasSavedIcon)
                                                        <img
                                                            src="{{ route('admin.catalogue.media', ['path' => $highlight['icon_path']], false) }}"
                                                            alt="{{ $highlight['title'] ?: 'Highlight icon' }}"
                                                            class="h-full w-full object-cover"
                                                        />
                                                    @else
                                                        <x-admin.lucide name="image" class="h-5 w-5 text-outline" />
                                                    @endif
                                                </div>

                                                <div class="min-w-0 flex-1 space-y-1">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        @if ($hasTempIcon)
                                                            <x-admin.badge variant="info">New Icon</x-admin.badge>
                                                            <span class="truncate text-xs text-outline">{{ $tempIcon->getClientOriginalName() }}</span>
                                                        @elseif ($hasSavedIcon)
                                                            <x-admin.badge variant="success">Saved Icon</x-admin.badge>
                                                        @elseif ($pendingIconRemoval)
                                                            <x-admin.badge variant="warning">Pending Removal</x-admin.badge>
                                                        @else
                                                            <span class="text-xs text-outline">No icon uploaded • JPEG, PNG, WebP (max 2 MB)</span>
                                                        @endif
                                                    </div>

                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <label
                                                            for="highlight-icon-input-{{ $rowKey }}"
                                                            class="inline-flex items-center gap-1.5 rounded-control border border-border-strong bg-surface-subtle px-2.5 py-1.5 text-xs font-semibold text-primary hover:border-secondary hover:bg-card transition-colors cursor-pointer"
                                                        >
                                                            <x-admin.lucide name="upload" class="h-3.5 w-3.5 text-secondary" />
                                                            <span>{{ ($hasTempIcon || $hasSavedIcon) ? 'Replace Icon' : 'Upload Icon' }}</span>
                                                            <input
                                                                id="highlight-icon-input-{{ $rowKey }}"
                                                                type="file"
                                                                accept="image/jpeg,image/png,image/webp"
                                                                wire:model="highlightIconUploads.{{ $index }}"
                                                                class="sr-only"
                                                            />
                                                        </label>

                                                        @if ($hasTempIcon || $hasSavedIcon)
                                                            <button
                                                                type="button"
                                                                wire:click="removeHighlightIcon({{ $index }})"
                                                                class="inline-flex items-center gap-1.5 rounded-control border border-border-subtle bg-card px-2.5 py-1.5 text-xs font-semibold text-danger hover:bg-surface-subtle transition-colors cursor-pointer"
                                                            >
                                                                <x-admin.lucide name="trash-2" class="h-3.5 w-3.5" />
                                                                <span>{{ $hasTempIcon ? 'Clear' : 'Remove' }}</span>
                                                            </button>
                                                        @elseif ($pendingIconRemoval)
                                                            <button
                                                                type="button"
                                                                wire:click="restoreHighlightIcon({{ $index }})"
                                                                class="inline-flex items-center gap-1.5 rounded-control border border-border-subtle bg-card px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-surface-subtle transition-colors cursor-pointer"
                                                            >
                                                                <x-admin.lucide name="refresh-cw" class="h-3.5 w-3.5" />
                                                                <span>Keep Existing</span>
                                                            </button>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            <div wire:loading wire:target="highlightIconUploads.{{ $index }}" class="mt-1 text-xs font-medium text-secondary">
                                                Uploading icon preview...
                                            </div>
                                            @error("highlights.{$index}.icon") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endcan

            @can('products.manage-nutrition')
                <!-- Nutrition Information -->
                <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-title-md text-primary">Nutrition Information</h2>
                            <x-admin.badge :variant="$nutrition_approved ? 'success' : 'neutral'">
                                {{ $nutrition_approved ? 'Approved' : 'Not Approved' }}
                            </x-admin.badge>
                        </div>
                        <x-admin.button type="button" variant="secondary" size="sm" icon="add" wire:click="addNutritionFact">
                            Add Nutrition Fact
                        </x-admin.button>
                    </div>
                    <p class="text-body-sm text-outline">Optional nutrition facts with automatic unit assignment (calories in kcal). Editing nutrition values automatically revokes existing approval.</p>

                    <label class="flex items-center justify-between gap-3 rounded-control border border-border-subtle bg-surface-subtle p-3 cursor-pointer">
                        <div>
                            <span class="font-semibold text-primary block">Nutrition Information Approved</span>
                            <span class="text-body-sm text-outline">Only approved products with at least one nutrition fact display nutrition on the customer storefront.</span>
                        </div>
                        <input
                            type="checkbox"
                            wire:model.live="nutrition_approved"
                            class="h-4 w-4 rounded border-border-strong text-secondary"
                        />
                    </label>
                    @error('nutrition_approved')
                        <p class="text-body-sm text-danger font-medium" role="alert">{{ $message }}</p>
                    @enderror

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-admin.select
                            label="Serving Basis (Optional)"
                            name="nutrition_serving_basis"
                            wire:model="nutrition_serving_basis"
                            :options="$servingBasisOptions"
                            placeholder="Not specified"
                        />

                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Internal Source / Verification Note</label>
                            <input
                                type="text"
                                wire:model="nutrition_source_note"
                                placeholder="e.g. Lab test report / USDA reference"
                                class="w-full rounded-control border border-border-strong bg-card px-3 py-2 text-sm text-primary"
                            />
                        </div>
                    </div>

                    @if ($nutritionFacts === [])
                        <p class="text-body-sm text-outline">No nutrition facts added yet. Click "Add Nutrition Fact" to add one.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-border-subtle text-sm">
                                <thead class="bg-surface-subtle text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                                    <tr>
                                        <th class="px-3 py-2">Nutrition</th>
                                        <th class="px-3 py-2">Value</th>
                                        <th class="px-3 py-2">Unit</th>
                                        <th class="px-3 py-2 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border-subtle">
                                    @foreach ($nutritionFacts as $nIndex => $fact)
                                        @php
                                            $selectedType = $fact['nutrition_type'] ?? '';
                                            $autoUnit = $nutritionUnitMap[$selectedType] ?? '—';
                                        @endphp
                                        <tr wire:key="nutrition-row-{{ $nIndex }}">
                                            <td class="px-3 py-2 align-top">
                                                <select
                                                    wire:model.live="nutritionFacts.{{ $nIndex }}.nutrition_type"
                                                    class="w-full rounded-control border border-border-strong bg-card px-3 py-2 text-sm text-primary"
                                                >
                                                    <option value="">Select nutrition...</option>
                                                    @foreach ($nutritionTypeOptions as $typeVal => $typeLabel)
                                                        <option value="{{ $typeVal }}">{{ $typeLabel }}</option>
                                                    @endforeach
                                                </select>
                                                @error("nutritionFacts.{$nIndex}.nutrition_type") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                            </td>
                                            <td class="px-3 py-2 align-top">
                                                <input
                                                    type="number"
                                                    step="0.001"
                                                    min="0"
                                                    wire:model="nutritionFacts.{{ $nIndex }}.value"
                                                    placeholder="e.g. 45"
                                                    class="w-full rounded-control border border-border-strong bg-card px-3 py-2 text-sm text-primary"
                                                />
                                                @error("nutritionFacts.{$nIndex}.value") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                            </td>
                                            <td class="px-3 py-2 align-middle">
                                                <span class="inline-flex rounded-pill bg-surface-subtle px-2.5 py-1 text-xs font-semibold text-primary">
                                                    {{ $autoUnit }}
                                                </span>
                                            </td>
                                            <td class="px-3 py-2 text-right align-middle">
                                                <x-admin.button type="button" variant="secondary" size="sm" wire:click="removeNutritionFact({{ $nIndex }})">
                                                    Remove
                                                </x-admin.button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endcan
        </div>

        <!-- Right Sidebar Column -->
        <div class="lg:col-span-4 space-y-6">
            <!-- Category Assignment (Single Mandatory Category) -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Category Assignment</h2>

                <x-admin.select
                    label="Category"
                    name="category_id"
                    wire:model="category_id"
                    :options="$categoryOptions"
                    placeholder="Select active category..."
                    required
                />
            </div>

            <!-- Cashback -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4" data-testid="product-cashback-card">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Cashback</h2>
                <p class="text-body-sm text-outline">Credited to the customer's wallet after delivery, on the amount actually paid for this item (after coupon discounts).</p>

                <div class="space-y-1.5">
                    <label for="prod_cashback_type" class="block font-label-md text-on-surface font-semibold">Cashback type</label>
                    <select
                        id="prod_cashback_type"
                        wire:model.live="cashback_type"
                        data-testid="product-cashback-type"
                        class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    >
                        @foreach (\App\Enums\ProductCashbackType::options() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('cashback_type')
                        <p class="text-body-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>

                @if ($cashback_type === 'percent')
                    <x-admin.input
                        label="Cashback percent (0 – 100)"
                        name="cashback_percent"
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        wire:model="cashback_percent"
                        placeholder="e.g. 5"
                        data-testid="product-cashback-percent"
                    />
                @elseif ($cashback_type === 'fixed')
                    <x-admin.input
                        label="Cashback per unit (₹)"
                        name="cashback_fixed_rupees"
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="cashback_fixed_rupees"
                        placeholder="e.g. 10"
                        data-testid="product-cashback-fixed"
                    />
                    <p class="text-body-sm text-outline" data-testid="product-cashback-fixed-help">
                        Multiplied by the number of packs ordered, not by weight. Example: 8 packs of 5 kg at ₹5 per unit = 8 × ₹5 = ₹40.
                    </p>
                @endif

                <p class="text-body-sm text-outline" data-testid="product-cashback-destination">Cashback is credited to the customer wallet.</p>
            </div>

            <!-- Status & Visibility -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Storefront Status</h2>

                <div class="space-y-3">
                    <label class="flex items-center justify-between p-3 rounded-control border border-border-subtle bg-surface-subtle cursor-pointer">
                        <div>
                            <span class="font-semibold text-primary block">Live / Active</span>
                            <span class="text-body-sm text-outline">Eligible for customer storefront</span>
                        </div>
                        <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-secondary" />
                    </label>

                    <label class="flex items-center justify-between p-3 rounded-control border border-border-subtle bg-surface-subtle cursor-pointer">
                        <div>
                            <span class="font-semibold text-primary block">Featured Product</span>
                            <span class="text-body-sm text-outline">Highlight on storefront shelves</span>
                        </div>
                        <input type="checkbox" wire:model="is_featured" class="h-4 w-4 rounded border-border-strong text-secondary" />
                    </label>
                </div>
            </div>

            <!-- Form Actions -->
            <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-col gap-2.5">
                <x-admin.button type="submit" variant="primary" icon="save" class="w-full">
                    {{ $productId ? 'Update Product' : 'Save Product' }}
                </x-admin.button>

                @if (! $productId)
                    <x-admin.button type="button" variant="secondary" icon="add_circle" wire:click="save(true)" class="w-full">
                        Save and Add Another
                    </x-admin.button>
                @endif

                <x-admin.button variant="outline" :href="route('admin.products.index')" class="w-full">
                    Cancel
                </x-admin.button>
            </div>
        </div>
    </form>
</div>
