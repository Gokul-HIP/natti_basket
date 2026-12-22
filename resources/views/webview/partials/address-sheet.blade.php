@php
    $selectedId = (int) ($selectedAddress?->id ?? 0);
@endphp
<div class="bsheet" id="address-sheet" hidden wire:ignore.self>
    <div class="bsheet__backdrop" data-close-sheet></div>
    <div class="bsheet__panel" role="dialog" aria-modal="true" aria-labelledby="sheet-title" aria-describedby="sheet-desc" tabindex="-1">
        <div class="bsheet__head">
            <span class="bsheet__grab" aria-hidden="true"></span>
            <h2 id="sheet-title">Select Delivery Address</h2>
            <p id="sheet-desc">This only changes the address for this order.</p>
            <button type="button" class="bsheet__close" data-close-sheet aria-label="Close">
                @include('webview.partials.icon', ['name' => 'x', 'class' => 'icon-4'])
            </button>
        </div>

        <div class="bsheet__content">
            <div class="bsheet__list">
                @if ($addresses->isEmpty())
                    <div class="sheet-empty">
                        <span class="empty-icon">
                            @include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-5'])
                        </span>
                        <h3>No saved addresses yet</h3>
                        <p>Add an address to continue with your order. Your basket stays as it is.</p>
                    </div>
                @else
                    <div role="radiogroup" aria-label="Saved addresses" class="sheet-options">
                        @foreach ($addresses as $addr)
                            @php
                                $isSelected = (int) $addr->id === $selectedId;
                                $typeLabel = $addr->displayLabel();
                                $lineOne = collect([$addr->address_line_1, $addr->address_line_2])->filter()->implode(', ');
                                $lineTwo = collect([$addr->area, $addr->city])->filter()->implode(', ').($addr->pincode ? ' – '.$addr->pincode : '');
                            @endphp
                            <button
                                type="button"
                                role="radio"
                                aria-checked="{{ $isSelected ? 'true' : 'false' }}"
                                aria-label="{{ $typeLabel }} address, {{ $addr->recipient_name }}"
                                class="sheet-option"
                                data-pick="{{ $addr->id }}"
                                wire:click="selectAddress({{ $addr->id }})"
                                wire:key="webview-sheet-addr-{{ $addr->id }}"
                            >
                                <span class="sheet-option__body">
                                    <span class="chips">
                                        <span class="chip">{{ $typeLabel }}</span>
                                        @if ($addr->is_default)
                                            <span class="chip chip--solid">Default</span>
                                        @endif
                                    </span>
                                    <span class="sheet-option__name">
                                        <b>{{ $addr->recipient_name }}</b>
                                        <span>{{ $addr->recipient_mobile }}</span>
                                    </span>
                                    <span class="sheet-option__line">{{ $lineOne }}</span>
                                    <span class="sheet-option__line">{{ $lineTwo }}</span>
                                    @if ($addr->landmark)
                                        <span class="sheet-option__line">Landmark: {{ $addr->landmark }}</span>
                                    @endif
                                </span>
                                <span class="radio-dot" aria-hidden="true">
                                    @if ($isSelected)
                                        @include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3'])
                                    @endif
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="bsheet__foot">
                <a class="sheet-add" href="{{ route('whatsapp.webview.address', ['mode' => 'new', 'from' => 'checkout']) }}">
                    @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-4'])
                    Add New Address
                </a>
                @if ($addresses->isNotEmpty())
                    <a class="sheet-manage" href="{{ route('whatsapp.webview.address', ['from' => 'checkout']) }}">
                        Manage saved addresses
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
