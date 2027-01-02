<?php

namespace App\Livewire\Admin\Notifications;

use App\Enums\NotificationDeliveryStatus;
use App\Models\NotificationLog;
use App\Services\AdminNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $statusFilter = 'all';

    public string $logStatusFilter = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && (
                Gate::forUser($user)->allows('notifications.view')
                || Gate::forUser($user)->allows('delivery-partners.workspace')
            ),
            403
        );
    }

    public function setStatusFilter(string $filter): void
    {
        $this->statusFilter = in_array($filter, ['all', 'unread', 'read'], true) ? $filter : 'all';
        $this->resetPage('notificationsPage');
    }

    public function setLogStatusFilter(string $status): void
    {
        $this->logStatusFilter = $status;
        $this->resetPage('logsPage');
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage('notificationsPage');
    }

    public function updatedLogStatusFilter(): void
    {
        $this->resetPage('logsPage');
    }

    public function markAsRead(string $notificationId, AdminNotifier $notifier): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && (
                Gate::forUser($user)->allows('notifications.manage')
                || Gate::forUser($user)->allows('delivery-partners.workspace')
            ),
            403
        );

        $notifier->markAsRead($user, $notificationId);

        $this->dispatch('naati-toast', type: 'success', title: 'Notification Read', message: 'Marked as read.');
        $this->dispatch('admin-notifications-updated');
    }

    public function markAllAsRead(AdminNotifier $notifier): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && (
                Gate::forUser($user)->allows('notifications.manage')
                || Gate::forUser($user)->allows('delivery-partners.workspace')
            ),
            403
        );

        $count = $notifier->markAllAsRead($user);

        $this->dispatch(
            'naati-toast',
            type: 'success',
            title: 'Notifications Cleared',
            message: $count > 0 ? "Marked {$count} notification(s) as read." : 'No unread notifications.',
        );
        $this->dispatch('admin-notifications-updated');
    }

    #[On('admin-notification-received')]
    #[On('admin-notifications-updated')]
    public function refreshInbox(): void
    {
        // Real-time Echo events re-render inbox + delivery log from persisted rows.
    }

    public function render(): View
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $notificationsQuery = $user->notifications()->orderByDesc('created_at')->orderByDesc('id');

        if ($this->statusFilter === 'unread') {
            $notificationsQuery->whereNull('read_at');
        } elseif ($this->statusFilter === 'read') {
            $notificationsQuery->whereNotNull('read_at');
        }

        $notifications = $notificationsQuery->paginate(20, pageName: 'notificationsPage');

        $logs = Gate::forUser($user)->allows('notifications.view')
            ? NotificationLog::query()
                ->with('notifiable')
                ->when($this->logStatusFilter !== '', fn ($query) => $query->where('status', $this->logStatusFilter))
                ->latest('id')
                ->paginate(15, pageName: 'logsPage')
            : NotificationLog::query()->whereRaw('1 = 0')->paginate(15, pageName: 'logsPage');

        return view('livewire.admin.notifications.index', [
            'notifications' => $notifications,
            'logs' => $logs,
            'unreadCount' => $user->unreadNotifications()->count(),
            'userId' => $user->id,
            'logStatusOptions' => [
                NotificationDeliveryStatus::Queued->value => NotificationDeliveryStatus::Queued->label(),
                NotificationDeliveryStatus::Sent->value => NotificationDeliveryStatus::Sent->label(),
                NotificationDeliveryStatus::Failed->value => NotificationDeliveryStatus::Failed->label(),
                NotificationDeliveryStatus::Skipped->value => NotificationDeliveryStatus::Skipped->label(),
            ],
        ])->layout('layouts.admin', [
            'title' => 'Notifications',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'Notifications'],
            ],
        ]);
    }
}
