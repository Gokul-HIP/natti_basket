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
                Configure bilingual produce details, multiple product images, pricing, and pack units.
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

            <!-- Pricing & Pack Unit -->
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-4">
                <h2 class="font-title-md text-primary border-b border-border-subtle pb-3">Pricing & Unit</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-admin.input
                        label="Selling Price (₹)"
                        name="selling_price_rupees"
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="selling_price_rupees"
                        placeholder="e.g. 38.00"
                        required
                    />
                    <x-admin.input
                        label="Actual Price / MRP (₹)"
                        name="actual_price_rupees"
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="actual_price_rupees"
                        placeholder="e.g. 45.00"
                        required
                    />
                    <x-admin.input
                        label="Pack Quantity"
                        name="unit_quantity"
                        type="number"
                        step="0.001"
                        min="0.001"
                        wire:model="unit_quantity"
                        placeholder="e.g. 1 or 250"
                        required
                    />
                    <x-admin.select
                        label="Unit of Measure"
                        name="unit_of_measure"
                        wire:model="unit_of_measure"
                        :options="$unitOptions"
                        required
                    />
                </div>
            </div>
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
