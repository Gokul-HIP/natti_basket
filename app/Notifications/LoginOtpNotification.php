<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginOtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $code,
        public readonly string $purpose = 'login',
        public readonly int $expiresMinutes = 10,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $action = $this->purpose === 'password_reset' ? 'reset your password' : 'sign in';

        return (new MailMessage)
            ->subject('Your '.brand()->name().' verification code')
            ->greeting('Hello '.$notifiable->name.',')
            ->line("Use this one-time code to {$action}:")
            ->line('**'.$this->code.'**')
            ->line("This code expires in {$this->expiresMinutes} minutes and can only be used once.")
            ->line('If you did not request this code, you can ignore this email.');
    }
}
