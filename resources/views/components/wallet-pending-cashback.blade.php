@props(['pending'])
@php
    $money = static function (int $paise): string {
        $rupees = $paise / 100;

        return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
    };
@endphp
<section class="wallet-pending" aria-labelledby="wallet-pending-title" data-testid="wallet-pending-cashback">
    <h2 id="wallet-pending-title" class="eyebrow">Pending cashback</h2>

    @if ($pending['total_paise'] > 0)
        <p class="lede" data-testid="wallet-pending-total">
            <b>{{ $money($pending['total_paise']) }}</b> will be credited to your wallet once your order is delivered.
        </p>
        <ul class="wallet-history">
            @foreach ($pending['orders'] as $line)
                <li data-testid="wallet-pending-row">
                    <div>
                        <b>{{ $line['order_code'] }}</b>
                        <span>after delivery</span>
                    </div>
                    <div>
                        <strong class="is-good">+{{ $money($line['amount_paise']) }}</strong>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($pending['cancelled'] !== [])
        <ul class="wallet-history wallet-pending__cancelled">
            @foreach ($pending['cancelled'] as $line)
                <li data-testid="wallet-pending-cancelled-row">
                    <div>
                        <b>{{ $line['order_code'] }}</b>
                        <span>Cashback cancelled — order was cancelled</span>
                    </div>
                    <div>
                        <strong>{{ $money($line['amount_paise']) }}</strong>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
