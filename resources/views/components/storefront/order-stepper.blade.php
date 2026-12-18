@props([
    'order',
])

@php
    use App\Livewire\Storefront\Orders as OrdersPage;

    $isCancelled = OrdersPage::isCancelledOrder($order);
    if ($isCancelled) {
        $tz = config('app.timezone');
        $placedAt = ($order->placed_at ?? $order->created_at)?->timezone($tz)->format('d M • h:i A');
        $cancelledAt = $order->cancelled_at?->timezone($tz)->format('d M • h:i A');
        $steps = [
            ['label' => 'Placed', 'state' => 'done', 'at' => $placedAt],
            ['label' => 'Cancelled', 'state' => 'cancelled', 'at' => $cancelledAt],
        ];
        $progressRatio = 1;
    } else {
        $steps = OrdersPage::popupProgressSteps($order);
        $currentIndex = 0;
        foreach ($steps as $idx => $step) {
            if ($step['state'] === 'current') {
                $currentIndex = $idx;
                break;
            }
            if ($step['state'] === 'done') {
                $currentIndex = $idx;
            }
        }
        $progressRatio = count($steps) > 1 ? $currentIndex / (count($steps) - 1) : 0;
    }
@endphp

<ol
    {{ $attributes->class([
        'order-stepper',
        'is-cancelled' => $isCancelled,
    ]) }}
    aria-label="Order progress"
    style="--progress: {{ number_format($progressRatio, 4, '.', '') }};"
>
    <li class="order-stepper__rail" aria-hidden="true"></li>
    <li class="order-stepper__fill" aria-hidden="true"></li>

    @foreach ($steps as $step)
        <li
            class="order-step is-{{ $step['state'] }}"
            @if ($step['state'] === 'current') aria-current="step" @endif
        >
            <span class="order-step__dot" aria-hidden="true">
                @if ($step['state'] === 'done')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12" /></svg>
                @elseif ($step['state'] === 'cancelled')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18" /><path d="m6 6 12 12" /></svg>
                @elseif ($step['state'] === 'current')
                    <span class="order-step__center-dot"></span>
                @endif
            </span>

            <span class="order-step__label">
                <b>{{ $step['label'] }}</b>
                @if ($step['state'] === 'done')
                    <span class="sr-only">completed</span>
                @endif
                @if (! empty($step['at']) && in_array($step['state'], ['done', 'current', 'cancelled'], true))
                    <span class="order-step__time">{{ $step['at'] }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ol>
