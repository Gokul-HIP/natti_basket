@props([
    'order',
])

@php
    use App\Livewire\Storefront\Orders as OrdersPage;

    $steps = OrdersPage::popupProgressSteps($order);
    $tz = config('app.timezone');
    $timeMap = [
        'Placed' => ($order->placed_at ?? $order->created_at)?->timezone($tz)->format('g:i A'),
        'Confirmed' => $order->confirmed_at?->timezone($tz)->format('g:i A'),
        'Packed' => $order->packed_at?->timezone($tz)->format('g:i A'),
        'Out for delivery' => $order->dispatched_at?->timezone($tz)->format('g:i A'),
        'Delivered' => $order->delivered_at?->timezone($tz)->format('g:i A'),
    ];
@endphp

<ol class="order-tracker" aria-label="Order progress">
    @foreach ($steps as $step)
        @php
            $showTime = in_array($step['state'], ['done', 'current'], true) && ! empty($step['at']);
            $shortTime = $showTime ? ($timeMap[$step['label']] ?? null) : null;
        @endphp
        <li
            class="order-tracker__step is-{{ $step['state'] }}"
            @if ($step['state'] === 'current') aria-current="step" @endif
        >
            <span class="order-tracker__bar" aria-hidden="true"></span>
            <span class="order-tracker__meta">
                <b>{{ $step['label'] }}</b>
                @if ($step['state'] === 'done')
                    <span class="sr-only">completed</span>
                @endif
                @if ($shortTime)
                    <span class="order-tracker__time">{{ $shortTime }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ol>
