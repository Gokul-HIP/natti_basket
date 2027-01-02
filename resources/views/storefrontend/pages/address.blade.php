{{-- Livewire owns address book state; page JS only mounts chrome. Icons are Blade SVGs (survive morphs). --}}
<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="address-main">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    @if ($returnTo !== '')
                        <a href="{{ $returnTo }}#step-2" class="sub-link" data-testid="address-return-link" style="display:inline-flex;align-items:center;gap:4px;margin-bottom:8px;font-weight:600;color:var(--primary,#1b4332);text-decoration:underline;">← Back to subscription</a>
                    @endif
                    <p class="eyebrow">01 / <a href="{{ route('storefront.profile') }}">Account</a> • Address Book • <span>Default Address</span></p>
                    <h1 class="display-title">Default Delivery Address</h1>
                    <p class="lede">Manage where your morning farm-fresh harvest is delivered across Bengaluru. All slots are packed fresh from local growers at 5:00 AM daily.</p>
                </div>
                <span class="dispatch-pill"><x-storefront.icon name="badge-check" class="icon-4" /> Daily 7:00 AM Morning Dispatch Active</span>
            </div>

            @if ($notice !== '')
                <p class="status-note" role="status" data-testid="address-notice">
                    <x-storefront.icon name="check-circle-2" class="icon-4" /> {{ $notice }}
                </p>
            @endif

            @if ($noServiceAreas)
                <p class="status-note" role="alert" data-testid="address-no-service-areas">
                    Delivery is not configured for any serviceable city yet. Please check back soon.
                </p>
            @endif

            <div class="address-layout">
                <section aria-label="Saved Addresses" class="stack">
                    @if ($addresses->isEmpty())
                        <div class="plain-card no-address" data-testid="address-empty">
                            <span class="empty-icon"><x-storefront.icon name="map-pin" class="icon-5" /></span>
                            <h2>No saved addresses yet</h2>
                            <p>Add your first delivery address using the form to get started.</p>
                            <button type="button" class="btn btn-primary" wire:click="startCreate" data-testid="address-add-first">
                                <x-storefront.icon name="plus" class="icon-4" /> Add Your First Address
                            </button>
                        </div>
                    @else
                        @if ($defaultAddress)
                            <article
                                class="default-card{{ $editingId === $defaultAddress->id ? ' is-editing' : '' }}"
                                data-testid="address-card-{{ $defaultAddress->id }}"
                                data-is-default="true"
                                wire:key="address-{{ $defaultAddress->id }}"
                            >
                                <span class="default-badge">Default • {{ $defaultAddress->displayLabel() }}</span>
                                <h2>
                                    <b>{{ $defaultAddress->recipient_name }}</b>
                                    <span>{{ $defaultAddress->recipient_mobile }}</span>
                                </h2>
                                <address>
                                    {{ $defaultAddress->address_line_1 }}@if ($defaultAddress->address_line_2), {{ $defaultAddress->address_line_2 }}@endif<br>
                                    {{ $defaultAddress->area }}, {{ $defaultAddress->city }} – <b>{{ $defaultAddress->pincode }}</b>
                                    @if ($defaultAddress->landmark)
                                        <br>Landmark: {{ $defaultAddress->landmark }}
                                    @endif
                                </address>
                                @if ($defaultAddress->delivery_instructions)
                                    <p class="drop-note">
                                        <x-storefront.icon name="notebook-text" class="icon-4" />
                                        <span><b>Harvest Delivery Note:</b> “{{ $defaultAddress->delivery_instructions }}”</span>
                                    </p>
                                @endif
                                @unless ($defaultAddress->isServiceable())
                                    <p class="field-error" role="alert">This address is outside the current delivery area. Edit it to pick a serviceable location.</p>
                                @endunless
                                <div class="default-card__actions">
                                    <button type="button" class="edit-btn" wire:click="startEdit({{ $defaultAddress->id }})" data-testid="address-edit-{{ $defaultAddress->id }}">
                                        <x-storefront.icon name="pencil" class="icon-4" /> Edit Address
                                    </button>
                                    <button type="button" class="icon-action" wire:click="askDelete({{ $defaultAddress->id }})" aria-label="Delete address" data-testid="address-delete-{{ $defaultAddress->id }}">
                                        <x-storefront.icon name="trash-2" class="icon-4" />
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

                            @forelse ($otherAddresses as $item)
                                <article
                                    class="other-card{{ $editingId === $item->id ? ' is-editing' : '' }}"
                                    data-testid="address-card-{{ $item->id }}"
                                    data-is-default="false"
                                    wire:key="address-{{ $item->id }}"
                                >
                                    <h3>
                                        <span class="chip">{{ $item->displayLabel() }}</span>
                                        {{ $item->address_line_1 }}
                                    </h3>
                                    <p class="other-card__who">{{ $item->recipient_name }} • {{ $item->recipient_mobile }}</p>
                                    <p>{{ $item->address_line_2 ? $item->address_line_2.', ' : '' }}{{ $item->area }}, {{ $item->city }} – {{ $item->pincode }}</p>
                                    @if ($item->landmark)
                                        <p>Landmark: {{ $item->landmark }}</p>
                                    @endif
                                    @unless ($item->isServiceable())
                                        <p class="field-error" role="alert">Outside current delivery area.</p>
                                    @endunless
                                    <div class="other-card__actions">
                                        <button type="button" class="default-link" wire:click="setDefault({{ $item->id }})" data-testid="address-default-{{ $item->id }}">
                                            Set as Default <x-storefront.icon name="arrow-right" class="icon-4" />
                                        </button>
                                        <button type="button" class="icon-action" wire:click="startEdit({{ $item->id }})" aria-label="Edit address" data-testid="address-edit-{{ $item->id }}">
                                            <x-storefront.icon name="pencil" class="icon-4" />
                                        </button>
                                        <button type="button" class="icon-action" wire:click="askDelete({{ $item->id }})" aria-label="Delete address" data-testid="address-delete-{{ $item->id }}">
                                            <x-storefront.icon name="trash-2" class="icon-4" />
                                        </button>
                                    </div>
                                </article>
                            @empty
                                <p class="no-others">No other saved addresses.</p>
                            @endforelse

                            <button type="button" class="add-btn" wire:click="startCreate" data-testid="address-add-new">
                                <x-storefront.icon name="circle-plus" class="icon-4" /> Add New Delivery Address
                            </button>
                        </div>
                    @endif

                    <div class="courier-card">
                        <span><x-storefront.icon name="truck" class="icon-5" /></span>
                        <div>
                            <h2>Bengaluru Harvest Courier</h2>
                            <p>Greens and root crops sourced from Kolar, Ramanagara, and Malur farms are brought directly to central hub nodes between 3:00 AM – 6:00 AM.</p>
                        </div>
                    </div>
                </section>

                <section id="address-form" class="plain-card address-form" aria-label="Address form" data-testid="address-form">
                    @if ($mode === 'form')
                        <form wire:submit="save" novalidate>
                            <p class="step-kicker"><span>1</span> Address specification</p>
                            <h2>{{ $editingId ? 'Edit Delivery Address' : 'Add Delivery Address' }}</h2>

                            <fieldset class="type-switch">
                                <legend>Address Type</legend>
                                <div role="radiogroup" aria-label="Address Type">
                                    @foreach ($addressTypes as $value => $label)
                                        <button
                                            type="button"
                                            role="radio"
                                            aria-checked="{{ $address_type === $value ? 'true' : 'false' }}"
                                            wire:click="$set('address_type', '{{ $value }}')"
                                            data-testid="address-type-{{ $value }}"
                                        >
                                            @if ($value === 'home')
                                                <x-storefront.icon name="house" class="icon-4" />
                                            @elseif ($value === 'work')
                                                <x-storefront.icon name="building-2" class="icon-4" />
                                            @else
                                                <x-storefront.icon name="map-pin" class="icon-4" />
                                            @endif
                                            {{ $label }}
                                        </button>
                                    @endforeach
                                </div>
                            </fieldset>

                            <div class="form-grid">
                                <div class="field">
                                    <label for="addr-recipient_name">Customer Full Name *</label>
                                    <div class="control">
                                        <input id="addr-recipient_name" type="text" wire:model="recipient_name" autocomplete="name" placeholder="Full name" data-testid="address-recipient-name">
                                    </div>
                                    @error('recipient_name') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="field">
                                    <label for="addr-recipient_mobile">Mobile Number *</label>
                                    <div class="control">
                                        <span class="control__prefix">+91</span>
                                        <input id="addr-recipient_mobile" type="text" inputmode="numeric" maxlength="10" wire:model="recipient_mobile" autocomplete="tel-national" placeholder="10-digit mobile number" data-testid="address-recipient-mobile">
                                    </div>
                                    @error('recipient_mobile') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="field">
                                    <label for="addr-line-1">House / Flat / Building *</label>
                                    <div class="control">
                                        <input id="addr-line-1" type="text" wire:model="address_line_1" placeholder="e.g. Flat 402, Green Apartments" data-testid="address-line-1">
                                    </div>
                                    @error('address_line_1') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="field">
                                    <label for="addr-line-2">Street / Road / Cross</label>
                                    <div class="control">
                                        <input id="addr-line-2" type="text" wire:model="address_line_2" placeholder="Street, road or cross" data-testid="address-line-2">
                                    </div>
                                    @error('address_line_2') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="field span-2">
                                    <label for="addr-landmark">Landmark {{ $editingId ? '(Optional)' : '*' }}</label>
                                    <div class="control">
                                        <x-storefront.icon name="compass" class="icon-4" />
                                        <input id="addr-landmark" type="text" wire:model="landmark" placeholder="e.g. opposite Metro pillar 23 / near XYZ temple" data-testid="address-landmark">
                                    </div>
                                    <p class="addr-pin__helper">e.g. opposite Metro pillar 23 / near XYZ temple</p>
                                    @error('landmark') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="field span-2">
                                    <x-address-pin-picker
                                        :latitude="$latitude"
                                        :longitude="$longitude"
                                        :location-source="$location_source"
                                        :livewire="true"
                                        id-prefix="sf-addr-pin"
                                    />
                                </div>
                            </div>

                            {{-- Future (checkout/order only): optional Morning | Afternoon | Evening delivery-time preference; Morning preferred. Not stored on customer_addresses. --}}
                            <div class="form-grid--3">
                                <div class="field">
                                    <label for="addr-city">City *</label>
                                    <x-storefront.select
                                        id="addr-city"
                                        wire:key="address-city-{{ count($cities) }}"
                                        wire:model.live="city_id"
                                        :options="$cities"
                                        placeholder="Select city"
                                        test-id="address-city"
                                        :invalid="$errors->has('city_id')"
                                    />
                                    @error('city_id') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="field">
                                    <label for="addr-area">Area / Locality *</label>
                                    <x-storefront.select
                                        id="addr-area"
                                        wire:key="address-area-{{ $city_id }}-{{ count($areas) }}"
                                        wire:model.live="area_id"
                                        wire:loading.class="is-loading"
                                        wire:target="city_id"
                                        :options="$areas"
                                        placeholder="Select area"
                                        test-id="address-area"
                                        :disabled="! $city_id"
                                        :invalid="$errors->has('area_id')"
                                    />
                                    @error('area_id') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="field">
                                    <label for="addr-pincode">PIN Code *</label>
                                    <x-storefront.select
                                        id="addr-pincode"
                                        wire:key="address-pin-{{ $area_id }}-{{ count($serviceAreas) }}"
                                        wire:model.live="service_area_id"
                                        wire:loading.class="is-loading"
                                        wire:target="area_id"
                                        :options="$serviceAreas"
                                        placeholder="Select PIN"
                                        test-id="address-service-area"
                                        :disabled="! $area_id"
                                        :invalid="$errors->has('service_area_id')"
                                    />
                                    @error('service_area_id') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="field">
                                <label for="addr-instructions">Specific Drop-off Instructions (Optional)</label>
                                <textarea id="addr-instructions" rows="3" maxlength="500" wire:model="delivery_instructions" placeholder="e.g. Leave at the security desk or ring the bell once" data-testid="address-instructions"></textarea>
                                @error('delivery_instructions') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            </div>

                            @php
                                $defaultLocked = $editingId
                                    ? (optional($addresses->firstWhere('id', $editingId))->is_default ?? false)
                                    : $addresses->isEmpty();
                            @endphp
                            <label class="check-row">
                                <input type="checkbox" wire:model="is_default" @disabled($defaultLocked) data-testid="address-is-default">
                                <span>
                                    Keep this as my default delivery address for all vegetable baskets
                                    @if ($defaultLocked)
                                        <small>This is already your default. Set another address as default to change it.</small>
                                    @endif
                                </span>
                            </label>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary" data-testid="address-save" wire:loading.attr="disabled">
                                    Save Address <x-storefront.icon name="arrow-right" class="icon-4" />
                                </button>
                                <button type="button" class="btn cancel-btn" wire:click="cancelForm" data-testid="address-cancel">Cancel</button>
                                @if ($editingId)
                                    <button type="button" class="remove-link" wire:click="askDelete({{ $editingId }})" data-testid="address-form-delete">
                                        <x-storefront.icon name="trash-2" class="icon-4" /> Remove This Address
                                    </button>
                                @endif
                            </div>
                        </form>
                    @else
                        <div class="address-form__idle">
                            <h2>Address form</h2>
                            <p class="muted">Select an address to edit, or add a new delivery location.</p>
                            <button type="button" class="btn btn-primary" wire:click="startCreate" data-testid="address-form-start">
                                <x-storefront.icon name="plus" class="icon-4" /> Add Delivery Address
                            </button>
                        </div>
                    @endif
                </section>
            </div>

            <ul class="promise-strip">
                <li><x-storefront.icon name="sprout" class="icon-5" /><div><b>Regional Soil Purity</b><p>Traceable native heirloom seeds from certified growers.</p></div></li>
                <li><x-storefront.icon name="clock" class="icon-5" /><div><b>5:00 AM Daily Harvest</b><p>Harvested only after midnight, delivered crisp by breakfast.</p></div></li>
                <li><x-storefront.icon name="box" class="icon-5" /><div><b>Zero-Plastic Packing</b><p>Breathing banana leaf wraps and ventilated wicker baskets.</p></div></li>
            </ul>
        </div>

        @if ($confirming)
            <div class="dialog" id="delete-dialog" data-testid="address-delete-dialog">
                <button type="button" class="dialog__overlay" wire:click="cancelDelete" aria-label="Close"></button>
                <div class="dialog__panel" role="alertdialog" aria-modal="true" aria-labelledby="delete-title" aria-describedby="delete-desc">
                    <h2 class="dialog__title" id="delete-title">Remove this address?</h2>
                    <p class="dialog__desc" id="delete-desc">
                        {{ $confirming->displayLabel() }} address for {{ $confirming->recipient_name }} will be removed.
                        @if ($confirming->is_default && $addresses->count() > 1)
                            Another saved address will become your default.
                        @endif
                    </p>
                    <div class="dialog__footer">
                        <button type="button" class="btn btn-outline" wire:click="cancelDelete" data-testid="address-delete-cancel">Keep Address</button>
                        <button type="button" class="btn btn-primary" wire:click="confirmDelete" data-testid="address-delete-confirm">Remove Address</button>
                    </div>
                </div>
            </div>
        @endif
    </main>

    @include('storefrontend.partials.footer')
</div>
