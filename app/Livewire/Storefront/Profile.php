<?php

namespace App\Livewire\Storefront;

use App\Services\Auth\SessionManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Profile extends Component
{
    public string $password = '';

    public bool $confirmLogoutAll = false;

    public bool $confirmRevokeToken = false;

    #[Locked]
    public string $pendingRevokeToken = '';

    public string $statusMessage = '';

    public string $statusTone = 'success';

    #[On('open-logout-all')]
    public function openLogoutAll(): void
    {
        $this->resetValidation();
        $this->password = '';
        $this->confirmLogoutAll = true;
        $this->confirmRevokeToken = false;
        $this->pendingRevokeToken = '';
    }

    public function closeLogoutAll(): void
    {
        $this->confirmLogoutAll = false;
        $this->password = '';
        $this->resetValidation();
    }

    public function logoutFromAllDevices(SessionManagementService $sessions): mixed
    {
        $user = Auth::user();

        if ($user === null) {
            return $this->redirect(route('login'), navigate: false);
        }

        $this->validate([
            'password' => ['required', 'string'],
        ]);

        try {
            $sessions->assertPassword($user, $this->password);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'password' => $exception->errors()['password'] ?? ['The password is incorrect.'],
            ]);
        }

        $sessions->revokeAllSessions($user);

        Auth::guard('web')->logout();

        $request = request();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        session()->flash('status', 'You have been signed out from all devices.');

        return $this->redirect(route('login'), navigate: false);
    }

    public function confirmRevoke(string $token): void
    {
        $this->resetValidation();
        $this->pendingRevokeToken = $token;
        $this->confirmRevokeToken = true;
        $this->confirmLogoutAll = false;
    }

    public function closeRevoke(): void
    {
        $this->confirmRevokeToken = false;
        $this->pendingRevokeToken = '';
        $this->resetValidation();
    }

    public function revokeDevice(SessionManagementService $sessions): void
    {
        $user = Auth::user();

        if ($user === null) {
            $this->redirect(route('login'), navigate: false);

            return;
        }

        $this->validate([
            'pendingRevokeToken' => ['required', 'string', 'size:64'],
        ]);

        try {
            $sessions->revokeSession(
                $user,
                $this->pendingRevokeToken,
                $this->currentSessionId(),
            );
        } catch (ValidationException $exception) {
            $this->statusTone = 'error';
            $this->statusMessage = $exception->errors()['session'][0]
                ?? 'Unable to sign out that device.';
            $this->closeRevoke();

            return;
        }

        $this->closeRevoke();
        $this->statusTone = 'success';
        $this->statusMessage = 'That device has been signed out.';
    }

    public function render(SessionManagementService $sessions): View
    {
        $user = Auth::user();
        $deviceSessions = $user === null
            ? collect()
            : $sessions->listActiveSessions($user, $this->currentSessionId());

        return view('storefrontend.pages.profile', [
            'deviceSessions' => $deviceSessions,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'My Profile — '.brand()->name(),
            'description' => 'Manage your '.brand()->name().' profile and preferences.',
            'bodyClass' => 'page-body page-profile',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'account-hub',
            ],
            'pageScript' => 'profile',
            'robots' => 'noindex',
        ]);
    }

    private function currentSessionId(): string
    {
        $request = request();

        if ($request->hasSession()) {
            return (string) $request->session()->getId();
        }

        return (string) session()->getId();
    }
}
