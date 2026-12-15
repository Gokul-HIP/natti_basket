@props([
    'id',
    'placeholder' => 'Select',
    'options' => [],
    'disabled' => false,
    'invalid' => false,
    'testId' => null,
])
@php
    /** @var list<array{id: int|string, label: string}> $normalized */
    $normalized = collect($options)
        ->map(static function (array $option): array {
            return [
                'id' => $option['id'] ?? $option['value'] ?? '',
                'label' => (string) ($option['label'] ?? $option['name'] ?? ''),
            ];
        })
        ->values()
        ->all();
@endphp
<div
    {{ $attributes->whereDoesntStartWith('wire:model')->class([
        'storefront-select',
        'is-disabled' => $disabled,
        'is-invalid' => $invalid,
    ]) }}
    x-data="{
        open: false,
        options: {{ \Illuminate\Support\Js::from($normalized) }},
        value: @entangle($attributes->wire('model')).live,
        disabled: {{ $disabled ? 'true' : 'false' }},
        placeholder: {{ \Illuminate\Support\Js::from($placeholder) }},
        get label() {
            const match = this.options.find((option) => String(option.id) === String(this.value ?? ''));
            return match ? match.label : this.placeholder;
        },
        get hasValue() {
            return this.value !== null && this.value !== undefined && String(this.value) !== '';
        },
        normalize(id) {
            if (id === null || id === undefined || id === '') {
                return null;
            }
            const asNumber = Number(id);
            return Number.isNaN(asNumber) ? id : asNumber;
        },
        toggle() {
            if (this.disabled || this.$el.classList.contains('is-loading')) {
                return;
            }
            this.open = ! this.open;
            if (this.open) {
                this.$nextTick(() => this.$refs.list?.focus({ preventScroll: true }));
            }
        },
        choose(id) {
            if (this.disabled || this.$el.classList.contains('is-loading')) {
                return;
            }
            this.value = this.normalize(id);
            this.open = false;
            this.$refs.trigger?.focus({ preventScroll: true });
        },
        onKeydown(event) {
            if (this.disabled || this.$el.classList.contains('is-loading')) {
                return;
            }
            if (event.key === 'Escape') {
                this.open = false;
                return;
            }
            if ((event.key === 'Enter' || event.key === ' ') && ! this.open) {
                event.preventDefault();
                this.toggle();
                return;
            }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (! this.open) {
                    this.open = true;
                    return;
                }
                const items = [...(this.$refs.list?.querySelectorAll('[data-option]') ?? [])];
                if (items.length === 0) {
                    return;
                }
                const current = items.indexOf(document.activeElement);
                const delta = event.key === 'ArrowDown' ? 1 : -1;
                const next = items[(Math.max(current, 0) + delta + items.length) % items.length]
                    ?? items[0];
                next?.focus({ preventScroll: true });
            }
        },
    }"
    x-bind:class="{ 'is-open': open }"
    @keydown.escape.window="open = false"
    @click.outside="open = false"
>
    <button
        type="button"
        id="{{ $id }}"
        class="storefront-select__trigger"
        x-ref="trigger"
        @click="toggle()"
        @keydown="onKeydown($event)"
        :aria-expanded="open.toString()"
        aria-haspopup="listbox"
        aria-controls="{{ $id }}-listbox"
        @if ($testId) data-testid="{{ $testId }}" @endif
        :disabled="disabled"
        :aria-invalid="{{ $invalid ? 'true' : 'false' }}"
        :aria-busy="$el.closest('.storefront-select')?.classList.contains('is-loading') ? 'true' : 'false'"
    >
        <span class="storefront-select__value" :class="{ 'is-placeholder': ! hasValue }" x-text="label"></span>
        <span class="storefront-select__meta" aria-hidden="true">
            <span class="storefront-select__spinner"></span>
            <span class="storefront-select__chevron">
                <x-storefront.icon name="chevron-right" class="icon-3" />
            </span>
        </span>
    </button>

    <ul
        id="{{ $id }}-listbox"
        class="storefront-select__menu"
        role="listbox"
        x-ref="list"
        x-show="open"
        x-cloak
        x-transition.origin.top.left
        tabindex="-1"
        @keydown="onKeydown($event)"
        :aria-activedescendant="hasValue ? '{{ $id }}-option-' + value : '{{ $id }}-option-empty'"
    >
        <li
            id="{{ $id }}-option-empty"
            role="option"
            tabindex="-1"
            data-option
            class="storefront-select__option"
            :class="{ 'is-selected': ! hasValue }"
            :aria-selected="(! hasValue).toString()"
            @click="choose('')"
            @keydown.enter.prevent="choose('')"
        >{{ $placeholder }}</li>
        <template x-for="option in options" :key="String(option.id)">
            <li
                :id="'{{ $id }}-option-' + option.id"
                role="option"
                tabindex="-1"
                data-option
                class="storefront-select__option"
                :class="{ 'is-selected': String(value) === String(option.id) }"
                :aria-selected="(String(value) === String(option.id)).toString()"
                @click="choose(option.id)"
                @keydown.enter.prevent="choose(option.id)"
                x-text="option.label"
            ></li>
        </template>
    </ul>
</div>
