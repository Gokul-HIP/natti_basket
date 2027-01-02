@props([
    'stats' => [],
    'date' => null,
])
@php
    $due = (int) ($stats['due'] ?? 0);
    $created = (int) ($stats['created'] ?? 0);
    $notCreated = (int) ($stats['not_created'] ?? 0);
    $genFailed = (int) ($stats['generation_failed'] ?? 0);
    $delivered = (int) ($stats['delivered'] ?? 0);
    $deliveryFailed = (int) ($stats['delivery_failed'] ?? 0);
    $allClear = $notCreated === 0 && $genFailed === 0 && $deliveryFailed === 0;
    $dateLabel = $date instanceof \Carbon\CarbonInterface
        ? $date->format('j M Y')
        : (\is_string($date) && $date !== '' ? $date : \Carbon\CarbonImmutable::now('Asia/Kolkata')->format('j M Y'));
@endphp

<div
    class="rounded-xl border px-4 py-3 {{ $allClear ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-amber-50 border-amber-200 text-amber-900' }}"
    data-testid="subscription-today-strip"
    data-state="{{ $allClear ? 'ok' : 'problem' }}"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-sm font-semibold">
            @if ($allClear)
                <span class="material-symbols-outlined text-[18px] text-emerald-700" aria-hidden="true">check_circle</span>
            @else
                <span class="material-symbols-outlined text-[18px] text-amber-700" aria-hidden="true">warning</span>
            @endif
            <span>Today ({{ $dateLabel }})</span>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs sm:text-sm">
            <span>Due today: <strong>{{ $due }}</strong></span>
            <span>Orders created: <strong>{{ $created }} of {{ $due }}</strong></span>
            <span class="{{ $notCreated > 0 ? 'font-bold text-red-700' : '' }}">Not created: {{ $notCreated }}</span>
            <span>Delivered: <strong>{{ $delivered }}</strong></span>
            <span class="{{ $deliveryFailed > 0 ? 'font-bold text-red-700' : '' }}">Failed delivery: {{ $deliveryFailed }}</span>
        </div>
    </div>
</div>
