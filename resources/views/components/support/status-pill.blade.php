@props([
    'status',
    'skin' => 'storefront',
])

@php
    $value = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $label = $status instanceof \App\Enums\SupportTicketStatus
        ? $status->label()
        : (\App\Enums\SupportTicketStatus::tryFrom($value)?->label() ?? $value);

    $tone = match ($value) {
        'open' => 'open',
        'assigned', 'pending_customer', 'pending_staff' => 'pending',
        'resolved' => 'resolved',
        'closed' => 'closed',
        default => 'closed',
    };
@endphp

<span {{ $attributes->merge(['class' => "nb-support-pill nb-support-pill--status nb-support-pill--{$tone} nb-support-skin-{$skin}"]) }}>
    <span class="nb-support-pill__dot" aria-hidden="true"></span>
    {{ $label }}
</span>
