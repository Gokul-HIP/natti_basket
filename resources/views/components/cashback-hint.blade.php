@props(['hint' => null])
@if ($hint !== null)
    @php
        $shortfallRupees = $hint['shortfall_paise'] / 100;
        $shortfallLabel = '₹'.number_format($shortfallRupees, fmod($shortfallRupees, 1.0) === 0.0 ? 0 : 2);
    @endphp
    <div class="cashback-hint" role="status" data-testid="cashback-minimum-hint">
        <span class="cashback-hint__badge" aria-hidden="true">₹</span>
        <p>Add <b>{{ $shortfallLabel }}</b> more to earn cashback</p>
    </div>
@endif
