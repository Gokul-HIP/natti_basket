@props([
    'priority',
    'skin' => 'storefront',
])

@php
    $value = $priority instanceof \BackedEnum ? $priority->value : (string) $priority;
    $label = $priority instanceof \App\Enums\SupportTicketPriority
        ? $priority->label()
        : (\App\Enums\SupportTicketPriority::tryFrom($value)?->label() ?? $value);

    $tone = match ($value) {
        'low' => 'low',
        'normal' => 'normal',
        'high' => 'high',
        'urgent' => 'urgent',
        default => 'normal',
    };
@endphp

<span {{ $attributes->merge(['class' => "nb-support-pill nb-support-pill--priority nb-support-pill--{$tone} nb-support-skin-{$skin}"]) }}>
    {{ $label }}
</span>
