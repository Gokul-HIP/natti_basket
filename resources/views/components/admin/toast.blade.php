<div
    x-data="{
        toasts: [],
        add(toast) {
            const id = Date.now() + Math.random();
            this.toasts.push({
                id,
                type: toast.type || 'info',
                title: toast.title || 'Operations Notice',
                message: toast.message || '',
            });
            setTimeout(() => this.remove(id), toast.duration || 4500);
        },
        remove(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        }
    }"
    x-on:naati-toast.window="add($event.detail || {})"
    @if (session('toast') || session('naati_toast'))
        x-init="add(@js(session('toast') ?? session('naati_toast')))"
    @endif
    class="fixed bottom-4 right-4 z-50 flex flex-col gap-2 w-full max-w-sm pointer-events-none px-4 sm:px-0"
    aria-live="polite"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-2"
            class="pointer-events-auto rounded-card border border-card-border bg-card p-3.5 shadow-card-hover flex items-start gap-3"
        >
            <span
                class="material-symbols-outlined text-[20px] shrink-0 mt-0.5"
                :class="{
                    'text-secondary': toast.type === 'success' || toast.type === 'info',
                    'text-warning-text': toast.type === 'warning',
                    'text-danger': toast.type === 'error'
                }"
                x-text="toast.type === 'error' ? 'error' : (toast.type === 'warning' ? 'warning' : (toast.type === 'success' ? 'check_circle' : 'info'))"
            ></span>
            <div class="flex-1 min-w-0">
                <p class="font-title-sm text-body-md font-semibold text-primary" x-text="toast.title"></p>
                <p class="font-body-sm text-on-surface-variant mt-0.5" x-show="toast.message" x-text="toast.message"></p>
            </div>
            <button
                type="button"
                @click="remove(toast.id)"
                class="rounded p-0.5 text-outline hover:text-on-surface transition-colors cursor-pointer"
                aria-label="Dismiss notification"
            >
                <span class="material-symbols-outlined text-[16px]">close</span>
            </button>
        </div>
    </template>
</div>
