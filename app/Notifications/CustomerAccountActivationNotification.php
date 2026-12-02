<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerAccountActivationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly bool $isInitialSetup = true,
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
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $expireMinutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject($this->isInitialSetup
                ? 'Activate Your Naatibasket Customer Account'
                : 'Reset Your Naatibasket Account Password')
            ->greeting("Hello {$notifiable->name},")
            ->line($this->isInitialSetup
                ? 'Welcome to Naatibasket! Your customer account has been created.'
                : 'A secure password reset was requested for your Naatibasket account.')
            ->action($this->isInitialSetup ? 'Set Your Password & Activate' : 'Reset Password', $resetUrl)
            ->line("This secure link will expire in {$expireMinutes} minutes.")
            ->line('If you did not request this, please contact Naatibasket customer support.');
    }
}
