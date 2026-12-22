<div class="header-address">
    @if ($hasUser)
        <a
            class="address-pill{{ $label === null ? ' address-pill--empty' : '' }}"
            href="{{ route('whatsapp.webview.address') }}"
            @if ($opensSheet) data-sheet aria-haspopup="dialog" @endif
            aria-label="{{ $label !== null ? 'Delivery address: '.$label : 'Add a delivery address' }}"
            data-testid="address-link"
        >
            @include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-4'])
            <span class="address-pill__text" data-testid="header-address-label">{{ $label ?? 'Add address' }}</span>
        </a>
    @endif
</div>
