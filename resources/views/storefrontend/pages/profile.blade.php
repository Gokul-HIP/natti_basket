{{-- Profile: Blade/Livewire owns customer identity, stats, address, nav & session security; JS owns chrome, icons & comingSoon notices. --}}
<div>
    @include('storefrontend.partials.header')

    <main id="main" class="profile-shell">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <p class="eyebrow">01 / Account • Profile Settings</p>
                    <h1 class="display-title">My Profile</h1>
                </div>
                @if ($hasCustomerProfile)
                    <span class="count-chip member-chip" data-testid="profile-member-chip">
                        <span data-icon="check-circle-2" data-icon-class="icon-4 icon-fill"></span>
                        Member since {{ $memberSinceLabel }} • <b>{{ $freshDispatchesDelivered }} {{ $freshDispatchesDelivered === 1 ? 'Fresh Dispatch Delivered' : 'Fresh Dispatches Delivered' }}</b>
                    </span>
                @elseif ($memberSinceLabel !== '')
                    <span class="count-chip member-chip" data-testid="profile-member-chip">
                        <span data-icon="check-circle-2" data-icon-class="icon-4 icon-fill"></span>
                        Member since {{ $memberSinceLabel }}
                    </span>
                @endif
            </div>

            <div id="profile-notice" class="profile-notice">
                @if ($profileNoticeMessage !== '')
                    <div class="status-banner status-banner--{{ $profileNoticeTone }}" role="status" aria-live="polite" data-testid="profile-notice-banner">
                        <x-storefront.icon :name="$profileNoticeTone === 'info' ? 'info' : 'check-circle-2'" class="icon-5 text-primary" />
                        <p><b>{{ $profileNoticeTitle }}</b> <span class="muted">{{ $profileNoticeMessage }}</span></p>
                        <button type="button" wire:click="dismissProfileNotice" aria-label="Dismiss message">
                            <x-storefront.icon name="x" class="icon-4" />
                        </button>
                    </div>
                @endif
            </div>

            <div class="profile-layout">
                <div class="stack profile-side">
                    <section class="plain-card profile-summary" data-testid="profile-summary">
                        <div class="profile-summary__top">
                            <div class="profile-summary__avatar">
                                <span class="avatar-lg">{{ $initials }}</span>
                                <span data-icon="badge-check" data-icon-class="icon-5 icon-fill profile-summary__badge"></span>
                            </div>
                            <div class="min-0">
                                <h2>{{ $profileUser?->name }}</h2>
                                @if (! empty($profileUser?->mobile_number))
                                    <p class="muted">{{ $profileUser->mobile_number }}</p>
                                @elseif (! empty($profileUser?->email))
                                    <p class="muted">{{ $profileUser->email }}</p>
                                @endif
                                @if ($hasCustomerProfile)
                                    <span class="count-chip profile-summary__patron">
                                        <span data-icon="shield-check" data-icon-class="icon-3"></span> Verified Farm Patron
                                    </span>
                                @endif
                            </div>
                        </div>
                        @if ($hasCustomerProfile)
                            <dl class="profile-summary__stats" style="grid-template-columns: 1fr;">
                                <div>
                                    <dd data-testid="stat-local-farm-spent">{{ $localFarmSpentFormatted }}</dd>
                                    <dt>Local Farm Spent</dt>
                                </div>
                                {{-- TEMPORARILY HIDDEN: Native Produce metric pending unit-conversion support.
                                <div>
                                    <dd data-testid="stat-native-produce">{{ $nativeProduceLabel }}</dd>
                                    <dt>Native Produce</dt>
                                </div>
                                --}}
                            </dl>
                        @endif
                    </section>

                    <nav class="plain-card account-nav" aria-label="Account">
                        <ul>
                            <li>
                                <button type="button" data-nav="profile" aria-current="page">
                                    <span data-icon="user" data-icon-class="icon-4"></span>
                                    <span>My Profile</span>
                                    <span class="nav-rail" aria-hidden="true"></span>
                                </button>
                            </li>
                            @if ($hasCustomerProfile)
                                <li>
                                    <button type="button" data-href="{{ route('storefront.orders') }}" data-testid="nav-orders">
                                        <span data-icon="truck" data-icon-class="icon-4"></span>
                                        <span>My Orders</span>
                                        <small class="pill" data-testid="nav-orders-count">{{ $activeOrdersCount }} Active</small>
                                    </button>
                                </li>
                                <li>
                                    <button type="button" data-href="{{ route('storefront.address') }}" data-testid="nav-addresses">
                                        <span data-icon="map-pin" data-icon-class="icon-4"></span>
                                        <span>Saved Addresses</span>
                                        <small class="meta" data-testid="nav-addresses-count">{{ $savedAddressesCount }} {{ $savedAddressesCount === 1 ? 'Location' : 'Locations' }}</small>
                                    </button>
                                </li>
                                <li>
                                    <button type="button" data-href="{{ route('storefront.wishlist') }}" data-testid="nav-wishlist">
                                        <span data-icon="heart" data-icon-class="icon-4"></span>
                                        <span>My Wishlist</span>
                                        @if ($wishlistCount > 0)
                                            <small class="pill" data-testid="nav-wishlist-count">{{ $wishlistCount }} {{ $wishlistCount === 1 ? 'Item' : 'Items' }}</small>
                                        @endif
                                    </button>
                                </li>
                                <li>
                                    <button type="button" data-href="{{ route('storefront.wallet') }}">
                                        <span data-icon="wallet" data-icon-class="icon-4"></span>
                                        <span>My Wallet</span>
                                    </button>
                                </li>
                                @if (\App\Services\ReferralSettings::enabled())
                                    <li>
                                        <button type="button" data-href="{{ route('storefront.referral') }}" data-testid="nav-referral">
                                            <span data-icon="user-plus" data-icon-class="icon-4"></span>
                                            <span>Refer &amp; Earn</span>
                                        </button>
                                    </li>
                                @endif
                                @if ($subscriptionsAvailable || $mySubscription !== null)
                                    <li>
                                        <button type="button" data-href="{{ $mySubscription !== null ? '#my-subscription' : route('storefront.subscribe') }}" data-testid="nav-subscription">
                                            <x-storefront.icon name="calendar-check" class="icon-4" />
                                            <span>Daily Subscription</span>
                                            @if ($subscriptionSidebarChip !== null)
                                                <small class="pill" data-testid="nav-subscription-chip">{{ $subscriptionSidebarChip }}</small>
                                            @endif
                                        </button>
                                    </li>
                                @endif
                                <li>
                                    <button type="button" data-soon="invoices">
                                        <span data-icon="file-text" data-icon-class="icon-4"></span>
                                        <span>Farm Invoices &amp; Ledger</span>
                                    </button>
                                </li>
                                <li>
                                    <button type="button" data-href="{{ route('storefront.support.index') }}">
                                        <span data-icon="phone" data-icon-class="icon-4"></span>
                                        <span>Contact Us / Support</span>
                                    </button>
                                </li>
                                <li>
                                    <button type="button" data-soon="privacy">
                                        <span data-icon="shield-check" data-icon-class="icon-4"></span>
                                        <span>Privacy &amp; Produce Terms</span>
                                    </button>
                                </li>
                            @endif
                        </ul>
                        <div class="account-nav__foot">
                            <button type="button" class="account-nav__signout" wire:click="openLogoutAll" wire:loading.attr="disabled">
                                <span data-icon="log-out" data-icon-class="icon-4"></span> Sign Out from All Devices
                            </button>
                        </div>
                    </nav>

                    <section class="purity-card">
                        <p class="purity-card__eyebrow">
                            <span data-icon="shield-check" data-icon-class="icon-4"></span> Farm Purity Commitment
                        </p>
                        <p>Every basket delivered to your door undergoes rigorous dawn sorting at our Ramanagara collection hub. Zero cold-storage preservatives.</p>
                        <button type="button" class="text-link" data-soon="certificate">
                            View Hub Inspection Cert <span data-icon="arrow-right" data-icon-class="icon-3"></span>
                        </button>
                    </section>
                </div>

                <div class="stack profile-main">
                    <x-subscription-membership-card
                        :subscription="$mySubscription"
                        :delivered-count="$subscriptionDeliveredCount"
                        :effective-status="$effectiveSubscriptionStatus"
                        :next-scheduled-delivery="$nextScheduledDelivery"
                        :active-pause="$activePause"
                        :upcoming-pauses="$upcomingPauses"
                        :extra-days="$subscriptionExtraDays"
                        :available="$subscriptionsAvailable"
                        :from-price-paise="$subscriptionFromPricePaise"
                        :auto-renew-url="route('storefront.subscription.auto-renew')"
                        :vacation-add-url="route('storefront.subscription.vacations.store')"
                        :vacation-cancel-base-url="url('/api/storefront/subscription/vacations')"
                        :slot-change-url="route('storefront.subscription.slot.update')"
                        :slot-options="$slotOptions"
                        :earliest-vacation-date="$earliestVacationDate"
                        :notice-cutoff-label="$noticeCutoffLabel"
                        :max-pause-days="$maxPauseDays"
                    />

                    <section class="plain-card profile-section" id="personal" data-testid="profile-personal">
                        <div class="card-head">
                            <div>
                                <h2>Personal Information</h2>
                                <p class="muted">Manage your identity and farm contact points</p>
                            </div>
                            @if ($hasCustomerProfile)
                                @if ($editingPersonal)
                                    <div class="profile-edit-actions">
                                        <button
                                            type="button"
                                            class="btn btn-ghost"
                                            wire:click="cancelEditPersonal"
                                            wire:loading.attr="disabled"
                                            data-testid="cancel-personal-btn"
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            type="submit"
                                            form="profile-form"
                                            class="btn btn-primary btn-sm"
                                            wire:loading.attr="disabled"
                                            wire:target="savePersonal"
                                            data-testid="save-personal-btn"
                                        >
                                            <span wire:loading.remove wire:target="savePersonal">Save Changes</span>
                                            <span wire:loading wire:target="savePersonal">Saving…</span>
                                        </button>
                                    </div>
                                @else
                                    <button
                                        type="button"
                                        class="btn btn-secondary btn-sm"
                                        wire:click="startEditPersonal"
                                        wire:loading.attr="disabled"
                                        data-testid="edit-personal-btn"
                                    >
                                        <x-storefront.icon name="pencil" class="icon-4" /> Edit Information
                                    </button>
                                @endif
                            @endif
                        </div>

                        <form id="profile-form" class="profile-form" wire:submit="savePersonal" novalidate>
                            <div class="field">
                                <div class="field-label">
                                    <label for="pf-fullName">Full Name</label>
                                </div>
                                @if ($editingPersonal)
                                    <input
                                        id="pf-fullName"
                                        type="text"
                                        wire:model="fullName"
                                        required
                                        @error('fullName') aria-invalid="true" @enderror
                                    >
                                    @error('fullName')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror
                                @else
                                    <input id="pf-fullName" type="text" readonly value="{{ $profileUser?->name ?? '' }}">
                                @endif
                            </div>

                            <div class="field">
                                <div class="field-label">
                                    <label for="pf-mobile">Registered Mobile</label>
                                    @if ($profileUser?->mobile_verified_at !== null)
                                        <span class="field-verified" data-testid="mobile-verified-badge">
                                            <x-storefront.icon name="check-circle-2" class="icon-3" /> Verified
                                        </span>
                                    @endif
                                </div>
                                <input id="pf-mobile" type="tel" readonly value="{{ $profileUser?->mobile_number ?? 'Not provided' }}">
                            </div>

                            <div class="field">
                                <div class="field-label">
                                    <label for="pf-email">Email Address</label>
                                    @if ($profileUser?->email_verified_at !== null)
                                        <span class="field-verified" data-testid="email-verified-badge">
                                            <x-storefront.icon name="check-circle-2" class="icon-3" /> Verified
                                        </span>
                                    @endif
                                </div>
                                <input id="pf-email" type="email" readonly value="{{ $profileUser?->email ?? '' }}">
                            </div>

                            @if ($hasCustomerProfile)
                                <div class="field">
                                    <div class="field-label">
                                        <label for="pf-dob">Date of Birth</label>
                                    </div>
                                    @if ($editingPersonal)
                                        <input
                                            id="pf-dob"
                                            type="date"
                                            wire:model="dateOfBirth"
                                            max="{{ now()->toDateString() }}"
                                            data-testid="profile-dob-input"
                                            @error('dateOfBirth') aria-invalid="true" @enderror
                                        >
                                        @error('dateOfBirth')
                                            <p class="field-error" role="alert">{{ $message }}</p>
                                        @enderror
                                    @else
                                        <input
                                            id="pf-dob"
                                            type="text"
                                            readonly
                                            value="{{ $customerProfile?->date_of_birth?->format('j F Y') ?? 'Not provided' }}"
                                            data-testid="profile-dob"
                                        >
                                    @endif
                                </div>
                            @endif
                        </form>
                    </section>

                    @if ($hasCustomerProfile)
                        @php
                            $addressTypeValue = $defaultAddress?->address_type?->value;
                            $addressIcon = match ($addressTypeValue) {
                                'home' => 'house',
                                'work' => 'building-2',
                                default => 'map-pin',
                            };
                        @endphp
                        <section class="plain-card profile-section" id="delivery">
                            <div class="card-head">
                                <div>
                                    <h2>Primary Morning Dispatch Address</h2>
                                    <p class="muted">Baskets are delivered directly to this door slot</p>
                                </div>
                                <a class="text-link" href="{{ route('storefront.address') }}">
                                    Manage Addresses <span data-icon="arrow-right" data-icon-class="icon-4"></span>
                                </a>
                            </div>
                            <div class="address-panel">
                                <span class="address-panel__icon">
                                    <span data-icon="{{ $addressIcon }}" data-icon-class="icon-5"></span>
                                </span>
                                <div class="address-panel__body min-0">
                                    @if ($defaultAddress !== null)
                                        <div data-testid="profile-address">
                                            <div class="address-title-row">
                                                <h3>{{ $defaultAddress->displayLabel() }}</h3>
                                                <span class="mini-tag mini-tag--solid">Default</span>
                                            </div>
                                            <p class="address-person">{{ $defaultAddress->recipient_name }} • {{ $defaultAddress->recipient_mobile }}</p>
                                            <div class="muted">
                                                <p>{{ $defaultAddress->address_line_1 }}</p>
                                                @if (! empty($defaultAddress->address_line_2))
                                                    <p>{{ $defaultAddress->address_line_2 }}</p>
                                                @endif
                                                <p>{{ implode(', ', array_filter([$defaultAddress->area, $defaultAddress->city, $defaultAddress->pincode])) }}</p>
                                                @if (! empty($defaultAddress->landmark))
                                                    <p>Landmark: {{ $defaultAddress->landmark }}</p>
                                                @endif
                                            </div>
                                        </div>
                                    @else
                                        <div data-testid="profile-address-empty">
                                            <h3>No delivery address yet</h3>
                                            <a class="btn btn-primary btn-sm" href="{{ route('storefront.address', ['mode' => 'new']) }}">Add Address</a>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </section>

                        {{-- TEMPORARILY HIDDEN: Harvest Notifications & Basket Alerts pending future notification-preference mapping.
                        <section class="plain-card profile-section" id="notifications">
                            <div class="card-head">
                                <div>
                                    <h2>Harvest Notifications &amp; Basket Alerts</h2>
                                    <p class="muted">Stay informed about seasonal yield, dawn sorting alerts, and dispatch updates</p>
                                </div>
                            </div>
                            <div class="notify-grid">
                                <label class="notify-card" for="notif-whatsapp">
                                    <input id="notif-whatsapp" type="checkbox" disabled>
                                    <span>
                                        <span class="notify-card__title">
                                            <span data-icon="message-square" data-icon-class="icon-4 text-primary"></span>
                                            WhatsApp Morning Dispatch Alert
                                        </span>
                                        <span class="muted">Receive live dispatch alerts and dawn harvest photo proofs when your delivery leaves Ramanagara hub.</span>
                                    </span>
                                </label>
                                <label class="notify-card" for="notif-rareDrops">
                                    <input id="notif-rareDrops" type="checkbox" disabled>
                                    <span>
                                        <span class="notify-card__title">
                                            <span data-icon="star" data-icon-class="icon-4 text-primary"></span>
                                            Seasonal Rare Variety Drops
                                        </span>
                                        <span class="muted">Early notice for limited availability items like Tender Avarekalu, Guntur heirloom chilies, and Ooty carrots.</span>
                                    </span>
                                </label>
                                <label class="notify-card" for="notif-customization">
                                    <input id="notif-customization" type="checkbox" disabled>
                                    <span>
                                        <span class="notify-card__title">
                                            <span data-icon="shopping-bag" data-icon-class="icon-4 text-primary"></span>
                                            Weekly Basket Customization Window
                                        </span>
                                        <span class="muted">Gentle reminder 12 hours before harvest locks so you can swap greens, potatoes, or add desi herbs.</span>
                                    </span>
                                </label>
                                <label class="notify-card" for="notif-pickup">
                                    <input id="notif-pickup" type="checkbox" disabled>
                                    <span>
                                        <span class="notify-card__title">
                                            <span data-icon="recycle" data-icon-class="icon-4 text-primary"></span>
                                            Cloth Bag &amp; Basket Pickup Alert
                                        </span>
                                        <span class="muted">Notify me the evening prior so I can set previous cotton crates outside for zero-waste exchange.</span>
                                    </span>
                                </label>
                            </div>
                        </section>
                        --}}

                        {{-- TEMPORARILY HIDDEN: Direct Farmer Support banner pending future traceability map implementation.
                        <section class="support-banner">
                            <span class="support-banner__icon">
                                <span data-icon="tractor" data-icon-class="icon-5"></span>
                            </span>
                            <div class="min-0">
                                <h2>Your Direct Farmer Support</h2>
                                <p class="muted">100% fair price paid to 4 verified family growers across Kolar &amp; Ramanagara</p>
                            </div>
                            <button type="button" class="btn btn-outline btn-sm" data-soon="map">View Harvest Traceability Map</button>
                        </section>
                        --}}
                    @endif
                </div>
            </div>

            @php
                $sortedDevices = $deviceSessions
                    ->sortByDesc(static fn (array $d): int => $d['is_current'] ? PHP_INT_MAX : (int) $d['last_active_at']->timestamp)
                    ->values();
                $sessionCount = $sortedDevices->count();
                $otherCount = $sortedDevices->where('is_current', false)->count();
            @endphp

            <section class="plain-card profile-section profile-session-panel" id="devices" aria-labelledby="devices-title">
                <div class="devices-head">
                    <div>
                        <h2 id="devices-title">Manage Devices</h2>
                        <p class="devices-subtitle">Active sessions signed in to your {{ brand()->name() }} account</p>
                    </div>
                    @if ($sessionCount > 0)
                        <span class="devices-count-pill" data-testid="devices-count-pill">
                            {{ $sessionCount }} {{ $sessionCount === 1 ? 'active session' : 'active sessions' }}
                        </span>
                    @endif
                </div>

                @if ($statusMessage !== '')
                    <div class="status-banner status-banner--{{ $statusTone === 'error' ? 'info' : $statusTone }}" role="status" aria-live="polite">
                        <span data-icon="{{ $statusTone === 'error' ? 'info' : 'check-circle-2' }}" data-icon-class="icon-5 text-primary"></span>
                        <p><b>{{ $statusTone === 'error' ? 'Unable to update devices:' : 'Devices updated:' }}</b> <span class="muted">{{ $statusMessage }}</span></p>
                        <button type="button" wire:click="$set('statusMessage', '')" aria-label="Dismiss message">
                            <span data-icon="x" data-icon-class="icon-4"></span>
                        </button>
                    </div>
                @endif

                @if ($sortedDevices->isEmpty())
                    <p class="muted devices-empty">No active devices are listed for this account right now.</p>
                @else
                    <ul class="devices-list" aria-label="Active devices" data-testid="devices-list">
                        @foreach ($sortedDevices as $device)
                            @php
                                $browser = trim((string) ($device['device'] ?? ''));
                                $platform = trim((string) ($device['platform'] ?? ''));
                                $isKnownBrowser = $browser !== '' && strcasecmp($browser, 'Unknown') !== 0 && stripos($browser, 'Unknown') === false;
                                $isKnownPlatform = $platform !== '' && strcasecmp($platform, 'Unknown') !== 0 && stripos($platform, 'Unknown') === false;
                                $deviceTitle = ($isKnownBrowser && $isKnownPlatform)
                                    ? "{$browser} on {$platform}"
                                    : 'Unknown device';

                                $platformLower = strtolower($platform);
                                $deviceKind = str_contains($platformLower, 'ipad') || str_contains($platformLower, 'tablet')
                                    ? 'tablet'
                                    : ((str_contains($platformLower, 'ios') || str_contains($platformLower, 'iphone') || str_contains($platformLower, 'android') || str_contains($platformLower, 'mobile'))
                                        ? 'phone'
                                        : 'desktop');

                                $ip = trim((string) ($device['ip_address'] ?? ''));
                                $activity = $device['is_current'] ? 'Active now' : (string) $device['last_active_label'];
                                $metaLine = $ip !== '' ? "{$ip} • {$activity}" : $activity;
                            @endphp
                            <li
                                class="device-row{{ $device['is_current'] ? ' is-current' : '' }}"
                                wire:key="device-{{ $device['token'] }}"
                                data-testid="device-row-{{ $device['is_current'] ? 'current' : $device['token'] }}"
                            >
                                <span class="device-row__icon" aria-hidden="true">
                                    @if ($deviceKind === 'phone')
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/></svg>
                                    @elseif ($deviceKind === 'tablet')
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect width="16" height="20" x="4" y="2" rx="2" ry="2"/><line x1="12" x2="12.01" y1="18" y2="18"/></svg>
                                    @else
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M20 16V7a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v9m16 0H4m16 0 1.28 2.55a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45L4 16"/></svg>
                                    @endif
                                </span>

                                <div class="device-row__info">
                                    <p class="device-row__title">{{ $deviceTitle }}</p>
                                    <p class="device-row__meta">{{ $metaLine }}</p>
                                </div>

                                <div class="device-row__action">
                                    @if ($device['is_current'])
                                        <span class="device-current-pill" data-testid="device-current-pill">
                                            <span class="device-current-dot" aria-hidden="true"></span>
                                            <span>This device</span>
                                        </span>
                                    @else
                                        <button
                                            type="button"
                                            class="btn btn-outline device-signout-btn"
                                            wire:click="confirmRevoke('{{ $device['token'] }}')"
                                            wire:loading.attr="disabled"
                                            aria-label="Sign out {{ $deviceTitle }}{{ $ip !== '' ? ', '.$ip : '' }}"
                                            data-testid="device-signout-{{ $device['token'] }}"
                                        >
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                                            <span>Sign out</span>
                                        </button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    @if ($otherCount === 0)
                        <p class="devices-quiet" data-testid="devices-no-others">No other devices are signed in.</p>
                    @endif
                @endif

                <div class="devices-footer">
                    <div class="devices-actions">
                        <form method="POST" action="{{ route('logout') }}" class="devices-action-form">
                            @csrf
                            <button type="submit" class="btn btn-secondary devices-this-btn" data-testid="devices-signout-this">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                                <span>Sign out of this device</span>
                            </button>
                        </form>
                        @if ($otherCount > 0)
                            <button
                                type="button"
                                class="btn btn-outline devices-all-btn"
                                wire:click="openLogoutAll"
                                wire:loading.attr="disabled"
                                data-testid="devices-signout-all"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                                <span>Sign out from all devices</span>
                            </button>
                        @endif
                    </div>
                    <p class="devices-help">If you see a device you don't recognise, sign out from it and change your password.</p>
                </div>
            </section>
        </div>
    </main>

    @include('storefrontend.partials.footer')

    @if ($confirmLogoutAll)
        <div class="dialog" wire:ignore.self>
            <button type="button" class="dialog__overlay" wire:click="closeLogoutAll" aria-label="Close"></button>
            <div class="dialog__panel" role="alertdialog" aria-modal="true" aria-labelledby="signout-all-title">
                <h2 class="dialog__title" id="signout-all-title">Sign out from all devices?</h2>
                <p class="dialog__desc">
                    Enter your password to end every active {{ brand()->name() }} session, including this one. You will need to sign in again on each device.
                </p>
                <form wire:submit="logoutFromAllDevices" class="devices-confirm-form">
                    <div class="field">
                        <label for="logout-all-password">Current password</label>
                        <input
                            id="logout-all-password"
                            type="password"
                            wire:model="password"
                            autocomplete="current-password"
                            required
                            @error('password') aria-invalid="true" @enderror
                        >
                        @error('password')
                            <p class="field-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="dialog__footer">
                        <button type="button" class="btn btn-secondary" wire:click="closeLogoutAll" wire:loading.attr="disabled">
                            Stay signed in
                        </button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="logoutFromAllDevices">
                            <span wire:loading.remove wire:target="logoutFromAllDevices">Sign out everywhere</span>
                            <span wire:loading wire:target="logoutFromAllDevices">Signing out…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($confirmRevokeToken)
        <div class="dialog" wire:ignore.self>
            <button type="button" class="dialog__overlay" wire:click="closeRevoke" aria-label="Close"></button>
            <div class="dialog__panel" role="alertdialog" aria-modal="true" aria-labelledby="signout-device-title">
                <h2 class="dialog__title" id="signout-device-title">Sign out this device?</h2>
                <p class="dialog__desc">
                    That device will need to sign in again. Your other sessions, including this one, will stay signed in.
                </p>
                <div class="dialog__footer">
                    <button type="button" class="btn btn-secondary" wire:click="closeRevoke" wire:loading.attr="disabled">
                        Cancel
                    </button>
                    <button type="button" class="btn btn-primary" wire:click="revokeDevice" wire:loading.attr="disabled" wire:target="revokeDevice">
                        <span wire:loading.remove wire:target="revokeDevice">Sign Out</span>
                        <span wire:loading wire:target="revokeDevice">Signing out…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
