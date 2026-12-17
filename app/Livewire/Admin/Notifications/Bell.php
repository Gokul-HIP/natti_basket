<?php

namespace App\Livewire\Admin\Notifications;

use App\Services\AdminNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;

class Bell extends Component
{
    public bool $soundEnabled = true;

    public function mount(AdminNotifier $notifier): void
    {
        $user = auth()->user();
        if ($user !== null) {
            $this->soundEnabled = $notifier->soundEnabledFor($user);
        }
    }

    public function toggleSound(AdminNotifier $notifier): void
    {
        $user = auth()->user();
        if ($user === null || ! Gate::allows('notifications.view')) {
            return;
        }

        $this->soundEnabled = ! $this->soundEnabled;
        $notifier->setSoundPreference($user, $this->soundEnabled);

        $this->dispatch('admin-notifications-sound-updated', enabled: $this->soundEnabled);
        $this->js(
            'window.__naatiUnlockNotificationAudio && window.__naatiUnlockNotificationAudio();'
            .'window.dispatchEvent(new CustomEvent("admin-notifications-sound-updated", { detail: { enabled: '.($this->soundEnabled ? 'true' : 'false').' } }))'
        );

        $this->dispatch(
            'naati-toast',
            type: 'success',
            title: $this->soundEnabled ? 'Notification Sound On' : 'Notification Sound Off',
            message: $this->soundEnabled
                ? 'New alerts will play a short sound.'
                : 'New alerts will stay silent.',
        );
    }

    public function markAsRead(string $notificationId, AdminNotifier $notifier): void
    {
        if (! Gate::allows('notifications.manage')) {
            return;
        }

        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $notifier->markAsRead($user, $notificationId);
        $this->dispatch('admin-notifications-updated');
    }

    public function markAllAsRead(AdminNotifier $notifier): void
    {
        if (! Gate::allows('notifications.manage')) {
            return;
        }

        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $notifier->markAllAsRead($user);
        $this->dispatch('admin-notifications-updated');
    }

    #[On('admin-notifications-updated')]
    #[On('admin-notification-received')]
    public function refreshBell(): void
    {
        // Re-render pulls fresh unread state from the database.
    }

    public function render(): View
    {
        $user = auth()->user();
        $canView = $user !== null && Gate::forUser($user)->allows('notifications.view');

        $unreadCount = 0;
        $recent = collect();

        if ($canView && $user !== null) {
            $unreadCount = $user->unreadNotifications()->count();
            $recent = $user->unreadNotifications()->latest()->limit(8)->get();
            $this->soundEnabled = app(AdminNotifier::class)->soundEnabledFor($user);
        }

        return view('livewire.admin.notifications.bell', [
            'canView' => $canView,
            'unreadCount' => $unreadCount,
            'recent' => $recent,
            'userId' => $user?->id,
        ]);
    }
}
