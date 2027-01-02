@extends('whatsapp-m.layout')

@section('content')
<main id="main" data-testid="address-main">
    <div class="wrap page-pad">
        @if ($fromCheckout)
            <a class="back-link" href="{{ mUrl('checkout', $mToken) }}">
                @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-4'])
                Back to checkout
            </a>
        @endif

        <div class="page-head">
            <div>
                <p class="eyebrow">01 / Address Book • <span>Delivery Addresses</span></p>
                <h1 class="display-title">Delivery Address</h1>
                <p class="lede">Manage where your morning farm-fresh harvest is delivered across our serviceable PIN codes.</p>
            </div>
            <span class="dispatch-pill">
                @include('webview.partials.icon', ['name' => 'badge-check', 'class' => 'icon-4'])
                Daily Morning Dispatch Active
            </span>
        </div>

        <div class="address-layout">
            <section aria-label="Saved Addresses" class="stack" data-testid="saved-addresses-list">
                @if ($addresses->isEmpty())
                    <div class="plain-card no-address" data-testid="empty-addresses">
                        <span class="empty-icon">
                            @include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-5'])
                        </span>
                        <h2>No saved addresses yet</h2>
                        <p>Add your first delivery address using the form to get started.</p>
                    </div>
                @else
                    @if ($defaultAddress !== null)
                        <article
                            class="default-card{{ $editing?->id === $defaultAddress->id ? ' is-editing' : '' }}"
                            aria-label="{{ $defaultAddress->displayLabel() }} address, {{ $defaultAddress->recipient_name }}"
                            data-testid="address-card-{{ $defaultAddress->id }}"
                        >
                            <span class="default-badge" data-m-default-badge="1">Default • {{ $defaultAddress->displayLabel() }}</span>
                            <h2>
                                <b>{{ $defaultAddress->recipient_name }}</b>
                                <span>{{ $defaultAddress->recipient_mobile }}</span>
                            </h2>
                            <address>
                                {{ $defaultAddress->address_line_1 }}@if ($defaultAddress->address_line_2), {{ $defaultAddress->address_line_2 }}@endif,<br>
                                {{ collect([$defaultAddress->area, $defaultAddress->city])->filter()->implode(', ') }} – <b>{{ $defaultAddress->pincode }}</b>
                                @if ($defaultAddress->landmark)<br>Landmark: {{ $defaultAddress->landmark }}@endif
                            </address>
                            <div class="default-card__actions">
                                <a class="edit-btn" href="{{ mUrl('address', $mToken, ['edit' => $defaultAddress->id, 'from' => $fromCheckout ? 'checkout' : null]) }}">
                                    @include('webview.partials.icon', ['name' => 'pencil', 'class' => 'icon-4'])
                                    Edit Address
                                </a>
                            </div>
                        </article>
                    @endif

                    <div class="plain-card other-addresses">
                        <div class="other-addresses__head">
                            <div>
                                <h2>Other Saved Locations</h2>
                                <p>Switch delivery destinations with a single tap</p>
                            </div>
                            <span>{{ $otherAddresses->count() }} {{ $otherAddresses->count() === 1 ? 'address' : 'addresses' }}</span>
                        </div>

                        @if ($otherAddresses->isEmpty())
                            <p class="no-others">No other saved addresses.</p>
                        @else
                            @foreach ($otherAddresses as $item)
                                <article
                                    class="other-card{{ $editing?->id === $item->id ? ' is-editing' : '' }}"
                                    data-testid="address-card-{{ $item->id }}"
                                >
                                    <h3>
                                        <span class="chip">{{ $item->displayLabel() }}</span>
                                        {{ $item->address_line_1 }}
                                    </h3>
                                    <p class="other-card__who">{{ $item->recipient_name }} • {{ $item->recipient_mobile }}</p>
                                    <p>{{ collect([$item->address_line_2, $item->area, $item->city])->filter()->implode(', ') }} – {{ $item->pincode }}</p>
                                    @if ($item->landmark)<p>Landmark: {{ $item->landmark }}</p>@endif
                                    <div class="other-card__actions">
                                        <button type="button" class="default-link" data-m-default-address data-address-id="{{ $item->id }}">
                                            Set as Default
                                            @include('webview.partials.icon', ['name' => 'arrow-right', 'class' => 'icon-4'])
                                        </button>
                                        <a class="icon-action" href="{{ mUrl('address', $mToken, ['edit' => $item->id, 'from' => $fromCheckout ? 'checkout' : null]) }}" aria-label="Edit address">
                                            @include('webview.partials.icon', ['name' => 'pencil', 'class' => 'icon-4'])
                                        </a>
                                        <button type="button" class="icon-action" data-m-delete-address data-address-id="{{ $item->id }}" aria-label="Delete address">
                                            @include('webview.partials.icon', ['name' => 'trash-2', 'class' => 'icon-4'])
                                        </button>
                                    </div>
                                </article>
                            @endforeach
                        @endif

                        <a class="add-btn" href="{{ mUrl('address', $mToken, ['mode' => 'new', 'from' => $fromCheckout ? 'checkout' : null]) }}" data-testid="add-address-btn">
                            @include('webview.partials.icon', ['name' => 'circle-plus', 'class' => 'icon-4'])
                            Add New Delivery Address
                        </a>
                    </div>
                @endif
            </section>

            <section id="address-form" class="plain-card address-form" aria-label="Address form">
                @if ($noServiceAreas)
                    <p class="field-error" role="alert">No serviceable delivery areas are currently configured. Please check back shortly.</p>
                @else
                    <form id="m-address-form" data-m-ajax-form @if ($editing) data-editing-id="{{ $editing->id }}" @endif novalidate>
                        <input type="hidden" name="from_checkout" value="{{ $fromCheckout ? '1' : '0' }}">
                        <p class="step-kicker"><span>1</span> Address specification</p>
                        <h2>{{ $editing ? 'Edit Delivery Address' : 'Add Delivery Address' }}</h2>

                        <div class="field-grid">
                            <div class="field span-2">
                                <label for="m-address-type">Address Type</label>
                                <div class="control">
                                    <select id="m-address-type" name="address_type" required>
                                        @foreach ($addressTypes as $value => $label)
                                            <option value="{{ $value }}" @selected(($editing?->address_type?->value ?? 'home') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="field">
                                <label for="m-recipient-name">Recipient Name *</label>
                                <div class="control">
                                    <input id="m-recipient-name" type="text" name="recipient_name" value="{{ $editing?->recipient_name ?? $user->name }}" placeholder="Full name" required maxlength="120">
                                </div>
                            </div>

                            <div class="field">
                                <label for="m-recipient-mobile">Mobile Number *</label>
                                <div class="control">
                                    <span class="control__prefix">+91</span>
                                    <input id="m-recipient-mobile" type="tel" name="recipient_mobile" value="{{ substr(preg_replace('/\D+/', '', (string) ($editing?->recipient_mobile ?? $user->mobile_number)) ?? '', -10) }}" placeholder="10-digit mobile number" inputmode="numeric" required pattern="[0-9]{10}" maxlength="10">
                                </div>
                            </div>

                            @if ($isWhatsappCustomer)
                                <div class="field span-2">
                                    <label class="check-row">
                                        <input type="checkbox" name="save_customer_name" value="1" @checked($addresses->isEmpty())>
                                        <span>Save this as my account name<small>Replaces your WhatsApp profile name ({{ $user->name }}) on your customer profile.</small></span>
                                    </label>
                                </div>
                            @endif

                            <div class="field span-2">
                                <label for="m-address-line-1">House / Flat / Building &amp; Street *</label>
                                <div class="control">
                                    <input id="m-address-line-1" type="text" name="address_line_1" value="{{ $editing?->address_line_1 ?? '' }}" placeholder="e.g. Flat 402, Green Park Apartments" required maxlength="255">
                                </div>
                            </div>

                            <div class="field span-2">
                                <label for="m-address-line-2">Address Line 2 (Optional)</label>
                                <div class="control">
                                    <input id="m-address-line-2" type="text" name="address_line_2" value="{{ $editing?->address_line_2 ?? '' }}" placeholder="Block, phase, or cross road" maxlength="255">
                                </div>
                            </div>

                            <div class="field span-2">
                                <label for="m-landmark">Landmark {{ $editing ? '(Optional)' : '*' }}</label>
                                <div class="control">
                                    <input id="m-landmark" type="text" name="landmark" value="{{ $editing?->landmark ?? '' }}" placeholder="e.g. opposite Metro pillar 23 / near XYZ temple" @if (! $editing) required @endif maxlength="150">
                                </div>
                                <p class="addr-pin__helper">e.g. opposite Metro pillar 23 / near XYZ temple</p>
                            </div>
                            <div class="field span-2">
                                <x-address-pin-picker
                                    :latitude="$editing?->latitude"
                                    :longitude="$editing?->longitude"
                                    :location-source="$editing?->location_source"
                                    :livewire="false"
                                    id-prefix="m-addr-pin"
                                />
                            </div>

                            <div class="field">
                                <label for="m-city-id">City *</label>
                                <div class="control">
                                    <select id="m-city-id" name="city_id" required>
                                        <option value="">Select city</option>
                                        @foreach ($cities as $city)
                                            <option value="{{ $city['id'] }}" @selected((int) ($editing?->serviceArea?->area?->city_id ?? $editing?->city_id ?? 0) === (int) $city['id'])>{{ $city['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="field">
                                <label for="m-area-id">Area *</label>
                                <div class="control">
                                    <select id="m-area-id" name="area_id" required>
                                        <option value="">Select area</option>
                                        @foreach ($areas as $area)
                                            <option value="{{ $area['id'] }}" @selected((int) ($editing?->serviceArea?->area_id ?? $editing?->area_id ?? 0) === (int) $area['id'])>{{ $area['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="field span-2">
                                <label for="m-service-area-id">PIN Code *</label>
                                <div class="control">
                                    <select id="m-service-area-id" name="service_area_id" required>
                                        <option value="">Select pincode</option>
                                        @foreach ($serviceAreas as $sa)
                                            <option value="{{ $sa['id'] }}" @selected((int) ($editing?->service_area_id ?? 0) === (int) $sa['id'])>{{ $sa['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="field span-2">
                                <label for="m-delivery-instructions">Delivery Instructions (Optional)</label>
                                <div class="control">
                                    <textarea id="m-delivery-instructions" name="delivery_instructions" rows="2" maxlength="500" placeholder="e.g. Ring the bell once or leave with security">{{ $editing?->delivery_instructions ?? '' }}</textarea>
                                </div>
                            </div>

                            <div class="field span-2">
                                <label class="check-row">
                                    <input type="checkbox" name="is_default" value="1" @checked($editing?->is_default ?? $addresses->isEmpty())>
                                    <span>Set as default address</span>
                                </label>
                            </div>
                        </div>

                        <p class="field-error" id="m-address-error" role="alert" hidden></p>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">{{ $editing ? 'Update Address' : 'Save Address' }}</button>
                            <a class="btn btn-outline" href="{{ $fromCheckout ? mUrl('checkout', $mToken) : mUrl('address', $mToken) }}">Cancel</a>
                        </div>
                    </form>
                @endif
            </section>
        </div>
    </div>
</main>
@endsection
