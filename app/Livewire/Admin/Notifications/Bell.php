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

    public string $filter = 'all';

    public ?string $lastSeenNotificationId = null;

    public bool $initialized = false;

    public function mount(AdminNotifier $notifier): void
    {
        $user = auth()->user();
        if ($user !== null) {
            $this->soundEnabled = $notifier->soundEnabledFor($user);
            $this->lastSeenNotificationId = $user->unreadNotifications()->latest()->value('id');
        }
        $this->initialized = true;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter === 'unread' ? 'unread' : 'all';
    }

    private function canUseBell(?\App\Models\User $user): bool
    {
        return $user !== null && (
            Gate::forUser($user)->allows('notifications.view')
            || Gate::forUser($user)->allows('delivery-partners.workspace')
        );
    }

    private function canManageOwnNotifications(?\App\Models\User $user): bool
    {
        return $user !== null && (
            Gate::forUser($user)->allows('notifications.manage')
            || Gate::forUser($user)->allows('delivery-partners.workspace')
        );
    }

    public function toggleSound(AdminNotifier $notifier): void
    {
        $user = auth()->user();
        if (! $this->canUseBell($user)) {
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

    public function openNotification(string $notificationId, ?string $actionUrl, AdminNotifier $notifier): mixed
    {
        $user = auth()->user();
        if (! $this->canUseBell($user)) {
            return null;
        }

        if ($this->canManageOwnNotifications($user)) {
            $notifier->markAsRead($user, $notificationId);
            $this->dispatch('admin-notifications-updated');
        }

        if (is_string($actionUrl) && $actionUrl !== '') {
            return $this->redirect($actionUrl, navigate: false);
        }

        return null;
    }

    public function markAsRead(string $notificationId, AdminNotifier $notifier): void
    {
        $user = auth()->user();
        if (! $this->canManageOwnNotifications($user)) {
            return;
        }

        $notifier->markAsRead($user, $notificationId);
        $this->dispatch('admin-notifications-updated');
    }

    public function markAllAsRead(AdminNotifier $notifier): void
    {
        $user = auth()->user();
        if (! $this->canManageOwnNotifications($user)) {
            return;
        }

        $notifier->markAllAsRead($user);
        $this->dispatch('admin-notifications-updated');
    }

    #[On('admin-notifications-updated')]
    #[On('admin-notification-received')]
    public function refreshBell(): void
    {
        $user = auth()->user();
        if (! $this->canUseBell($user)) {
            return;
        }

        $latestUnread = $user->unreadNotifications()->latest()->first();
        if ($this->initialized && $latestUnread !== null && (string) $latestUnread->id !== (string) $this->lastSeenNotificationId) {
            $this->lastSeenNotificationId = (string) $latestUnread->id;
            $data = is_array($latestUnread->data) ? $latestUnread->data : [];
            $payload = [
                'id' => (string) $latestUnread->id,
                'type' => (string) ($data['type'] ?? 'order.placed'),
                'title' => (string) ($data['title'] ?? 'New Notification'),
                'message' => (string) ($data['message'] ?? ''),
                'action_url' => is_string($data['action_url'] ?? null) ? $data['action_url'] : '/admin/notifications',
            ];
            $this->js('window.__naatiAdminPushNotification && window.__naatiAdminPushNotification('.json_encode($payload).')');
        } elseif ($latestUnread === null) {
            $this->lastSeenNotificationId = null;
        }
    }

    public function render(): View
    {
        $user = auth()->user();
        $canView = $this->canUseBell($user);

        $unreadCount = 0;
        $recent = collect();
        $knownIds = [];

        if ($canView && $user !== null) {
            $unreadCount = $user->unreadNotifications()->count();
            $query = $user->notifications()->orderByDesc('created_at')->orderByDesc('id');

            if ($this->filter === 'unread') {
                $query->whereNull('read_at');
            }

            $recent = $query->limit(10)->get();
            $knownIds = $user->unreadNotifications()
                ->latest()
                ->limit(20)
                ->pluck('id')
                ->merge($recent->pluck('id'))
                ->unique()
                ->values()
                ->all();
            $this->soundEnabled = app(AdminNotifier::class)->soundEnabledFor($user);
        }

        return view('livewire.admin.notifications.bell', [
            'canView' => $canView,
            'unreadCount' => $unreadCount,
            'recent' => $recent,
            'knownIds' => $knownIds,
            'userId' => $user?->id,
            'pollSeconds' => (int) config('naatibasket.admin_notifications.poll_seconds', 45),
            'fallbackPollSeconds' => (int) config('naatibasket.admin_notifications.fallback_poll_seconds', 15),
        ]);
    }
}
