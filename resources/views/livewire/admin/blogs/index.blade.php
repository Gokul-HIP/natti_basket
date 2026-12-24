<div class="space-y-6">
    <x-admin.page-header
        title="Blog"
        subtitle="Publish stories and updates shown on the storefront Latest Blog page."
    >
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2" data-testid="blog-feature-switch">
                <span class="text-xs font-medium text-[var(--nb-text-secondary)]">Blog feature:</span>
                <x-admin.badge :variant="$featureEnabled ? 'success' : 'warning'" data-testid="blog-feature-status">
                    {{ $featureEnabled ? 'Enabled' : 'Disabled' }}
                </x-admin.badge>
                @can('blogs.update')
                    <x-admin.button
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="$dispatch('open-modal', 'blog-feature-toggle-modal')"
                        data-testid="blog-feature-toggle"
                    >
                        {{ $featureEnabled ? 'Disable' : 'Enable' }}
                    </x-admin.button>
                @endcan
            </div>
            @can('blogs.create')
                <x-admin.button href="{{ route('admin.blogs.create') }}" variant="primary" icon="edit_note">
                    Add Blog
                </x-admin.button>
            @endcan
        </div>
    </x-admin.page-header>

    @unless ($featureEnabled)
        <x-admin.card>
            <p class="text-sm text-[var(--nb-text-secondary)]" data-testid="blog-feature-off-note">
                The Blog feature is disabled: the storefront hides "Latest Blog" and the Blog pages return 404.
                Individual blog statuses below are unchanged.
            </p>
        </x-admin.card>
    @endunless

    <x-admin.card>
        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search</label>
        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="Title or slug..."
            data-testid="blog-search"
            class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)] md:max-w-md"
        />
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($blogs->isEmpty())
            <x-admin.empty-state
                icon="edit_note"
                title="No blogs found"
                description="Create a blog post to show it on the storefront."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Blog</th>
                            <th class="px-4 py-3">Published</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($blogs as $blog)
                            <tr class="hover:bg-[var(--nb-surface-muted)]" wire:key="blog-{{ $blog->id }}" data-testid="blog-row-{{ $blog->id }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($blog->primaryImage)
                                            <img src="{{ $blog->primaryImage->adminUrl() }}" alt="" class="h-10 w-10 rounded-lg border border-[var(--nb-border)] object-cover" />
                                        @endif
                                        <div>
                                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $blog->title }}</div>
                                            <div class="text-xs text-[var(--nb-text-secondary)]">/blog/{{ $blog->slug }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    {{ $blog->published_at?->format('d M Y, h:i A') ?? '—' }}
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$blog->is_enabled ? 'success' : 'neutral'">
                                        {{ $blog->is_enabled ? 'Enabled' : 'Disabled' }}
                                    </x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @can('blogs.update')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggle({{ $blog->id }})" data-testid="blog-toggle-{{ $blog->id }}">
                                                {{ $blog->is_enabled ? 'Disable' : 'Enable' }}
                                            </x-admin.button>
                                            <x-admin.button href="{{ route('admin.blogs.edit', $blog) }}" variant="secondary" size="sm">Edit</x-admin.button>
                                        @endcan
                                        <x-admin.button href="{{ route('admin.blogs.preview', $blog) }}" target="_blank" variant="secondary" size="sm">Preview</x-admin.button>
                                        @can('blogs.delete')
                                            <x-admin.button type="button" variant="danger" size="sm" wire:click="delete({{ $blog->id }})" wire:confirm="Delete this blog post? This cannot be undone." data-testid="blog-delete-{{ $blog->id }}">
                                                Delete
                                            </x-admin.button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $blogs->links() }}
            </div>
        @endif
    </x-admin.card>

    {{-- Blog Feature Enable/Disable Confirmation Modal --}}
    @can('blogs.update')
        <x-admin.modal
            name="blog-feature-toggle-modal"
            :title="$featureEnabled ? 'Disable Blog Feature' : 'Enable Blog Feature'"
            maxWidth="md"
        >
            <p class="text-sm text-[var(--nb-text-secondary)]">
                {{ $featureEnabled
                    ? 'Hide the Blog from shoppers? Individual blog posts will keep their own status.'
                    : 'Show the Blog to shoppers again on the storefront?' }}
            </p>
            <x-slot:footer>
                <x-admin.button
                    type="button"
                    variant="secondary"
                    size="sm"
                    @click="$dispatch('close-modal', 'blog-feature-toggle-modal')"
                >
                    Cancel
                </x-admin.button>
                <x-admin.button
                    type="button"
                    :variant="$featureEnabled ? 'danger' : 'primary'"
                    size="sm"
                    wire:click="toggleFeature"
                    wire:loading.attr="disabled"
                    @click="$dispatch('close-modal', 'blog-feature-toggle-modal')"
                    data-testid="blog-feature-confirm"
                >
                    {{ $featureEnabled ? 'Disable Blog' : 'Enable Blog' }}
                </x-admin.button>
            </x-slot:footer>
        </x-admin.modal>
    @endcan
</div>
