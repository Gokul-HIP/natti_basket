{{-- Profile: demo JS owns personal/address/notifications; Livewire owns session security. --}}
<div>
    @include('storefrontend.partials.header')

    <main id="main" class="profile-shell">
        <div class="wrap page-pad">
            <div wire:ignore id="profile-demo-root"></div>

            <section class="plain-card profile-section profile-session-panel" id="devices" aria-labelledby="devices-title">
                <div class="card-head">
                    <div>
                        <h2 id="devices-title">Manage Devices</h2>
                        <p class="muted">Active sessions signed in to your {{ brand()->name() }} account</p>
                    </div>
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

                @if ($deviceSessions->isEmpty())
                    <p class="muted devices-empty">No active devices are listed for this account right now.</p>
                @else
                    <div class="devices-table" role="table" aria-label="Active devices">
                        <div class="devices-table__head" role="row">
                            <span role="columnheader">Device</span>
                            <span role="columnheader">Last active</span>
                            <span role="columnheader">Action</span>
                        </div>
                        @foreach ($deviceSessions as $device)
                            <div class="devices-table__row" role="row">
                                <div role="cell" class="devices-table__device">
                                    <strong>{{ $device['platform'] }} · {{ $device['device'] }}</strong>
                                    @if ($device['ip_address'])
                                        <span class="muted devices-table__ip">{{ $device['ip_address'] }}</span>
                                    @endif
                                </div>
                                <div role="cell" class="devices-table__active">
                                    @if ($device['is_current'])
                                        <span class="mini-tag mini-tag--solid">Current device</span>
                                    @else
                                        <span class="muted">{{ $device['last_active_label'] }}</span>
                                    @endif
                                </div>
                                <div role="cell" class="devices-table__action">
                                    @if ($device['is_current'])
                                        <span class="muted">This device</span>
                                    @else
                                        <button
                                            type="button"
                                            class="btn btn-ghost btn-sm"
                                            wire:click="confirmRevoke('{{ $device['token'] }}')"
                                            wire:loading.attr="disabled"
                                        >
                                            Sign Out
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="devices-actions">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <span data-icon="log-out" data-icon-class="icon-4"></span>
                            Sign Out
                        </button>
                    </form>
                    <button type="button" class="btn btn-ghost btn-sm account-nav__signout" wire:click="openLogoutAll" wire:loading.attr="disabled">
                        <span data-icon="log-out" data-icon-class="icon-4"></span>
                        Sign Out from All Devices
                    </button>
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
