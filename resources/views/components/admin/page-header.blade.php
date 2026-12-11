@props([
    'title',
    'subtitle' => null,
    'badge' => null,
    'breadcrumbs' => [],
])

<div {{ $attributes->merge(['class' => 'flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4']) }}>
    <div class="space-y-1.5">
        @if ($breadcrumbs !== [])
            <x-admin.breadcrumb :items="$breadcrumbs" class="xl:hidden mb-1" />
        @endif

        @isset($eyebrow)
            <div class="flex items-center gap-2.5 flex-wrap">
                {{ $eyebrow }}
            </div>
        @endisset

        <div class="flex items-center gap-2.5 flex-wrap">
            <h1 class="font-headline-lg text-primary font-bold tracking-tight">{{ $title }}</h1>

            @if ($badge)
                <x-admin.badge variant="new" :dot="true">{{ $badge }}</x-admin.badge>
            @endif
        </div>

        @if ($subtitle)
            <p class="font-body-md text-on-surface-variant">{{ $subtitle }}</p>
        @endif
    </div>

    @if (isset($actions) || $slot->isNotEmpty())
        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto [&>*]:w-full sm:[&>*]:w-auto">
            @isset($actions)
                {{ $actions }}
            @endisset
            {{ $slot }}
        </div>
    @endif
</div>
