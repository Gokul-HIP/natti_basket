<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffAccountInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly bool $isInitialSetup = true,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Build the mail representation using a secure one-time password setup link.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $expireMinutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        $brandName = brand()->name();

        return (new MailMessage)
            ->subject($this->isInitialSetup
                ? "Activate Your {$brandName} Admin Account"
                : "Reset Your {$brandName} Admin Password")
            ->greeting("Hello {$notifiable->name},")
            ->line($this->isInitialSetup
                ? "An operations account has been created for you on the {$brandName} Admin Panel."
                : "An administrator has initiated a secure password reset for your {$brandName} account.")
            ->action($this->isInitialSetup ? 'Set Password & Activate Account' : 'Reset Password', $resetUrl)
            ->line("This secure link will expire in {$expireMinutes} minutes.")
            ->line("If you did not expect this message, please contact your {$brandName} administrator immediately.");
    }
}
