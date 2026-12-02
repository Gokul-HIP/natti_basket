@props([
    'muted' => false,
    'padding' => 'p-5',
])

<div {{ $attributes->merge([
    'class' => ($muted ? 'nb-card-muted' : 'nb-card') . ($padding ? " {$padding}" : ''),
]) }}>
    {{ $slot }}
</div>
