@props([
    'user' => null,
    'size' => 'sm',
])
@php
    $sizes = [
        'xs' => ['box' => 'w-7 h-7', 'text' => 'text-xs'],
        'sm' => ['box' => 'w-8 h-8', 'text' => 'text-body-sm'],
        'md' => ['box' => 'w-12 h-12', 'text' => 'text-base'],
        'lg' => ['box' => 'w-16 h-16', 'text' => 'text-xl'],
        'xl' => ['box' => 'w-24 h-24', 'text' => 'text-2xl'],
    ];
    $cfg = $sizes[$size] ?? $sizes['sm'];
    $photoUrl = $user?->profilePhotoUrl();
    $initials = $user?->initials() ?? 'NB';
    $altName = $user?->name ?? 'User avatar';
@endphp
<span {{ $attributes->merge(['class' => $cfg['box'].' relative inline-flex shrink-0 rounded-full overflow-hidden bg-primary-container text-on-primary items-center justify-center font-title-sm '.$cfg['text'].' font-bold']) }}>
    @if ($photoUrl !== null)
        <img
            src="{{ $photoUrl }}"
            alt="{{ $altName }}"
            loading="lazy"
            class="w-full h-full object-cover"
            onerror="this.style.display='none'; if (this.nextElementSibling) this.nextElementSibling.classList.remove('hidden');"
        />
        <span class="hidden w-full h-full flex items-center justify-center">{{ $initials }}</span>
    @else
        <span>{{ $initials }}</span>
    @endif
</span>
