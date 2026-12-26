<div class="space-y-6">
    <x-admin.page-header
        title="{{ $recipeId ? 'Edit Recipe' : 'Add Recipe' }}"
        subtitle="Create structured recipes with ingredients, preparation steps, and linked products."
    >
        <x-admin.button href="{{ route('admin.recipes.index') }}" variant="secondary" size="sm">Back to Recipes</x-admin.button>
    </x-admin.page-header>

    <form wire:submit="save" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2 min-w-0">
            <x-admin.card title="Recipe Overview">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-admin.input label="Recipe Title" name="title" wire:model="title" placeholder="e.g. Organic Palak Paneer" required />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Short Description</label>
                        <textarea wire:model="short_description" rows="2" placeholder="Wholesome farm-fresh spinach and cottage cheese curry..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                    </div>
                    <x-admin.input label="Prep Time (minutes)" name="prep_time_minutes" type="number" min="0" wire:model="prep_time_minutes" placeholder="15" />
                    <x-admin.input label="Cook Time (minutes)" name="cook_time_minutes" type="number" min="0" wire:model="cook_time_minutes" placeholder="25" />
                    <x-admin.input label="Servings" name="servings" type="number" min="1" wire:model="servings" placeholder="4" />
                    <x-admin.select label="Difficulty (Optional)" name="difficulty" wire:model="difficulty" :options="$difficultyOptions" placeholder="Select difficulty..." />
                    <div class="sm:col-span-2">
                        <x-admin.input label="Tags (comma-separated)" name="tagsInput" wire:model="tagsInput" placeholder="e.g. Vegetarian, High Protein, Quick Meal" />
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="Ingredients">
                <div class="mb-3 flex justify-end">
                    <x-admin.button type="button" variant="secondary" size="sm" icon="add" wire:click="addIngredient">Add Ingredient</x-admin.button>
                </div>
                <div class="space-y-3">
                    @foreach ($ingredients as $iIdx => $ing)
                        <div wire:key="ingredient-{{ $iIdx }}" class="grid grid-cols-1 gap-2 sm:grid-cols-12 sm:items-end">
                            <div class="sm:col-span-5">
                                <label class="mb-1 block text-xs text-[var(--nb-text-secondary)]">Ingredient</label>
                                <input type="text" wire:model="ingredients.{{ $iIdx }}.name" placeholder="e.g. Fresh Spinach" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                                @error("ingredients.{$iIdx}.name") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div class="sm:col-span-3">
                                <label class="mb-1 block text-xs text-[var(--nb-text-secondary)]">Quantity</label>
                                <input type="text" wire:model="ingredients.{{ $iIdx }}.quantity" placeholder="e.g. 250" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-xs text-[var(--nb-text-secondary)]">Unit</label>
                                <input type="text" wire:model="ingredients.{{ $iIdx }}.unit" placeholder="e.g. g" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                            </div>
                            <div class="sm:col-span-2 sm:text-right">
                                <x-admin.button type="button" variant="secondary" size="sm" wire:click="removeIngredient({{ $iIdx }})">Remove</x-admin.button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>

            <x-admin.card title="Preparation Steps">
                <div class="mb-3 flex justify-end">
                    <x-admin.button type="button" variant="secondary" size="sm" icon="add" wire:click="addStep">Add Step</x-admin.button>
                </div>
                <div class="space-y-3">
                    @foreach ($preparationSteps as $sIdx => $stepText)
                        <div wire:key="step-{{ $sIdx }}" class="flex items-start gap-2">
                            <span class="mt-2 text-xs font-bold text-[var(--nb-text-secondary)]">{{ $sIdx + 1 }}.</span>
                            <textarea wire:model="preparationSteps.{{ $sIdx }}" rows="2" placeholder="Describe this preparation step..." class="flex-1 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="removeStep({{ $sIdx }})">Remove</x-admin.button>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Thumbnail">
                <div class="space-y-3">
                    @if ($thumbnailUpload)
                        <img src="{{ $thumbnailUpload->temporaryUrl() }}" alt="Preview" class="h-32 w-full rounded-lg border border-[var(--nb-border)] object-cover" />
                    @elseif ($existingThumbnailPath && ! $removeExistingThumbnail)
                        <img src="{{ route('admin.catalogue.media', ['path' => $existingThumbnailPath], false) }}" alt="{{ $title }}" class="h-32 w-full rounded-lg border border-[var(--nb-border)] object-cover" />
                    @endif

                    <input type="file" accept="image/jpeg,image/png,image/webp" wire:model="thumbnailUpload" class="block w-full text-xs text-[var(--nb-text-secondary)]" />
                    @error('thumbnailUpload') <p class="text-xs text-danger">{{ $message }}</p> @enderror

                    @if (($existingThumbnailPath && ! $removeExistingThumbnail) || $thumbnailUpload)
                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="removeThumbnail">Remove Thumbnail</x-admin.button>
                    @endif
                </div>
            </x-admin.card>

            <x-admin.card title="Linked Products">
                <div class="max-h-60 space-y-2 overflow-y-auto pr-1 text-sm">
                    @foreach ($products as $prod)
                        <label class="flex items-center gap-2 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] px-3 py-2 cursor-pointer">
                            <input
                                type="checkbox"
                                value="{{ $prod->id }}"
                                wire:model="selectedProductIds"
                                class="h-4 w-4 rounded border-[var(--nb-border)] text-[var(--nb-brand-secondary)]"
                            />
                            <span class="truncate text-xs font-medium text-[var(--nb-text-primary)]">{{ $prod->name }} ({{ $prod->sku }})</span>
                        </label>
                    @endforeach
                </div>
                @error('product_ids') <p class="mt-2 text-xs text-danger">{{ $message }}</p> @enderror
            </x-admin.card>

            <x-admin.card title="Publish Status">
                <x-admin.select label="Status" name="status" wire:model="status" :options="$statusOptions" required />

                <div class="mt-4 flex justify-end">
                    <x-admin.button type="submit" variant="primary">
                        {{ $recipeId ? 'Update Recipe' : 'Save Recipe' }}
                    </x-admin.button>
                </div>
            </x-admin.card>
        </div>
    </form>
</div>
