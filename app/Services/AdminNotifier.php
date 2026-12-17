<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\NotificationDeliveryStatus;
use App\Events\AdminNotificationPushed;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\LocalStore;
use App\Models\NotificationLog;
use App\Models\StaffProfile;
use App\Models\User;
use App\Notifications\AdminOperationalNotification;
use App\Support\AdminNotificationRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class AdminNotifier
{
    public function dispatch(AdminOperationalAlertOccurred $event): void
    {
        $setting = AdminNotificationRegistry::settingFor($event->type);

        if (! $setting->enabled) {
            $this->writeLog(
                type: $event->type,
                notifiable: null,
                channel: 'system',
                status: NotificationDeliveryStatus::Skipped,
                payload: [
                    'reason' => 'notification_type_disabled',
                    'title' => $event->title,
                ],
                relatedType: $event->relatedType,
                relatedId: $event->relatedId,
                dedupeKey: $event->dedupeKey,
            );

            return;
        }

        /** @var list<string> $channels */
        $channels = array_values(array_unique(array_filter(
            is_array($setting->channels) ? $setting->channels : [],
            static fn (mixed $channel): bool => is_string($channel) && in_array($channel, ['database', 'mail'], true),
        )));

        if (! $setting->email_enabled) {
            $channels = array_values(array_filter($channels, static fn (string $channel): bool => $channel !== 'mail'));
        }

        if ($channels === []) {
            $channels = ['database'];
        }

        $recipients = $this->resolveEventRecipients($event);

        if ($recipients->isEmpty()) {
            $this->writeLog(
                type: $event->type,
                notifiable: null,
                channel: 'system',
                status: NotificationDeliveryStatus::Skipped,
                payload: [
                    'reason' => 'no_matching_recipients',
                    'title' => $event->title,
                    'assignment_targeted' => $event->type->usesAssignmentRecipients(),
                ],
                relatedType: $event->relatedType,
                relatedId: $event->relatedId,
                dedupeKey: $event->dedupeKey,
            );

            return;
        }

        foreach ($recipients as $recipient) {
            $dedupeKey = $event->dedupeKey !== null
                ? $event->dedupeKey.':user:'.$recipient->id
                : null;

            if ($dedupeKey !== null && $this->wasRecentlyDelivered($event->type, $dedupeKey, $recipient->id)) {
                $this->writeLog(
                    type: $event->type,
                    notifiable: $recipient,
                    channel: 'system',
                    status: NotificationDeliveryStatus::Skipped,
                    payload: [
                        'reason' => 'duplicate_suppressed',
                        'title' => $event->title,
                    ],
                    relatedType: $event->relatedType,
                    relatedId: $event->relatedId,
                    dedupeKey: $dedupeKey,
                );

                continue;
            }

            foreach ($channels as $channel) {
                $this->writeLog(
                    type: $event->type,
                    notifiable: $recipient,
                    channel: $channel,
                    status: NotificationDeliveryStatus::Queued,
                    payload: [
                        'title' => $event->title,
                        'message' => $event->message,
                        'action_url' => $event->actionUrl,
                        'meta' => $event->meta,
                    ],
                    relatedType: $event->relatedType,
                    relatedId: $event->relatedId,
                    dedupeKey: $dedupeKey,
                );
            }

            try {
                $notification = new AdminOperationalNotification(
                    type: $event->type,
                    title: $event->title,
                    message: $event->message,
                    actionUrl: $event->actionUrl,
                    channels: $channels,
                    meta: $event->meta,
                    relatedType: $event->relatedType,
                    relatedId: $event->relatedId,
                    dedupeKey: $dedupeKey,
                );

                Notification::sendNow($recipient, $notification);

                foreach ($channels as $channel) {
                    $this->writeLog(
                        type: $event->type,
                        notifiable: $recipient,
                        channel: $channel,
                        status: NotificationDeliveryStatus::Sent,
                        payload: [
                            'title' => $event->title,
                            'message' => $event->message,
                        ],
                        relatedType: $event->relatedType,
                        relatedId: $event->relatedId,
                        dedupeKey: $dedupeKey,
                    );
                }

                if (in_array('database', $channels, true)) {
                    $this->broadcastCreatedNotification($recipient, $event, $dedupeKey);
                }
            } catch (\Throwable $exception) {
                foreach ($channels as $channel) {
                    $this->writeLog(
                        type: $event->type,
                        notifiable: $recipient,
                        channel: $channel,
                        status: NotificationDeliveryStatus::Failed,
                        payload: [
                            'title' => $event->title,
                            'message' => $event->message,
                        ],
                        relatedType: $event->relatedType,
                        relatedId: $event->relatedId,
                        dedupeKey: $dedupeKey,
                        error: $exception->getMessage(),
                    );
                }
            }
        }
    }

    /**
     * @return Collection<int, User>
     */
    public function resolveEventRecipients(AdminOperationalAlertOccurred $event): Collection
    {
        if ($event->recipientUserIds !== null) {
            return $this->resolveUsersByIds($event->recipientUserIds);
        }

        if ($event->type->usesAssignmentRecipients()) {
            return collect();
        }

        /** @var list<string> $roles */
        $roles = [];
        $setting = AdminNotificationRegistry::settingFor($event->type);
        $roles = array_values(array_unique(array_filter(
            is_array($setting->recipient_roles) ? $setting->recipient_roles : [],
            static fn (mixed $role): bool => is_string($role) && $role !== '',
        )));

        if ($roles === []) {
            $roles = array_map(
                static fn (AdminRole $role): string => $role->value,
                $event->type->defaultRecipientRoles(),
            );
        }

        return $this->resolveRecipients($roles);
    }

    /**
     * @param  list<int|string>  $userIds
     * @return Collection<int, User>
     */
    public function resolveUsersByIds(array $userIds): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn (int|string $id): int => (int) $id,
            $userIds,
        ), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $ids)
            ->where('account_status', AccountStatus::Active)
            ->orderBy('id')
            ->get();
    }

    /**
     * Active staff users assigned to manage a local store.
     *
     * @return Collection<int, User>
     */
    public function resolveStoreManagerUsers(LocalStore $store): Collection
    {
        $userIds = StaffProfile::query()
            ->where('assigned_store_id', $store->id)
            ->pluck('user_id')
            ->all();

        return $this->resolveUsersByIds($userIds)
            ->filter(fn (User $user): bool => $user->hasRole(AdminRole::LocalStoreManager->value)
                || $user->can('local-stores.view-own')
                || $user->can('local-stores.view'))
            ->values();
    }

    /**
     * @param  list<string>  $roles
     * @return Collection<int, User>
     */
    public function resolveRecipients(array $roles): Collection
    {
        $roles = array_values(array_unique($roles));

        return User::query()
            ->where('account_status', AccountStatus::Active)
            ->where(function ($query) use ($roles): void {
                $query->role($roles);

                if (in_array(AdminRole::Admin->value, $roles, true) || in_array(AdminRole::SuperAdmin->value, $roles, true)) {
                    $query->orWhere(fn ($sub) => $sub->role(AdminRole::SuperAdmin->value));
                }
            })
            ->orderBy('id')
            ->get()
            ->unique('id')
            ->values();
    }

    public function markAsRead(User $user, string $notificationId): void
    {
        $notification = $user->notifications()->whereKey($notificationId)->firstOrFail();
        $notification->markAsRead();
    }

    public function markAllAsRead(User $user): int
    {
        $unread = $user->unreadNotifications;

        foreach ($unread as $notification) {
            $notification->markAsRead();
        }

        return $unread->count();
    }

    public function setSoundPreference(User $user, bool $enabled): void
    {
        $user->forceFill([
            'notification_sound_enabled' => $enabled,
        ])->save();
    }

    public function soundEnabledFor(User $user): bool
    {
        return (bool) ($user->notification_sound_enabled ?? true);
    }

    private function broadcastCreatedNotification(
        User $recipient,
        AdminOperationalAlertOccurred $event,
        ?string $dedupeKey,
    ): void {
        $query = $recipient->notifications()->latest();

        if ($dedupeKey !== null) {
            $query->where('data->dedupe_key', $dedupeKey);
        } else {
            $query->where('data->type', $event->type->value);
        }

        $databaseNotification = $query->first();

        if ($databaseNotification === null) {
            return;
        }

        event(new AdminNotificationPushed(
            userId: (int) $recipient->id,
            notificationId: (string) $databaseNotification->id,
            payload: is_array($databaseNotification->data) ? $databaseNotification->data : [],
        ));
    }

    private function wasRecentlyDelivered(AdminNotificationType $type, string $dedupeKey, int $userId): bool
    {
        return NotificationLog::query()
            ->where('notification_type', $type->value)
            ->where('dedupe_key', $dedupeKey)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $userId)
            ->whereIn('status', [
                NotificationDeliveryStatus::Queued->value,
                NotificationDeliveryStatus::Sent->value,
            ])
            ->where('created_at', '>=', now()->subDay())
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeLog(
        AdminNotificationType $type,
        ?User $notifiable,
        string $channel,
        NotificationDeliveryStatus $status,
        array $payload,
        ?string $relatedType,
        int|string|null $relatedId,
        ?string $dedupeKey,
        ?string $error = null,
    ): void {
        NotificationLog::query()->create([
            'uuid' => (string) Str::uuid(),
            'notification_type' => $type->value,
            'notifiable_type' => $notifiable !== null ? $notifiable::class : null,
            'notifiable_id' => $notifiable?->id,
            'channel' => $channel,
            'status' => $status->value,
            'provider_message_id' => null,
            'error' => $error,
            'payload' => $payload,
            'related_type' => $relatedType,
            'related_id' => $relatedId,
            'dedupe_key' => $dedupeKey,
        ]);
    }
}
