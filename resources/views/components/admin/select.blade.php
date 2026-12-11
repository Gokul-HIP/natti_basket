@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'options' => [],
    'placeholder' => null,
    'icon' => null,
    'error' => null,
])

@php
    $wireModel = $attributes->wire('model')->value();
    $selectId = $id ?? $name ?? ($wireModel ? 'select-'.\Illuminate\Support\Str::slug($wireModel) : 'select-'.substr(md5((string) ($label ?? $placeholder ?? 'field')), 0, 8));
    $errorKey = $name ?: $wireModel;
    $resolvedError = $error ?? ($errorKey && $errors->has($errorKey) ? $errors->first($errorKey) : null);
@endphp

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $selectId }}" class="block font-label-md text-on-surface font-semibold">
            {{ $label }}
        </label>
    @endif

    <div class="relative">
        @if ($icon)
            <span class="material-symbols-outlined text-[18px] text-outline absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">
                {{ $icon }}
            </span>
        @endif

        <select
            id="{{ $selectId }}"
            @if ($name) name="{{ $name }}" @endif
            {{ $attributes->merge([
                'class' => implode(' ', [
                    'nb-select w-full appearance-none rounded-control border bg-input-bg py-2 pr-9 text-body-md text-input-text transition-colors focus:outline-none focus:ring-3 cursor-pointer',
                    $icon ? 'pl-9' : 'pl-3.5',
                    $resolvedError
                        ? 'border-danger focus:border-danger focus:ring-danger/15'
                        : 'border-input-border focus:border-input-focus focus:ring-input-focus/15',
                ]),
            ]) }}
        >
            @if ($placeholder)
                <option value="">{{ $placeholder }}</option>
            @endif

            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
            @endforeach

            {{ $slot }}
        </select>

        <span class="material-symbols-outlined text-[18px] text-outline absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none">
            expand_more
        </span>
    </div>

    @if ($resolvedError)
        <p class="text-body-sm text-error">{{ $resolvedError }}</p>
    @endif
</div>
