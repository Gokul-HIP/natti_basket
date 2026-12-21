@assets
<script>
    window.blogEditor = function (imageUrls) {
        return {
            urls: imageUrls || {},
            uploading: false,
            error: '',
            range: null,
            selected: null,
            init() {
                const editor = this.$refs.editor;
                editor.innerHTML = this.$wire.content || '';
                this.hydrateImages();
                document.addEventListener('selectionchange', () => {
                    if (editor.isConnected) { this.rememberRange(); }
                });
            },
            hydrateImages() {
                this.$refs.editor.querySelectorAll('img[data-blog-image]').forEach((img) => {
                    const url = this.urls[img.getAttribute('data-blog-image')];
                    if (url) { img.src = url; }
                });
            },
            rememberRange() {
                const selection = window.getSelection();
                if (selection.rangeCount && this.$refs.editor.contains(selection.anchorNode)) {
                    this.range = selection.getRangeAt(0).cloneRange();
                }
            },
            sync() {
                const clone = this.$refs.editor.cloneNode(true);
                clone.querySelectorAll('img').forEach((img) => {
                    img.removeAttribute('src');
                    img.removeAttribute('style');
                    img.classList.remove('is-selected');
                    if (! img.getAttribute('class')) { img.removeAttribute('class'); }
                });
                this.$wire.content = clone.innerHTML;
            },
            run(command, value = null) {
                this.$refs.editor.focus();
                document.execCommand(command, false, value);
                this.sync();
            },
            link() {
                const url = window.prompt('Link URL (https://...)');
                if (url) { this.run('createLink', url); }
            },
            chooseImage() {
                this.rememberRange();
                this.$refs.file.click();
            },
            async onFile(event) {
                const file = event.target.files[0];
                event.target.value = '';
                if (! file) { return; }
                this.uploading = true;
                this.error = '';
                try {
                    await new Promise((resolve, reject) => {
                        this.$wire.upload('inlineUpload', file, resolve, () => reject(new Error('Upload failed. Please try again.')));
                    });
                    const result = await this.$wire.storeInlineImage();
                    if (result.error) { throw new Error(result.error); }
                    this.urls[result.id] = result.url;
                    this.insertImage(result.id, result.url);
                } catch (error) {
                    this.error = error.message || 'Upload failed. Please try again.';
                } finally {
                    this.uploading = false;
                }
            },
            insertImage(id, url) {
                const editor = this.$refs.editor;
                const img = document.createElement('img');
                img.setAttribute('data-blog-image', id);
                img.setAttribute('alt', '');
                img.className = 'blog-img-medium';
                img.src = url;

                editor.focus();
                const selection = window.getSelection();
                let range = this.range;
                if (! range || ! editor.contains(range.startContainer)) {
                    range = document.createRange();
                    range.selectNodeContents(editor);
                    range.collapse(false);
                }
                selection.removeAllRanges();
                selection.addRange(range);
                range.deleteContents();
                range.insertNode(img);
                range.setStartAfter(img);
                range.collapse(true);
                selection.removeAllRanges();
                selection.addRange(range);
                this.rememberRange();
                this.sync();
                this.select(img);
            },
            select(img) {
                this.$refs.editor.querySelectorAll('img.is-selected').forEach((el) => el.classList.remove('is-selected'));
                this.selected = img;
                if (img) { img.classList.add('is-selected'); }
            },
            onEditorClick(event) {
                const img = event.target.closest('img[data-blog-image]');
                this.select(img || null);
            },
            setSize(size) {
                if (! this.selected) { return; }
                this.selected.classList.remove('blog-img-small', 'blog-img-medium', 'blog-img-full');
                this.selected.classList.add('blog-img-' + size);
                this.sync();
            },
            setAlt() {
                if (! this.selected) { return; }
                const alt = window.prompt('Describe this image (alt text)', this.selected.getAttribute('alt') || '');
                if (alt !== null) {
                    this.selected.setAttribute('alt', alt);
                    this.sync();
                }
            },
            removeImage() {
                const img = this.selected;
                if (! img) { return; }
                const parent = img.parentElement;
                img.remove();
                if (parent && parent !== this.$refs.editor && parent.tagName === 'P' && ! parent.textContent.trim() && ! parent.querySelector('img,br')) {
                    parent.remove();
                }
                this.selected = null;
                this.sync();
            },
            move(direction) {
                const editor = this.$refs.editor;
                const img = this.selected;
                if (! img) { return; }
                let block = img;
                while (block.parentElement && block.parentElement !== editor) { block = block.parentElement; }
                if (block === img) {
                    const wrapper = document.createElement('p');
                    img.replaceWith(wrapper);
                    wrapper.appendChild(img);
                    block = wrapper;
                } else {
                    const others = [...block.childNodes].filter((node) => node !== img
                        && ! (node.nodeType === 3 && ! node.textContent.trim())
                        && node.nodeName !== 'BR');
                    if (others.length > 0) {
                        const wrapper = document.createElement('p');
                        wrapper.appendChild(img);
                        block.after(wrapper);
                        block = wrapper;
                    }
                }
                const sibling = direction < 0 ? block.previousElementSibling : block.nextElementSibling;
                if (sibling) {
                    if (direction < 0) { sibling.before(block); } else { sibling.after(block); }
                }
                this.sync();
            },
        };
    };
</script>
@endassets

<div class="space-y-6">
    <style>
        [data-testid="blog-editor"] img.is-selected { outline: 3px solid #2563eb; outline-offset: 2px; }
        [data-testid="blog-editor"] img { max-width: 100%; height: auto; cursor: pointer; }
        [data-testid="blog-editor"] img.blog-img-small { width: 33%; }
        [data-testid="blog-editor"] img.blog-img-medium { width: 60%; }
        [data-testid="blog-editor"] img.blog-img-full { width: 100%; }
    </style>

    <x-admin.page-header
        title="{{ $blogId ? 'Edit Blog' : 'Add Blog' }}"
        subtitle="Write a post for the storefront Latest Blog page."
    >
        <x-admin.button href="{{ route('admin.blogs.index') }}" variant="secondary" size="sm">Back to Blog</x-admin.button>
    </x-admin.page-header>

    <form wire:submit="save" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2 min-w-0">
            <x-admin.card title="Post">
                <div class="space-y-4">
                    <x-admin.input label="Title" name="title" wire:model.blur="title" placeholder="e.g. Why seasonal vegetables taste better" required />

                    <x-admin.input label="Slug" name="slug" wire:model="slug" placeholder="auto-generated from the title" />

                    <div>
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Content</label>
                        <div
                            wire:ignore
                            x-data="blogEditor(@js($contentImageUrls))"
                            class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)]"
                            data-testid="blog-editor"
                        >
                            <div class="flex flex-wrap gap-1 border-b border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-2 text-xs">
                                <button type="button" @mousedown.prevent @click="run('bold')" class="rounded px-2 py-1 font-bold hover:bg-[var(--nb-surface)]" title="Bold">B</button>
                                <button type="button" @mousedown.prevent @click="run('italic')" class="rounded px-2 py-1 italic hover:bg-[var(--nb-surface)]" title="Italic">I</button>
                                <button type="button" @mousedown.prevent @click="run('formatBlock', 'h2')" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)]" title="Heading 2">H2</button>
                                <button type="button" @mousedown.prevent @click="run('formatBlock', 'h3')" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)]" title="Heading 3">H3</button>
                                <button type="button" @mousedown.prevent @click="run('formatBlock', 'p')" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)]" title="Paragraph">P</button>
                                <button type="button" @mousedown.prevent @click="run('insertUnorderedList')" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)]" title="Bulleted list">&bull; List</button>
                                <button type="button" @mousedown.prevent @click="run('insertOrderedList')" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)]" title="Numbered list">1. List</button>
                                <button type="button" @mousedown.prevent @click="run('formatBlock', 'blockquote')" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)]" title="Quote">Quote</button>
                                <button type="button" @mousedown.prevent @click="link()" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)]" title="Link">Link</button>
                                <button type="button" @mousedown.prevent @click="chooseImage()" :disabled="uploading" class="rounded px-2 py-1 hover:bg-[var(--nb-surface)] disabled:opacity-50" title="Insert image" data-testid="blog-editor-insert-image">
                                    <span x-show="! uploading">Image</span>
                                    <span x-show="uploading" x-cloak>Uploading&hellip;</span>
                                </button>
                                <input type="file" x-ref="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="onFile($event)" data-testid="blog-editor-file" />
                            </div>

                            <div x-show="selected" x-cloak class="flex flex-wrap items-center gap-1 border-b border-[var(--nb-border)] bg-[var(--nb-surface)] p-2 text-xs" data-testid="blog-editor-image-tools">
                                <span class="mr-1 font-semibold text-[var(--nb-text-secondary)]">Selected image:</span>
                                <button type="button" @click="move(-1)" class="rounded border border-[var(--nb-border)] px-2 py-1 hover:bg-[var(--nb-surface-muted)]">Move up</button>
                                <button type="button" @click="move(1)" class="rounded border border-[var(--nb-border)] px-2 py-1 hover:bg-[var(--nb-surface-muted)]">Move down</button>
                                <button type="button" @click="setSize('small')" class="rounded border border-[var(--nb-border)] px-2 py-1 hover:bg-[var(--nb-surface-muted)]">Small</button>
                                <button type="button" @click="setSize('medium')" class="rounded border border-[var(--nb-border)] px-2 py-1 hover:bg-[var(--nb-surface-muted)]">Medium</button>
                                <button type="button" @click="setSize('full')" class="rounded border border-[var(--nb-border)] px-2 py-1 hover:bg-[var(--nb-surface-muted)]">Full width</button>
                                <button type="button" @click="setAlt()" class="rounded border border-[var(--nb-border)] px-2 py-1 hover:bg-[var(--nb-surface-muted)]">Alt text</button>
                                <button type="button" @click="removeImage()" class="rounded border border-danger px-2 py-1 text-danger hover:bg-[var(--nb-surface-muted)]">Remove</button>
                            </div>

                            <p x-show="error" x-text="error" x-cloak class="px-3 pt-2 text-xs text-danger" data-testid="blog-editor-error"></p>

                            <div
                                x-ref="editor"
                                contenteditable="true"
                                @input="sync()"
                                @blur="sync()"
                                @click="onEditorClick($event)"
                                class="min-h-[16rem] max-w-none space-y-3 overflow-y-auto px-3 py-3 text-sm text-[var(--nb-text-primary)] focus:outline-none [&_h2]:text-xl [&_h2]:font-bold [&_h3]:text-lg [&_h3]:font-semibold [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_blockquote]:border-l-4 [&_blockquote]:pl-3 [&_blockquote]:italic [&_a]:underline"
                            ></div>
                        </div>
                        <p class="mt-1 text-xs text-[var(--nb-text-secondary)]">Allowed formatting: paragraphs, headings, lists, bold, italic, links, quotes, uploaded images and line breaks. Anything else is removed on save. Click an image in the editor to move, resize or remove it.</p>
                        @error('content') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Images">
                <div class="space-y-3" data-testid="blog-featured-images">
                    @if ($featuredImages->isEmpty())
                        <div class="flex h-24 w-full items-center justify-center rounded-lg border border-dashed border-[var(--nb-border)] text-center text-xs text-[var(--nb-text-secondary)]">
                            No images. A placeholder is shown on the storefront.
                        </div>
                    @else
                        <ul class="space-y-2">
                            @foreach ($featuredImages as $image)
                                <li wire:key="featured-{{ $image->id }}" class="flex items-center gap-3 rounded-lg border border-[var(--nb-border)] p-2" data-testid="blog-featured-image-{{ $image->id }}">
                                    <img src="{{ $image->adminUrl() }}" alt="" class="h-14 w-14 shrink-0 rounded-lg object-cover" />
                                    <div class="min-w-0 flex-1 space-y-1">
                                        <div class="truncate text-xs text-[var(--nb-text-secondary)]">{{ $image->original_name ?? 'Image' }}</div>
                                        @if ($primaryImageId === $image->id)
                                            <x-admin.badge variant="success">Primary</x-admin.badge>
                                        @else
                                            <button type="button" wire:click="makePrimary({{ $image->id }})" class="text-xs font-semibold text-[var(--nb-brand-secondary)] hover:underline">Make primary</button>
                                        @endif
                                    </div>
                                    <div class="flex shrink-0 flex-col gap-1">
                                        <button type="button" wire:click="moveFeatured({{ $image->id }}, 'up')" @disabled($loop->first) class="rounded border border-[var(--nb-border)] px-2 py-0.5 text-xs disabled:opacity-40" title="Move up">Up</button>
                                        <button type="button" wire:click="moveFeatured({{ $image->id }}, 'down')" @disabled($loop->last) class="rounded border border-[var(--nb-border)] px-2 py-0.5 text-xs disabled:opacity-40" title="Move down">Down</button>
                                        <button type="button" wire:click="removeFeatured({{ $image->id }})" class="rounded border border-danger px-2 py-0.5 text-xs text-danger" title="Remove">Remove</button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <input type="file" multiple accept="image/jpeg,image/png,image/webp" wire:model="featuredUploads" class="block w-full text-xs text-[var(--nb-text-secondary)]" data-testid="blog-image-input" />
                    <p wire:loading wire:target="featuredUploads" class="text-xs text-[var(--nb-text-secondary)]">Uploading&hellip;</p>
                    <p class="text-xs text-[var(--nb-text-secondary)]">JPEG, PNG or WebP, up to 2 MB each. The primary image is the card image and detail hero; the others form a gallery.</p>
                    @error('featuredUploads') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                    @error('featured_ids') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                </div>
            </x-admin.card>

            <x-admin.card title="Publishing">
                <div class="space-y-4">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Published at</label>
                        <input type="datetime-local" wire:model="published_at" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" data-testid="blog-published-at" />
                        <p class="mt-1 text-xs text-[var(--nb-text-secondary)]">Leave empty to publish immediately when enabled. A future date schedules the post.</p>
                        @error('published_at') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    </div>

                    <label class="flex items-center justify-between gap-3 text-sm text-[var(--nb-text-primary)]">
                        <span>Enabled</span>
                        <x-admin.toggle wire:model="is_enabled" data-testid="blog-enabled-switch" />
                    </label>

                    <div class="flex justify-end">
                        <x-admin.button type="submit" variant="primary">
                            {{ $blogId ? 'Update Blog' : 'Save Blog' }}
                        </x-admin.button>
                    </div>
                </div>
            </x-admin.card>
        </div>
    </form>
</div>
