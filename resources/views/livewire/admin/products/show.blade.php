<div class="space-y-6">
    @php
        $qtyFormatted = rtrim(rtrim(number_format((float) $product->unit_quantity, 3, '.', ''), '0'), '.');
        $unitShort = $product->unit_of_measure?->shortLabel() ?? '';
    @endphp

    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <span>Catalogue</span>
                <span>/</span>
                <a href="{{ route('admin.products.index') }}" class="hover:text-primary transition-colors">Products</a>
                <span>/</span>
                <span class="font-semibold text-primary font-data-mono">{{ $product->sku }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-headline-lg text-primary">{{ $product->name }}</h1>
                <x-admin.badge :variant="$product->is_active ? 'ready' : 'neutral'" :dot="true">
                    {{ $product->is_active ? 'Live' : 'Inactive' }}
                </x-admin.badge>
                @if ($product->is_featured)
                    <x-admin.badge variant="assigned">Featured</x-admin.badge>
                @endif
            </div>
            @if (! empty($product->name_kn))
                <p class="font-body-md text-on-surface-variant mt-0.5">{{ $product->name_kn }}</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.products.index')">
                Back to Products
            </x-admin.button>
            @can('toggleStatus', $product)
                <x-admin.button
                    :variant="$product->is_active ? 'outline' : 'secondary'"
                    :icon="$product->is_active ? 'pause_circle' : 'play_circle'"
                    wire:click="toggleLive"
                >
                    {{ $product->is_active ? 'Set Inactive' : 'Set Live' }}
                </x-admin.button>
            @endcan
            @can('update', $product)
                <x-admin.button variant="primary" icon="edit" :href="route('admin.products.edit', $product)">
                    Edit Product
                </x-admin.button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Image Gallery Column -->
        <div class="lg:col-span-5 bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
            <div class="aspect-square w-full rounded-card overflow-hidden bg-surface-subtle border border-border-subtle flex items-center justify-center">
                @if ($selectedImagePath)
                    <img src="{{ $media->urlFor($selectedImagePath) }}" alt="{{ $product->name }}" class="h-full w-full object-cover" />
                @else
                    <div class="text-center text-outline p-6">
                        <span class="material-symbols-outlined text-[48px] block mb-2">spa</span>
                        <span class="text-body-sm">No product image uploaded yet</span>
                    </div>
                @endif
            </div>

            @if ($images->count() > 0)
                <div class="grid grid-cols-4 gap-2.5">
                    @foreach ($images as $img)
                        <button
                            type="button"
                            wire:key="detail-thumb-{{ $img->id }}"
                            wire:click="selectImage('{{ $img->path }}')"
                            class="relative aspect-square rounded-lg overflow-hidden border-2 cursor-pointer transition-all {{ $selectedImagePath === $img->path ? 'border-secondary ring-2 ring-secondary/20' : 'border-border-subtle hover:border-border-strong' }}"
                        >
                            <img src="{{ $media->urlFor($img->path) }}" alt="{{ $img->original_name ?? 'Thumbnail' }}" class="h-full w-full object-cover" />
                            @if ($img->is_primary)
                                <span class="absolute bottom-1 left-1 rounded px-1.5 py-0.5 bg-secondary text-on-secondary text-[10px] font-bold">Primary</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Product Details Column -->
        <div class="lg:col-span-7 space-y-6">
            <div class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-5">
                <div class="flex flex-wrap items-baseline justify-between gap-4 border-b border-border-subtle pb-4">
                    <div>
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Selling Price</span>
                        <div class="flex items-baseline gap-3 mt-1">
                            <span class="text-3xl font-bold font-data-mono text-primary">
                                ₹{{ number_format($product->selling_price_paise / 100, 2) }}
                            </span>
                            @if ($product->actual_price_paise > $product->selling_price_paise)
                                <span class="text-lg font-data-mono text-outline line-through">
                                    ₹{{ number_format($product->actual_price_paise / 100, 2) }}
                                </span>
                                <x-admin.badge variant="success">{{ $discountPercent }}% off</x-admin.badge>
                            @endif
                        </div>
                    </div>

                    <div class="text-right">
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Pack Unit</span>
                        <span class="text-lg font-bold text-primary">{{ $qtyFormatted }} {{ $unitShort }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-body-md">
                    <div>
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">SKU</span>
                        <span class="font-data-mono font-semibold text-primary">{{ $product->sku }}</span>
                    </div>
                    <div>
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block">Category</span>
                        <span class="inline-flex items-center rounded-md px-2.5 py-0.5 bg-badge-success-bg text-badge-success-text text-body-sm font-semibold mt-1">
                            {{ $product->category?->name ?? 'Uncategorized' }}
                        </span>
                    </div>
                </div>

                @if (! empty($product->short_description))
                    <div class="pt-2 border-t border-border-subtle">
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Short Description</span>
                        <p class="text-body-md text-on-surface">{{ $product->short_description }}</p>
                    </div>
                @endif

                @if (! empty($product->description))
                    <div class="pt-2 border-t border-border-subtle">
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Product Description</span>
                        <p class="text-body-md text-on-surface-variant whitespace-pre-line">{{ $product->description }}</p>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Phase 9: Highlights, Nutrition, Agronomist Verification & Recipes --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-admin.card title="Product Highlights">
            @if ($product->highlights->isEmpty())
                <p class="text-body-sm text-outline">No product highlights configured.</p>
            @else
                <div class="space-y-3">
                    @foreach ($product->highlights as $highlight)
                        <div class="flex items-start justify-between gap-3 rounded-control border border-border-subtle bg-surface-subtle p-3">
                            <div class="flex items-start gap-3">
                                @if ($highlight->icon_path)
                                    <img src="{{ route('admin.catalogue.media', ['path' => $highlight->icon_path], false) }}" alt="{{ $highlight->title }}" class="h-9 w-9 rounded-control border border-border-subtle object-cover shrink-0" />
                                @endif
                                <div>
                                    <div class="font-semibold text-primary">{{ $highlight->title }}</div>
                                    @if ($highlight->description)
                                        <div class="text-body-sm text-on-surface-variant">{{ $highlight->description }}</div>
                                    @endif
                                </div>
                            </div>
                            <x-admin.badge :variant="$highlight->is_active ? 'success' : 'neutral'">
                                {{ $highlight->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.card>

        <x-admin.card title="Nutrition Information">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <x-admin.badge :variant="$product->nutrition_approved ? 'success' : 'neutral'">
                    {{ $product->nutrition_approved ? 'Approved' : 'Not Approved' }}
                </x-admin.badge>
                @if ($product->hasApprovedNutrition())
                    <span class="text-xs text-outline">Eligible for customer display</span>
                @else
                    <span class="text-xs text-outline">Hidden from customer display</span>
                @endif
            </div>
            @if ($product->nutritionFacts->isEmpty())
                <p class="text-body-sm text-outline">No nutrition facts recorded.</p>
            @else
                <div class="space-y-3">
                    @if ($product->nutrition_serving_basis)
                        <div class="text-body-sm text-on-surface-variant">
                            Serving Basis: <strong class="text-primary">{{ $product->nutrition_serving_basis->label() }}</strong>
                        </div>
                    @endif
                    <div class="divide-y divide-border-subtle rounded-control border border-border-subtle">
                        @foreach ($product->nutritionFacts as $fact)
                            <div class="flex items-center justify-between px-3 py-2 text-sm">
                                <span class="font-medium text-primary">{{ $fact->nutrition_type->label() }}</span>
                                <span class="font-semibold text-primary">{{ $fact->formattedValue() }} {{ $fact->unit }}</span>
                            </div>
                        @endforeach
                    </div>
                    @if ($product->nutrition_source_note)
                        <p class="text-xs text-outline">Source Note: {{ $product->nutrition_source_note }}</p>
                    @endif
                </div>
            @endif
        </x-admin.card>

        <x-admin.card title="Agronomist Verification">
            @php
                $qualifiedVerification = $product->qualifiedAgronomistVerification();
                $currentVerification = $product->currentVerification;
            @endphp
            @if ($qualifiedVerification !== null)
                <div class="space-y-3">
                    <x-admin.badge variant="success">Checked by a Qualified Agronomist</x-admin.badge>
                    <div class="flex items-center gap-3">
                        @php $agroPhotoUrl = $qualifiedVerification->agronomist->photo_url; @endphp
                        <div class="relative flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border-subtle bg-[var(--nb-surface-muted)] text-[var(--nb-text-secondary)]">
                            @if ($agroPhotoUrl)
                                <img
                                    src="{{ $agroPhotoUrl }}"
                                    alt="{{ $qualifiedVerification->agronomist->name }}"
                                    class="h-full w-full object-cover"
                                    onerror="console.warn('Failed to load agronomist photo:', this.src);this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');"
                                />
                                <span class="hidden flex h-full w-full items-center justify-center">
                                    <x-admin.lucide name="user-round" class="h-6 w-6" />
                                </span>
                            @else
                                <x-admin.lucide name="user-round" class="h-6 w-6" />
                            @endif
                        </div>
                        <div>
                            <div class="font-semibold text-primary">{{ $qualifiedVerification->agronomist->name }}</div>
                            <div class="text-body-sm text-on-surface-variant">{{ $qualifiedVerification->agronomist->qualification }}</div>
                            @if ($qualifiedVerification->verified_at)
                                <div class="text-xs text-outline">Verified: {{ $qualifiedVerification->verified_at->format('d M Y') }}</div>
                            @endif
                        </div>
                    </div>
                    @if ($qualifiedVerification->agronomist->short_bio)
                        <p class="text-body-sm text-on-surface-variant">{{ $qualifiedVerification->agronomist->short_bio }}</p>
                    @endif
                </div>
            @elseif ($currentVerification !== null)
                <div class="space-y-2 text-sm">
                    <x-admin.badge :variant="$currentVerification->status->badgeColor()">{{ $currentVerification->status->label() }}</x-admin.badge>
                    <p class="text-body-sm text-outline">
                        Not displayed on customer storefront (requires an active agronomist and Verified status).
                    </p>
                </div>
            @else
                <p class="text-body-sm text-outline">No agronomist verification recorded.</p>
            @endif
        </x-admin.card>

        <x-admin.card title="Related Recipes">
            @if ($product->recipes->isEmpty())
                <p class="text-body-sm text-outline">No recipes linked to this product.</p>
            @else
                <div class="space-y-2">
                    @foreach ($product->recipes as $recipe)
                        <div class="flex items-center justify-between rounded-control border border-border-subtle bg-surface-subtle px-3 py-2 text-sm">
                            <a href="{{ route('admin.recipes.show', $recipe) }}" class="font-semibold text-secondary hover:underline">
                                {{ $recipe->title }}
                            </a>
                            <x-admin.badge :variant="$recipe->status->badgeColor()">{{ $recipe->status->label() }}</x-admin.badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.card>
    </div>
</div>
