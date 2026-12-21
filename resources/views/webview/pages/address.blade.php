@php
    $lockedDefault = $editingId !== null
        ? (bool) ($addresses->firstWhere('id', $editingId)?->is_default ?? false)
        : $addresses->isEmpty();
@endphp
<div>
    <main id="main" data-testid="address-main">
        <div class="wrap page-pad">
            @if ($fromCheckout)
                <a class="back-link" href="{{ route('whatsapp.webview.checkout') }}">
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

            @if ($notice !== '')
                <p class="status-note" role="status">
                    @include('webview.partials.icon', ['name' => 'check-circle-2', 'class' => 'icon-4'])
                    {{ $notice }}
                </p>
            @endif

            <div class="address-layout">
                <section aria-label="Saved Addresses" class="stack" data-testid="saved-addresses-list">
                    @if ($addresses->isEmpty())
                        <div class="plain-card no-address" data-testid="empty-addresses">
                            <span class="empty-icon">
                                @include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-5'])
                            </span>
                            <h2>No saved addresses yet</h2>
                            <p>Add your first delivery address using the form to get started.</p>
                            <button type="button" class="btn btn-primary" wire:click="startCreate">
                                @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-4'])
                                Add Your First Address
                            </button>
                        </div>
                    @else
                        @if ($defaultAddress !== null)
                            <article
                                class="default-card{{ $editingId === $defaultAddress->id ? ' is-editing' : '' }}"
                                aria-label="{{ $defaultAddress->displayLabel() }} address, {{ $defaultAddress->recipient_name }}"
                                data-testid="address-card-{{ $defaultAddress->id }}"
                                wire:key="webview-addr-{{ $defaultAddress->id }}"
                            >
                                <span class="default-badge">Default • {{ $defaultAddress->displayLabel() }}</span>
                                <h2>
                                    <b>{{ $defaultAddress->recipient_name }}</b>
                                    <span>{{ $defaultAddress->recipient_mobile }}</span>
                                </h2>
                                <address>
                                    {{ $defaultAddress->address_line_1 }}@if ($defaultAddress->address_line_2), {{ $defaultAddress->address_line_2 }}@endif,<br>
                                    {{ collect([$defaultAddress->area, $defaultAddress->city])->filter()->implode(', ') }} – <b>{{ $defaultAddress->pincode }}</b>
                                    @if ($defaultAddress->landmark)
                                        <br>Landmark: {{ $defaultAddress->landmark }}
                                    @endif
                                </address>
                                @if ($defaultAddress->delivery_instructions)
                                    <p class="drop-note">
                                        @include('webview.partials.icon', ['name' => 'notebook-text', 'class' => 'icon-4'])
                                        <span><b>Harvest Delivery Note:</b> “{{ $defaultAddress->delivery_instructions }}”</span>
                                    </p>
                                @endif
                                <div class="default-card__actions">
                                    <button type="button" class="edit-btn" wire:click="startEdit({{ $defaultAddress->id }})">
                                        @include('webview.partials.icon', ['name' => 'pencil', 'class' => 'icon-4'])
                                        Edit Address
                                    </button>
                                    <button type="button" class="icon-action" wire:click="askDelete({{ $defaultAddress->id }})" aria-label="Delete address">
                                        @include('webview.partials.icon', ['name' => 'trash-2', 'class' => 'icon-4'])
                                    </button>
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
                                        class="other-card{{ $editingId === $item->id ? ' is-editing' : '' }}"
                                        aria-label="{{ $item->displayLabel() }} address, {{ $item->recipient_name }}"
                                        data-testid="address-card-{{ $item->id }}"
                                        wire:key="webview-addr-{{ $item->id }}"
                                    >
                                        <h3>
                                            <span class="chip">{{ $item->displayLabel() }}</span>
                                            {{ $item->address_line_1 }}
                                        </h3>
                                        <p class="other-card__who">{{ $item->recipient_name }} • {{ $item->recipient_mobile }}</p>
                                        <p>
                                            {{ collect([$item->address_line_2, $item->area, $item->city])->filter()->implode(', ') }} – {{ $item->pincode }}
                                        </p>
                                        @if ($item->landmark)
                                            <p>Landmark: {{ $item->landmark }}</p>
                                        @endif
                                        @if ($item->delivery_instructions)
                                            <p class="drop-note">
                                                @include('webview.partials.icon', ['name' => 'notebook-text', 'class' => 'icon-4'])
                                                <span><b>Harvest Delivery Note:</b> “{{ $item->delivery_instructions }}”</span>
                                            </p>
                                        @endif
                                        <div class="other-card__actions">
                                            <button type="button" class="default-link" wire:click="setDefault({{ $item->id }})">
                                                Set as Default
                                                @include('webview.partials.icon', ['name' => 'arrow-right', 'class' => 'icon-4'])
                                            </button>
                                            <button type="button" class="icon-action" wire:click="startEdit({{ $item->id }})" aria-label="Edit address">
                                                @include('webview.partials.icon', ['name' => 'pencil', 'class' => 'icon-4'])
                                            </button>
                                            <button type="button" class="icon-action" wire:click="askDelete({{ $item->id }})" aria-label="Delete address">
                                                @include('webview.partials.icon', ['name' => 'trash-2', 'class' => 'icon-4'])
                                            </button>
                                        </div>
                                    </article>
                                @endforeach
                            @endif

                            <button type="button" class="add-btn" wire:click="startCreate" data-testid="add-address-btn">
                                @include('webview.partials.icon', ['name' => 'circle-plus', 'class' => 'icon-4'])
                                Add New Delivery Address
                            </button>
                        </div>
                    @endif
                </section>

                <section id="address-form" class="plain-card address-form" aria-label="Address form">
                    @if ($noServiceAreas)
                        <p class="field-error" role="alert">No serviceable delivery areas are currently configured. Please check back shortly.</p>
                    @else
                        <form wire:submit="save" novalidate>
                            <p class="step-kicker"><span>1</span> Address specification</p>
                            <h2>{{ $editingId !== null ? 'Edit Delivery Address' : 'Add Delivery Address' }}</h2>

                            <fieldset class="type-switch">
                                <legend>Address Type</legend>
                                <div role="radiogroup" aria-label="Address Type">
                                    @foreach ($addressTypes as $typeValue => $typeLabel)
                                        <button
                                            type="button"
                                            role="radio"
                                            aria-checked="{{ $address_type === $typeValue ? 'true' : 'false' }}"
                                            wire:click="selectAddressType('{{ $typeValue }}')"
                                        >
                                            @include('webview.partials.icon', [
                                                'name' => $typeValue === 'home' ? 'house' : ($typeValue === 'work' ? 'building-2' : 'map-pin'),
                                                'class' => 'icon-4',
                                            ])
                                            {{ $typeLabel }}
                                        </button>
                                    @endforeach
                                </div>
                            </fieldset>

                            <div class="form-grid">
                                <div class="field">
                                    <label for="addr-recipient-name">Recipient Full Name *</label>
                                    <div class="control">
                                        <input
                                            id="addr-recipient-name"
                                            type="text"
                                            wire:model="recipient_name"
                                            placeholder="Full name"
                                            autocomplete="name"
                                            maxlength="120"
                                            @error('recipient_name') aria-invalid="true" @enderror
                                        >
                                    </div>
                                    @error('recipient_name')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="field">
                                    <label for="addr-recipient-mobile">Mobile Number *</label>
                                    <div class="control">
                                        <span class="control__prefix">+91</span>
                                        <input
                                            id="addr-recipient-mobile"
                                            type="tel"
                                            wire:model="recipient_mobile"
                                            placeholder="10-digit mobile number"
                                            inputmode="numeric"
                                            maxlength="10"
                                            data-digits-only="10"
                                            autocomplete="tel-national"
                                            @error('recipient_mobile') aria-invalid="true" @enderror
                                        >
                                    </div>
                                    @error('recipient_mobile')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                @if ($isWhatsappCustomer)
                                    <div class="field span-2">
                                        <label class="check-row">
                                            <input type="checkbox" wire:model="save_customer_name" data-testid="save-customer-name">
                                            <span>
                                                Save this as my account name
                                                <small>Replaces your WhatsApp profile name ({{ $user->name }}) on your customer profile.</small>
                                            </span>
                                        </label>
                                    </div>
                                @endif

                                <div class="field span-2">
                                    <label for="addr-line-1">House / Flat / Building &amp; Street *</label>
                                    <div class="control">
                                        <input
                                            id="addr-line-1"
                                            type="text"
                                            wire:model="address_line_1"
                                            placeholder="e.g. Flat 402, Green Park Apartments, 4th Cross"
                                            maxlength="255"
                                            @error('address_line_1') aria-invalid="true" @enderror
                                        >
                                    </div>
                                    @error('address_line_1')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="field span-2">
                                    <label for="addr-line-2">Address Line 2 (Optional)</label>
                                    <div class="control">
                                        <input
                                            id="addr-line-2"
                                            type="text"
                                            wire:model="address_line_2"
                                            placeholder="Block, phase, or cross road"
                                            maxlength="255"
                                        >
                                    </div>
                                    @error('address_line_2')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="field span-2">
                                    <label for="addr-landmark">Landmark (Optional)</label>
                                    <div class="control">
                                        @include('webview.partials.icon', ['name' => 'compass', 'class' => 'icon-4'])
                                        <input
                                            id="addr-landmark"
                                            type="text"
                                            wire:model="landmark"
                                            placeholder="e.g. Near the temple or park gate"
                                            maxlength="150"
                                        >
                                    </div>
                                    @error('landmark')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-grid--3">
                                <div class="field">
                                    <label for="addr-city">City *</label>
                                    <div class="control">
                                        <select id="addr-city" wire:model.live="city_id" @error('city_id') aria-invalid="true" @enderror>
                                            <option value="">Select city</option>
                                            @foreach ($cities as $city)
                                                <option value="{{ $city['id'] }}">{{ $city['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @error('city_id')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="field">
                                    <label for="addr-area">Area / Locality *</label>
                                    <div class="control">
                                        <select id="addr-area" wire:model.live="area_id" @disabled($city_id === null) @error('area_id') aria-invalid="true" @enderror>
                                            <option value="">Select area</option>
                                            @foreach ($areas as $area)
                                                <option value="{{ $area['id'] }}">{{ $area['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @error('area_id')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="field">
                                    <label for="addr-pin">PIN Code *</label>
                                    <div class="control">
                                        <select id="addr-pin" wire:model="service_area_id" @disabled($area_id === null) @error('service_area_id') aria-invalid="true" @enderror>
                                            <option value="">Select PIN</option>
                                            @foreach ($serviceAreas as $sa)
                                                <option value="{{ $sa['id'] }}">{{ $sa['label'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @error('service_area_id')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <div class="field">
                                <label for="addr-instructions">Specific Drop-off Instructions (Optional)</label>
                                <textarea
                                    id="addr-instructions"
                                    wire:model="delivery_instructions"
                                    rows="3"
                                    maxlength="500"
                                    placeholder="e.g. Leave at the security desk or ring the bell once"
                                ></textarea>
                                @error('delivery_instructions')
                                    <p class="field-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <label class="check-row">
                                <input
                                    type="checkbox"
                                    wire:model="is_default"
                                    @if ($lockedDefault) checked disabled @endif
                                >
                                <span>
                                    Keep this as my default delivery address
                                    @if ($lockedDefault)
                                        <small>Your first or current default address stays default until you set another address as default.</small>
                                    @endif
                                </span>
                            </label>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary" data-testid="save-address-btn">
                                    Save Address
                                    @include('webview.partials.icon', ['name' => 'arrow-right', 'class' => 'icon-4'])
                                </button>
                                @if ($addresses->isNotEmpty() || $fromCheckout)
                                    <button type="button" class="btn cancel-btn" wire:click="cancelForm">Cancel</button>
                                @endif
                                @if ($editingId !== null)
                                    <button type="button" class="remove-link" wire:click="askDelete({{ $editingId }})">
                                        @include('webview.partials.icon', ['name' => 'trash-2', 'class' => 'icon-4'])
                                        Remove This Address
                                    </button>
                                @endif
                            </div>
                        </form>
                    @endif
                </section>
            </div>
        </div>

        @if ($confirming !== null)
            <div class="dialog" id="delete-dialog">
                <div class="dialog__overlay" wire:click="cancelDelete"></div>
                <div class="dialog__panel" role="alertdialog" aria-modal="true" aria-labelledby="delete-title" aria-describedby="delete-desc">
                    <h2 class="dialog__title" id="delete-title">Remove this address?</h2>
                    <p class="dialog__desc" id="delete-desc">
                        {{ $confirming->displayLabel() }} address for {{ $confirming->recipient_name }} will be removed from your saved addresses.
                    </p>
                    <div class="dialog__footer">
                        <button type="button" class="btn btn-outline" wire:click="cancelDelete">Keep Address</button>
                        <button type="button" class="btn btn-primary" wire:click="confirmDelete">Remove Address</button>
                    </div>
                </div>
            </div>
        @endif
    </main>
</div>
