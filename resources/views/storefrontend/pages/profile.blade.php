{{-- Profile: demo JS owns personal/address/notifications; Livewire owns session security. --}}
<div>
    @include('storefrontend.partials.header')

    <main id="main" class="profile-shell">
        <div class="wrap page-pad">
            <div wire:ignore id="profile-demo-root"></div>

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
