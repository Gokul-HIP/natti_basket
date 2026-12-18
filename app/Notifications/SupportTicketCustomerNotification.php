<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupportTicketCustomerNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $ticketCode,
        public readonly string $subjectLine,
        public readonly string $bodyLine,
        public readonly string $actionUrl,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subjectLine)
            ->greeting('Hello '.((string) ($notifiable->name ?? 'there')).',')
            ->line($this->bodyLine)
            ->line('Ticket reference: '.$this->ticketCode)
            ->action('View ticket', $this->actionUrl)
            ->line('Thank you for contacting '.brand()->name().'.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'ticket_code' => $this->ticketCode,
        ];
    }
}
