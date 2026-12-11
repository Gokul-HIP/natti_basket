@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'type' => 'text',
    'icon' => null,
    'hint' => null,
    'error' => null,
])

@php
    $wireModel = $attributes->wire('model')->value();
    $inputId = $id ?? $name ?? ($wireModel ? 'input-'.\Illuminate\Support\Str::slug($wireModel) : 'input-'.substr(md5((string) ($label ?? $attributes->get('placeholder') ?? 'field')), 0, 8));
    $errorKey = $name ?: $wireModel;
    $resolvedError = $error ?? ($errorKey && $errors->has($errorKey) ? $errors->first($errorKey) : null);
@endphp

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $inputId }}" class="block font-label-md text-on-surface font-semibold">
            {{ $label }}
        </label>
    @endif

    <div class="relative">
        @if ($icon)
            <span class="material-symbols-outlined text-[18px] text-outline absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">
                {{ $icon }}
            </span>
        @endif

        <input
            id="{{ $inputId }}"
            @if ($name) name="{{ $name }}" @endif
            type="{{ $type }}"
            {{ $attributes->merge([
                'class' => implode(' ', [
                    'w-full rounded-control border bg-input-bg py-2 text-body-md text-input-text placeholder:text-input-placeholder transition-colors focus:outline-none focus:ring-3',
                    $icon ? 'pl-9 pr-3.5' : 'px-3.5',
                    $resolvedError
                        ? 'border-danger focus:border-danger focus:ring-danger/15'
                        : 'border-input-border focus:border-input-focus focus:ring-input-focus/15',
                ]),
            ]) }}
        />
    </div>

    @if ($resolvedError)
        <p class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif ($hint)
        <p class="text-body-sm text-outline">{{ $hint }}</p>
    @endif
</div>
