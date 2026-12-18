<?php

namespace App\Notifications;

use App\Enums\AdminNotificationType;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminOperationalNotification extends Notification
{
    use Queueable;

    /**
     * @param  list<string>  $channels
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly AdminNotificationType $type,
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $actionUrl,
        public readonly array $channels,
        public readonly array $meta = [],
        public readonly ?string $relatedType = null,
        public readonly int|string|null $relatedId = null,
        public readonly ?string $dedupeKey = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return array_values(array_intersect($this->channels, ['database', 'mail']));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type->value,
            'title' => $this->title,
            'message' => $this->message,
            'action_url' => $this->actionUrl,
            'related_type' => $this->relatedType,
            'related_id' => $this->relatedId,
            'dedupe_key' => $this->dedupeKey,
            'meta' => $this->meta,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('['.brand()->name().'] '.$this->title)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->message);

        if ($this->actionUrl !== null && $this->actionUrl !== '') {
            $mail->action('Open in Admin', $this->actionUrl);
        }

        return $mail->line('You are receiving this because your role is configured for '.$this->type->label().' alerts.');
    }
}
