{{-- Inline Lucide paths matching resources/storefront/js/icons.js (no JS fillIcons required). --}}
@props([
    'name',
    'class' => '',
])
@php
    $paths = [
        'heart' => '<path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
    ];
    $body = $paths[$name] ?? null;
    $fill = str_contains(' '.$class.' ', ' icon-fill ') ? 'currentColor' : 'none';
@endphp
@if ($body !== null)
    <svg
        {{ $attributes->class(['icon', $class]) }}
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        width="24"
        height="24"
        fill="{{ $fill }}"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >{!! $body !!}</svg>
@endif
