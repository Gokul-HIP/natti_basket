<div class="space-y-6">
    <x-admin.page-header
        title="{{ $recipe->title }}"
        subtitle="{{ $recipe->recipe_code }} • Slug: {{ $recipe->slug }}"
    >
        <div class="flex flex-wrap items-center gap-2">
            @can('recipes.publish')
                @if ($recipe->status->value !== 'published')
                    <x-admin.button type="button" variant="primary" size="sm" wire:click="publish">Publish</x-admin.button>
                @else
                    <x-admin.button type="button" variant="secondary" size="sm" wire:click="unpublish">Unpublish</x-admin.button>
                @endif
            @endcan
            @can('recipes.archive')
                @if ($recipe->status->value !== 'archived')
                    <x-admin.button type="button" variant="secondary" size="sm" wire:click="archive">Archive</x-admin.button>
                @endif
            @endcan
            @can('recipes.update')
                <x-admin.button href="{{ route('admin.recipes.edit', $recipe) }}" variant="secondary" size="sm">Edit</x-admin.button>
            @endcan
            <x-admin.button href="{{ route('admin.recipes.index') }}" variant="secondary" size="sm">Back</x-admin.button>
        </div>
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="Ingredients & Steps">
                <div class="space-y-5 text-sm">
                    @if ($recipe->short_description)
                        <p class="text-[var(--nb-text-secondary)]">{{ $recipe->short_description }}</p>
                    @endif

                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Ingredients</h3>
                        @if (empty($recipe->ingredients))
                            <p class="text-xs text-[var(--nb-text-secondary)]">No ingredients listed.</p>
                        @else
                            <ul class="list-disc space-y-1 pl-5 text-[var(--nb-text-primary)]">
                                @foreach ($recipe->ingredients as $ing)
                                    <li>
                                        <span class="font-medium">{{ $ing['name'] ?? '' }}</span>
                                        @if (! empty($ing['quantity']) || ! empty($ing['unit']))
                                            — {{ trim(($ing['quantity'] ?? '').' '.($ing['unit'] ?? '')) }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Preparation Steps</h3>
                        @if (empty($recipe->preparation_steps))
                            <p class="text-xs text-[var(--nb-text-secondary)]">No preparation steps listed.</p>
                        @else
                            <ol class="list-decimal space-y-2 pl-5 text-[var(--nb-text-primary)]">
                                @foreach ($recipe->preparation_steps as $step)
                                    <li>{{ $step }}</li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                </div>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Metadata">
                <div class="space-y-3 text-sm">
                    @if ($recipe->thumbnail_path)
                        <img src="{{ route('admin.catalogue.media', ['path' => $recipe->thumbnail_path], false) }}" alt="{{ $recipe->title }}" class="h-40 w-full rounded-lg border border-[var(--nb-border)] object-cover" />
                    @endif
                    <div class="flex items-center justify-between">
                        <span class="text-xs text-[var(--nb-text-secondary)]">Status</span>
                        <x-admin.badge :variant="$recipe->status->badgeColor()">{{ $recipe->status->label() }}</x-admin.badge>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-xs text-[var(--nb-text-secondary)]">Prep / Cook</span>
                        <span>{{ $recipe->prep_time_minutes ?? '—' }}m / {{ $recipe->cook_time_minutes ?? '—' }}m</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-xs text-[var(--nb-text-secondary)]">Servings</span>
                        <span>{{ $recipe->servings ?? '—' }}</span>
                    </div>
                    @if (! empty($recipe->tags))
                        <div class="flex flex-wrap gap-1.5 pt-1">
                            @foreach ($recipe->tags as $tag)
                                <x-admin.badge variant="neutral">{{ $tag }}</x-admin.badge>
                            @endforeach
                        </div>
                    @endif
                </div>
            </x-admin.card>

            <x-admin.card title="Linked Products">
                @if ($recipe->products->isEmpty())
                    <p class="text-xs text-[var(--nb-text-secondary)]">No products linked.</p>
                @else
                    <div class="space-y-2 text-xs">
                        @foreach ($recipe->products as $prod)
                            <div class="flex items-center justify-between rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] px-3 py-2">
                                <a href="{{ route('admin.products.show', $prod) }}" class="font-semibold text-[var(--nb-brand-secondary)] hover:underline">
                                    {{ $prod->name }}
                                </a>
                                <span class="text-[var(--nb-text-secondary)]">{{ $prod->sku }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-admin.card>
        </div>
    </div>
</div>
