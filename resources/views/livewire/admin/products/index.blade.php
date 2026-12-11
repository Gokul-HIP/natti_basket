<div class="space-y-6">
    <!-- Page Header (matching screen(3).png, without Bulk Upload) -->
    <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
        <div>
            <nav class="mb-1 flex items-center gap-1.5 text-body-sm text-outline xl:hidden" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <span>Catalogue</span>
                <span>/</span>
                <span class="font-semibold text-primary">Products</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-headline-lg text-primary">Product Catalogue</h1>
                <span class="inline-flex items-center rounded-pill bg-badge-success-bg px-2.5 py-0.5 text-label-sm font-bold uppercase text-badge-success-text">
                    {{ $stats['active'] }} Live SKUs
                </span>
            </div>
            <p class="mt-0.5 font-body-md text-on-surface-variant">
                Manage fresh farm produce, groceries, pricing, and storefront availability.
            </p>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2.5 sm:w-auto [&>*]:w-full sm:[&>*]:w-auto">
            <x-admin.button variant="outline" icon="download" wire:click="exportCsv">
                Export CSV
            </x-admin.button>
            @can('create', \App\Models\Product::class)
                <x-admin.button variant="primary" icon="add_circle" :href="route('admin.products.create')">
                    Add New Product
                </x-admin.button>
            @endcan
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-secondary">
            <div class="flex items-start justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Total Products</span>
                <span class="h-8 w-8 rounded-lg bg-surface-subtle text-secondary flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">inventory_2</span>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-primary font-data-mono">{{ $stats['total'] }}</span>
                <span class="text-body-sm font-semibold text-secondary">Catalogue SKUs</span>
            </div>
            <p class="mt-2 text-body-sm text-on-surface-variant">Produce & grocery items configured</p>
        </div>

        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-secondary">
            <div class="flex items-start justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Active Products</span>
                <span class="h-8 w-8 rounded-lg bg-badge-success-bg text-badge-success-text flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">check_circle</span>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-primary font-data-mono">{{ $stats['active'] }}</span>
                <span class="inline-flex items-center rounded-pill px-2 py-0.5 bg-badge-success-bg text-badge-success-text text-label-sm font-bold">
                    {{ $stats['active_percent'] }}%
                </span>
            </div>
            <p class="mt-2 text-body-sm text-on-surface-variant">Live and eligible for storefront</p>
        </div>

        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-accent">
            <div class="flex items-start justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Featured Products</span>
                <span class="h-8 w-8 rounded-lg bg-badge-warning-bg text-badge-warning-text flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">star</span>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-primary font-data-mono">{{ $stats['featured'] }}</span>
                <span class="text-body-sm font-semibold text-warning-text">Highlighted</span>
            </div>
            <p class="mt-2 text-body-sm text-on-surface-variant">Promoted on storefront shelves</p>
        </div>

        <div class="bg-card rounded-card border border-card-border p-5 shadow-card border-b-3 border-b-danger">
            <div class="flex items-start justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Inactive Products</span>
                <span class="h-8 w-8 rounded-lg bg-badge-danger-bg text-badge-danger-text flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">pause_circle</span>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-danger font-data-mono">{{ $stats['inactive'] }}</span>
                <span class="text-body-sm font-semibold text-danger">Inactive</span>
            </div>
            <p class="mt-2 text-body-sm text-on-surface-variant">Temporarily unavailable on storefront</p>
        </div>
    </div>

    <!-- Search, Filters & Quick Views -->
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card space-y-3">
        <div class="grid grid-cols-1 items-center gap-3 md:grid-cols-6 xl:grid-cols-12">
            <div class="md:col-span-3 xl:col-span-4">
                <x-admin.input
                    wire:model.live.debounce.400ms="search"
                    icon="search"
                    placeholder="Search English name, ಕನ್ನಡ name, or SKU..."
                    aria-label="Search products"
                />
            </div>

            <div class="md:col-span-3 xl:col-span-3">
                <x-admin.select
                    wire:model.live="categoryFilter"
                    :options="$categoryOptions"
                    placeholder="All Categories"
                    icon="category"
                    aria-label="Filter by category"
                />
            </div>

            <div class="md:col-span-2 xl:col-span-2">
                <x-admin.select
                    wire:model.live="statusFilter"
                    :options="[
                        'all' => 'Status: All',
                        'active' => 'Status: Active',
                        'inactive' => 'Status: Inactive',
                        'featured' => 'Featured Only',
                    ]"
                    aria-label="Filter by availability status"
                />
            </div>

            <div class="md:col-span-2 xl:col-span-2">
                <x-admin.select
                    wire:model.live="sortBy"
                    :options="[
                        'latest' => 'Sort: Latest Added',
                        'name_asc' => 'Sort: Name (A–Z)',
                        'category_asc' => 'Sort: Category',
                        'price_asc' => 'Sort: Price Low–High',
                        'price_desc' => 'Sort: Price High–Low',
                    ]"
                    aria-label="Sort products"
                />
            </div>

            <div class="flex justify-end md:col-span-2 xl:col-span-1">
                <x-admin.button
                    variant="outline"
                    size="sm"
                    icon="refresh"
                    wire:click="resetFilters"
                    title="Reset filters"
                    aria-label="Reset filters"
                />
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 pt-1">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold mr-1">Quick Views:</span>
            <button
                type="button"
                wire:click="$set('statusFilter', 'all')"
                class="px-3 py-1 rounded-pill text-body-sm font-semibold transition-colors cursor-pointer {{ $statusFilter === 'all' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface-variant hover:text-primary' }}"
            >
                All Products ({{ $stats['total'] }})
            </button>
            <button
                type="button"
                wire:click="$set('statusFilter', 'active')"
                class="px-3 py-1 rounded-pill text-body-sm font-semibold transition-colors cursor-pointer {{ $statusFilter === 'active' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface-variant hover:text-primary' }}"
            >
                Active Products ({{ $stats['active'] }})
            </button>
            <button
                type="button"
                wire:click="$set('statusFilter', 'inactive')"
                class="px-3 py-1 rounded-pill text-body-sm font-semibold transition-colors cursor-pointer {{ $statusFilter === 'inactive' ? 'bg-primary text-on-primary' : 'bg-surface-subtle text-on-surface-variant hover:text-primary' }}"
            >
                Inactive Products ({{ $stats['inactive'] }})
            </button>
        </div>
    </div>

    <!-- Product Table (8 Required Columns) -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        @if ($products->count() > 0)
            <x-admin.table :headers="['Product', 'SKU', 'Category', 'Unit', 'Selling Price', 'Actual Price', 'Live', 'Actions']">
                @foreach ($products as $product)
                    @php
                        $thumbUrl = $product->primaryImage ? $media->urlFor($product->primaryImage->path) : null;
                        $qtyFormatted = rtrim(rtrim(number_format((float) $product->unit_quantity, 3, '.', ''), '0'), '.');
                        $unitShort = $product->unit_of_measure?->shortLabel() ?? '';
                    @endphp
                    <tr wire:key="prod-row-{{ $product->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="min-w-[240px] px-3 py-3.5">
                            <div class="flex items-center gap-3">
                                @if ($thumbUrl)
                                    <img src="{{ $thumbUrl }}" alt="{{ $product->name }}" class="h-11 w-11 shrink-0 rounded-lg border border-border-subtle object-cover" />
                                @else
                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-border-subtle bg-surface-subtle text-outline">
                                        <span class="material-symbols-outlined text-[20px]">spa</span>
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <a href="{{ route('admin.products.show', $product) }}" class="truncate font-semibold text-primary transition-colors hover:text-secondary">
                                            {{ $product->name }}
                                        </a>
                                        @if ($product->is_featured)
                                            <span class="inline-flex items-center rounded-pill px-1.5 py-0.5 bg-badge-warning-bg text-badge-warning-text text-[10px] font-bold uppercase">Featured</span>
                                        @endif
                                    </div>
                                    @if (! empty($product->name_kn))
                                        <div class="text-body-sm text-on-surface-variant">{{ $product->name_kn }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-3 font-data-mono text-body-sm text-on-surface-variant whitespace-nowrap">
                            {{ $product->sku }}
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <span class="inline-flex items-center rounded-md px-2.5 py-1 bg-badge-success-bg text-badge-success-text text-body-sm font-semibold">
                                {{ $product->category?->name ?? 'Uncategorized' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap text-body-sm font-semibold text-primary">
                            {{ $qtyFormatted }} {{ $unitShort }}
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap font-data-mono font-bold text-primary">
                            ₹{{ number_format($product->selling_price_paise / 100, 2) }}
                            <span class="text-body-sm font-normal text-outline">/ {{ $unitShort }}</span>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap font-data-mono text-body-sm text-outline">
                            @if ($product->actual_price_paise > $product->selling_price_paise)
                                <span class="line-through">₹{{ number_format($product->actual_price_paise / 100, 2) }}</span>
                            @else
                                <span>₹{{ number_format($product->actual_price_paise / 100, 2) }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            @can('toggleStatus', $product)
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $product->is_active ? 'true' : 'false' }}"
                                    aria-label="Toggle live status for {{ $product->name }}"
                                    wire:click="toggleLive({{ $product->id }})"
                                    class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-secondary focus:ring-offset-2 {{ $product->is_active ? 'bg-secondary' : 'bg-border-strong' }}"
                                >
                                    <span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-card shadow-sm transition duration-150 {{ $product->is_active ? 'translate-x-5' : 'translate-x-0' }}"></span>
                                </button>
                            @else
                                <x-admin.badge :variant="$product->is_active ? 'ready' : 'neutral'" :dot="true">
                                    {{ $product->is_active ? 'Active' : 'Inactive' }}
                                </x-admin.badge>
                            @endcan
                        </td>
                        <td class="whitespace-nowrap px-3 py-3.5">
                            <div class="inline-flex items-center gap-1">
                                <a
                                    href="{{ route('admin.products.show', $product) }}"
                                    class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg p-2 text-on-surface-variant transition-colors hover:bg-surface-subtle hover:text-primary"
                                    title="View product details"
                                >
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </a>
                                @can('update', $product)
                                    <a
                                        href="{{ route('admin.products.edit', $product) }}"
                                        class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg p-2 text-on-surface-variant transition-colors hover:bg-surface-subtle hover:text-primary"
                                        title="Edit product"
                                    >
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </a>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            @if ($products->hasPages())
                <div class="px-4 py-3 border-t border-border-subtle">
                    {{ $products->links() }}
                </div>
            @endif
        @else
            <div class="p-8">
                <x-admin.empty-state
                    icon="spa"
                    title="No products found"
                    description="Adjust your search, category, or status filters, or add a new product to the catalogue."
                />
            </div>
        @endif
    </div>
</div>
