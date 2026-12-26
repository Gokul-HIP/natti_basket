<div class="space-y-6">
    <x-admin.page-header
        title="Recipes"
        subtitle="Manage culinary recipes, ingredients, preparation steps, and product links."
    >
        @can('recipes.create')
            <x-admin.button href="{{ route('admin.recipes.create') }}" variant="primary" icon="menu_book">
                Add Recipe
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Title, recipe code, slug..."
                    class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Publish Status</label>
                <select wire:model.live="status" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Statuses</option>
                    @foreach ($statusOptions as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($recipes->isEmpty())
            <x-admin.empty-state
                icon="menu_book"
                title="No recipes found"
                description="Create a recipe and link relevant {{ brand()->name() }} products."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Recipe</th>
                            <th class="px-4 py-3">Time & Servings</th>
                            <th class="px-4 py-3">Linked Products</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($recipes as $recipe)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($recipe->thumbnail_path)
                                            <img src="{{ route('admin.catalogue.media', ['path' => $recipe->thumbnail_path], false) }}" alt="{{ $recipe->title }}" class="h-10 w-10 rounded-lg border border-[var(--nb-border)] object-cover" />
                                        @endif
                                        <div>
                                            <a href="{{ route('admin.recipes.show', $recipe) }}" class="font-semibold text-[var(--nb-brand-secondary)] hover:underline">
                                                {{ $recipe->title }}
                                            </a>
                                            <div class="text-xs text-[var(--nb-text-secondary)]">{{ $recipe->recipe_code }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    <div>Prep: {{ $recipe->prep_time_minutes ?? '—' }}m • Cook: {{ $recipe->cook_time_minutes ?? '—' }}m</div>
                                    <div>Servings: {{ $recipe->servings ?? '—' }}{{ $recipe->difficulty ? ' • '.$recipe->difficulty->label() : '' }}</div>
                                </td>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">
                                    {{ $recipe->products_count }}
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$recipe->status->badgeColor()">{{ $recipe->status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @can('recipes.publish')
                                            @if ($recipe->status->value !== 'published')
                                                <x-admin.button type="button" variant="secondary" size="sm" wire:click="publish({{ $recipe->id }})">Publish</x-admin.button>
                                            @else
                                                <x-admin.button type="button" variant="secondary" size="sm" wire:click="unpublish({{ $recipe->id }})">Unpublish</x-admin.button>
                                            @endif
                                        @endcan
                                        @can('recipes.archive')
                                            @if ($recipe->status->value !== 'archived')
                                                <x-admin.button type="button" variant="secondary" size="sm" wire:click="archive({{ $recipe->id }})">Archive</x-admin.button>
                                            @endif
                                        @endcan
                                        @can('recipes.update')
                                            <x-admin.button href="{{ route('admin.recipes.edit', $recipe) }}" variant="secondary" size="sm">Edit</x-admin.button>
                                        @endcan
                                        <x-admin.button href="{{ route('admin.recipes.show', $recipe) }}" variant="primary" size="sm">View</x-admin.button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $recipes->links() }}
            </div>
        @endif
    </x-admin.card>
</div>
