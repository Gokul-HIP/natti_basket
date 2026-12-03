<div class="space-y-6">
    <!-- Page Header (matching screen(4).png) -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-1.5 text-body-sm text-outline mb-1" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Home</a>
                <span>/</span>
                <span>Catalogue</span>
                <span>/</span>
                <span class="font-semibold text-primary">Categories</span>
            </nav>
            <h1 class="font-headline-lg text-primary">Category Management</h1>
            <p class="font-body-md text-on-surface-variant mt-0.5">
                Organize farm produce and grocery hierarchy, display sequences, and category statuses.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @can('reorder', \App\Models\Category::class)
                <x-admin.button
                    :variant="$reorderMode ? 'secondary' : 'outline'"
                    icon="drag_indicator"
                    wire:click="toggleReorderMode"
                >
                    {{ $reorderMode ? 'Done Reordering' : 'Reorder Categories' }}
                </x-admin.button>
            @endcan
            @can('create', \App\Models\Category::class)
                <x-admin.button variant="primary" icon="add_circle" wire:click="openCreateModal">
                    Add Category
                </x-admin.button>
            @endcan
        </div>
    </div>

    <!-- Summary Cards (3-column layout matching screen(4).png) -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-col justify-between">
            <div class="flex items-start justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Total Categories</span>
                <span class="h-8 w-8 rounded-lg bg-surface-subtle text-secondary flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">category</span>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-primary font-data-mono">{{ $stats['active'] }}</span>
                <span class="text-body-sm font-semibold text-secondary">Active Categories</span>
                <span class="text-body-sm text-outline">({{ $stats['total'] }} total)</span>
            </div>
            <div class="mt-3 flex items-center gap-1.5 text-body-sm text-on-surface-variant">
                <span class="material-symbols-outlined text-[15px] text-secondary">check_circle</span>
                <span>{{ $stats['root_count'] }} root taxonomy nodes active</span>
            </div>
        </div>

        <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-col justify-between">
            <div class="flex items-start justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Featured in Storefront</span>
                <span class="h-8 w-8 rounded-lg bg-surface-subtle text-secondary flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">stars</span>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-primary font-data-mono">{{ $stats['featured'] }}</span>
                <span class="text-body-sm font-semibold text-secondary">Featured in Storefront</span>
            </div>
            <div class="mt-3 flex items-center gap-1.5 text-body-sm text-on-surface-variant">
                <span class="material-symbols-outlined text-[15px] text-outline">storefront</span>
                <span>Promoted on storefront hero shelf</span>
            </div>
        </div>

        <div class="bg-card rounded-card border border-card-border p-5 shadow-card flex flex-col justify-between">
            <div class="flex items-start justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Products Assigned</span>
                <span class="h-8 w-8 rounded-lg bg-surface-subtle text-secondary flex items-center justify-center">
                    <span class="material-symbols-outlined text-[18px]">inventory_2</span>
                </span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="text-3xl font-bold text-primary font-data-mono">{{ $stats['assigned_products'] }}</span>
                <span class="text-body-sm font-semibold text-secondary">Products Mapped</span>
            </div>
            <div class="mt-3 flex items-center gap-1.5 text-body-sm text-on-surface-variant">
                <span class="material-symbols-outlined text-[15px] text-outline">sync_alt</span>
                <span>Avg. {{ $stats['avg_per_node'] }} items per category node</span>
            </div>
        </div>
    </div>

    <!-- Table Card -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <!-- Toolbar -->
        <div class="p-4 border-b border-border-subtle flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3 flex-1">
                <div class="w-full sm:max-w-xs">
                    <x-admin.input
                        wire:model.live.debounce.400ms="search"
                        icon="search"
                        placeholder="Search English or ಕನ್ನಡ name..."
                        aria-label="Search categories"
                    />
                </div>

                <div class="inline-flex items-center rounded-control bg-surface-subtle p-1 border border-border-subtle self-start">
                    <button
                        type="button"
                        wire:click="$set('statusFilter', 'all')"
                        class="px-3 py-1 rounded-md text-body-sm font-semibold transition-colors cursor-pointer {{ $statusFilter === 'all' ? 'bg-card text-primary shadow-xs' : 'text-on-surface-variant hover:text-primary' }}"
                    >
                        All ({{ $stats['total'] }})
                    </button>
                    <button
                        type="button"
                        wire:click="$set('statusFilter', 'active')"
                        class="px-3 py-1 rounded-md text-body-sm font-semibold transition-colors cursor-pointer {{ $statusFilter === 'active' ? 'bg-card text-primary shadow-xs' : 'text-on-surface-variant hover:text-primary' }}"
                    >
                        Active ({{ $stats['active'] }})
                    </button>
                    <button
                        type="button"
                        wire:click="$set('statusFilter', 'inactive')"
                        class="px-3 py-1 rounded-md text-body-sm font-semibold transition-colors cursor-pointer {{ $statusFilter === 'inactive' ? 'bg-card text-primary shadow-xs' : 'text-on-surface-variant hover:text-primary' }}"
                    >
                        Inactive ({{ $stats['inactive'] }})
                    </button>
                </div>
            </div>

            <div class="flex items-center gap-2 self-start lg:self-auto">
                <span class="font-label-sm uppercase tracking-wider text-outline font-semibold">Hierarchy:</span>
                <div class="w-44">
                    <x-admin.select
                        wire:model.live="hierarchyFilter"
                        :options="[
                            'all' => 'All Nodes (' . $stats['total'] . ')',
                            'root' => 'Root Nodes (' . $stats['root_count'] . ')',
                            'sub' => 'Subcategories',
                        ]"
                        aria-label="Filter hierarchy level"
                    />
                </div>
            </div>
        </div>

        @if ($categories->count() > 0)
            <x-admin.table :headers="['Seq', 'Image', 'Category (English / ಕನ್ನಡ)', 'Product Count', 'Priority', 'Visibility', 'Actions']">
                @foreach ($categories as $category)
                    @php
                        $imgUrl = $media->urlFor($category->image_path);
                    @endphp
                    <tr wire:key="cat-row-{{ $category->id }}" class="hover:bg-surface-container-low/40 transition-colors">
                        <td class="py-3.5 px-3 whitespace-nowrap font-data-mono text-body-sm text-outline">
                            <div class="flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[16px] text-outline">drag_handle</span>
                                <span>{{ str_pad((string) $category->display_order, 2, '0', STR_PAD_LEFT) }}</span>
                                @if ($reorderMode)
                                    @can('reorder', \App\Models\Category::class)
                                        <div class="inline-flex items-center gap-0.5 ml-1">
                                            <button type="button" wire:click="moveOrder({{ $category->id }}, 'up')" class="p-0.5 rounded hover:bg-surface-subtle text-primary cursor-pointer" title="Move Up">
                                                <span class="material-symbols-outlined text-[16px]">arrow_upward</span>
                                            </button>
                                            <button type="button" wire:click="moveOrder({{ $category->id }}, 'down')" class="p-0.5 rounded hover:bg-surface-subtle text-primary cursor-pointer" title="Move Down">
                                                <span class="material-symbols-outlined text-[16px]">arrow_downward</span>
                                            </button>
                                        </div>
                                    @endcan
                                @endif
                            </div>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            @if ($imgUrl)
                                <img src="{{ $imgUrl }}" alt="{{ $category->name }}" class="h-11 w-11 rounded-lg object-cover border border-border-subtle" />
                            @else
                                <div class="h-11 w-11 rounded-lg bg-surface-subtle border border-border-subtle flex items-center justify-center text-outline">
                                    <span class="material-symbols-outlined text-[20px]">eco</span>
                                </div>
                            @endif
                        </td>
                        <td class="py-3.5 px-3">
                            <div style="padding-left: {{ $category->depth * 16 }}px">
                                <div class="flex items-center gap-2 flex-wrap">
                                    @if ($category->depth > 0)
                                        <span class="text-outline font-data-mono text-xs">└─</span>
                                    @endif
                                    <span class="font-semibold text-primary">{{ $category->name }}</span>
                                    @if ($category->is_featured)
                                        <x-admin.badge variant="assigned">Featured</x-admin.badge>
                                    @endif
                                </div>
                                @if (! empty($category->name_kn))
                                    <div class="text-body-sm text-on-surface-variant mt-0.5">{{ $category->name_kn }}</div>
                                @endif
                                <div class="text-[11px] font-data-mono uppercase tracking-wide text-outline mt-0.5">
                                    {{ $category->parent ? 'SUB OF ' . $category->parent->name : 'ROOT NODE' }} • SLUG: /{{ $category->slug }}
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5 rounded-pill px-2.5 py-1 bg-surface-subtle border border-border-subtle text-body-sm font-semibold text-primary">
                                <span class="material-symbols-outlined text-[14px] text-secondary">spa</span>
                                {{ $category->products_count }} {{ Str::plural('SKU', $category->products_count) }}
                            </span>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <span class="inline-flex items-center rounded-pill px-2.5 py-1 bg-badge-success-bg text-badge-success-text text-label-sm font-bold uppercase">
                                Priority {{ $category->display_order }}
                            </span>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap">
                            <x-admin.badge :variant="$category->is_active ? 'ready' : 'neutral'" :dot="true">
                                {{ $category->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </td>
                        <td class="py-3.5 px-3 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1">
                                @can('update', $category)
                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $category->id }})"
                                        class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle transition-colors cursor-pointer"
                                        title="Edit category"
                                    >
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </button>
                                @endcan
                                <button
                                    type="button"
                                    wire:click="openViewModal({{ $category->id }})"
                                    class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle transition-colors cursor-pointer"
                                    title="View details"
                                >
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </button>
                                @can('toggleStatus', $category)
                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $category->id }})"
                                        class="p-1.5 rounded-lg text-on-surface-variant hover:text-primary hover:bg-surface-subtle transition-colors cursor-pointer"
                                        title="{{ $category->is_active ? 'Deactivate category' : 'Activate category' }}"
                                    >
                                        <span class="material-symbols-outlined text-[20px] {{ $category->is_active ? 'text-secondary' : 'text-outline' }}">
                                            {{ $category->is_active ? 'toggle_on' : 'toggle_off' }}
                                        </span>
                                    </button>
                                @endcan
                                @can('delete', $category)
                                    @if ($category->children_count === 0 && $category->products_count === 0)
                                        <button
                                            type="button"
                                            wire:click="deleteCategory({{ $category->id }})"
                                            class="p-1.5 rounded-lg text-danger hover:bg-badge-danger-bg transition-colors cursor-pointer"
                                            title="Delete unused category"
                                        >
                                            <span class="material-symbols-outlined text-[18px]">delete</span>
                                        </button>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            @if ($categories->hasPages())
                <div class="px-4 py-3 border-t border-border-subtle">
                    {{ $categories->links() }}
                </div>
            @endif
        @else
            <div class="p-8">
                <x-admin.empty-state
                    icon="category"
                    title="No categories found"
                    description="Create a produce or grocery category to start building your catalogue."
                />
            </div>
        @endif
    </div>

    <!-- Add / Edit Category Modal -->
    <x-admin.modal name="category-form-modal" :title="$editingCategoryId ? 'Edit Category' : 'Add Category'" maxWidth="xl">
        <form wire:submit="save" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-admin.input label="Category Name (English)" name="name" wire:model.live.debounce.200ms="name" placeholder="e.g. Fresh Vegetables" required />
                <x-admin.input label="Category Name (Kannada)" name="name_kn" wire:model="name_kn" placeholder="e.g. ತಾಜಾ ತರಕಾರಿಗಳು" />
                <x-admin.input label="Slug" name="slug" wire:model="slug" placeholder="auto-generated-from-name" />
                <x-admin.select
                    label="Parent Category"
                    name="parent_id"
                    wire:model="parent_id"
                    :options="$parentOptions"
                    placeholder="None (Root Category)"
                    icon="account_tree"
                />
                <x-admin.input label="Display Order" name="display_order" type="number" min="1" wire:model="display_order" required />

                <div class="flex items-end gap-5 pb-2">
                    <label class="inline-flex items-center gap-2 text-body-sm cursor-pointer">
                        <input type="checkbox" wire:model="is_featured" class="h-4 w-4 rounded border-border-strong text-secondary" />
                        <span>Featured in Storefront</span>
                    </label>
                    <label class="inline-flex items-center gap-2 text-body-sm cursor-pointer">
                        <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-border-strong text-secondary" />
                        <span>Active</span>
                    </label>
                </div>

                <!-- Category Image Upload -->
                <div class="sm:col-span-2 space-y-2">
                    <label class="block font-label-md text-on-surface font-semibold">Category Image (JPEG, PNG, WebP — max 2 MB)</label>
                    <div class="flex flex-wrap items-center gap-4 p-3 rounded-control border border-border-subtle bg-surface-subtle">
                        @if ($imageUpload && method_exists($imageUpload, 'isPreviewable') && $imageUpload->isPreviewable())
                            <div class="relative">
                                <img src="{{ $imageUpload->temporaryUrl() }}" alt="Preview" class="h-16 w-16 rounded-lg object-cover border border-secondary" />
                                <button type="button" wire:click="clearUploadedImage" class="absolute -top-2 -right-2 h-5 w-5 rounded-full bg-danger text-on-error flex items-center justify-center text-xs cursor-pointer" title="Remove selected image">×</button>
                            </div>
                        @elseif ($existingImagePath && ! $removeExistingImage)
                            <div class="relative">
                                <img src="{{ $media->urlFor($existingImagePath) }}" alt="Current Category Image" class="h-16 w-16 rounded-lg object-cover border border-border-strong" />
                                <button type="button" wire:click="markRemoveExistingImage" class="absolute -top-2 -right-2 h-5 w-5 rounded-full bg-danger text-on-error flex items-center justify-center text-xs cursor-pointer" title="Remove existing image">×</button>
                            </div>
                        @else
                            <div class="h-16 w-16 rounded-lg bg-card border border-dashed border-border-strong flex items-center justify-center text-outline">
                                <span class="material-symbols-outlined text-[24px]">add_photo_alternate</span>
                            </div>
                        @endif

                        <div class="flex-1 min-w-[200px]">
                            <input
                                type="file"
                                wire:model="imageUpload"
                                accept="image/jpeg,image/png,image/webp"
                                class="block w-full text-body-sm text-on-surface-variant file:mr-3 file:py-1.5 file:px-3 file:rounded-control file:border file:border-btn-outline-border file:bg-card file:text-primary file:font-semibold hover:file:bg-surface-subtle cursor-pointer"
                            />
                            <div wire:loading wire:target="imageUpload" class="text-body-sm text-secondary mt-1">Uploading & validating preview...</div>
                            @error('imageUpload')
                                <p class="text-body-sm text-danger mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="sm:col-span-2 space-y-1.5">
                    <label for="cat_desc" class="block font-label-md text-on-surface font-semibold">Description</label>
                    <textarea
                        id="cat_desc"
                        wire:model="description"
                        rows="3"
                        class="w-full rounded-control border border-input-border bg-input-bg px-3.5 py-2 text-body-md text-input-text focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    ></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-border-subtle">
                <x-admin.button type="button" variant="outline" @click="$dispatch('close-modal', 'category-form-modal')">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" icon="save">
                    {{ $editingCategoryId ? 'Update Category' : 'Save Category' }}
                </x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <!-- View Category Details Modal -->
    <x-admin.modal name="category-view-modal" title="Category Details" maxWidth="md">
        @if ($viewingCategory)
            <div class="space-y-4">
                <div class="flex items-center gap-4">
                    @if (! empty($viewingCategory->image_path))
                        <img src="{{ $media->urlFor($viewingCategory->image_path) }}" alt="{{ $viewingCategory->name }}" class="h-16 w-16 rounded-lg object-cover border border-border-subtle" />
                    @else
                        <div class="h-16 w-16 rounded-lg bg-surface-subtle border border-border-subtle flex items-center justify-center text-outline">
                            <span class="material-symbols-outlined text-[28px]">eco</span>
                        </div>
                    @endif
                    <div>
                        <h4 class="font-title-md text-primary">{{ $viewingCategory->name }}</h4>
                        @if (! empty($viewingCategory->name_kn))
                            <p class="text-body-md text-on-surface-variant">{{ $viewingCategory->name_kn }}</p>
                        @endif
                        <p class="text-body-sm font-data-mono text-outline">/{{ $viewingCategory->slug }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 p-3 rounded-control bg-surface-subtle border border-border-subtle text-body-sm">
                    <div>
                        <span class="text-outline block">Visibility</span>
                        <span class="font-semibold text-primary">{{ $viewingCategory->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                    <div>
                        <span class="text-outline block">Storefront Featured</span>
                        <span class="font-semibold text-primary">{{ $viewingCategory->is_featured ? 'Yes (Featured)' : 'No' }}</span>
                    </div>
                    <div>
                        <span class="text-outline block">Display Priority</span>
                        <span class="font-semibold text-primary">Priority {{ $viewingCategory->display_order }}</span>
                    </div>
                    <div>
                        <span class="text-outline block">Assigned Products</span>
                        <span class="font-semibold text-primary">{{ $viewingCategory->products_count ?? 0 }} SKUs</span>
                    </div>
                </div>

                @if (! empty($viewingCategory->description))
                    <div>
                        <span class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Description</span>
                        <p class="text-body-md text-on-surface">{{ $viewingCategory->description }}</p>
                    </div>
                @endif
            </div>
        @endif
        <x-slot:footer>
            <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', 'category-view-modal')">Close</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
