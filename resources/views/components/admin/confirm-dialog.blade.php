@props([
    'name' => 'confirm-action',
    'title' => 'Confirm Action',
    'message' => 'Are you sure you want to proceed with this action?',
    'confirmLabel' => 'Confirm',
    'cancelLabel' => 'Cancel',
    'variant' => 'danger',
])

<x-admin.modal :name="$name" maxWidth="md" :title="$title">
    <div class="flex items-start gap-3">
        <div class="h-10 w-10 rounded-xl flex items-center justify-center shrink-0 {{ $variant === 'danger' ? 'bg-error-container text-on-error-container' : 'bg-tertiary-fixed text-on-tertiary-fixed' }}">
            <span class="material-symbols-outlined text-[20px]">{{ $variant === 'danger' ? 'warning' : 'help' }}</span>
        </div>
        <div class="space-y-1">
            <p class="font-body-md text-on-surface">{{ $message }}</p>
            @if ($slot->isNotEmpty())
                <div class="text-body-sm text-outline">{{ $slot }}</div>
            @endif
        </div>
    </div>

    <x-slot:footer>
        <x-admin.button variant="outline" size="sm" @click="$dispatch('close-modal', '{{ $name }}')">
            {{ $cancelLabel }}
        </x-admin.button>

        @isset($confirm)
            {{ $confirm }}
        @else
            <x-admin.button :variant="$variant" size="sm" @click="$dispatch('close-modal', '{{ $name }}')">
                {{ $confirmLabel }}
            </x-admin.button>
        @endisset
    </x-slot:footer>
</x-admin.modal>
