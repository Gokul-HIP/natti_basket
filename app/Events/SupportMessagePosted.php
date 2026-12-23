<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsOnQueue;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Signals that a message exists on a ticket. The payload is deliberately a pointer
 * (ids only): no body, no attachment names/paths/URLs. Clients re-fetch through the
 * authorised Livewire component, so authorisation is re-checked on every read.
 *
 * Internal notes are only ever sent on staff channels.
 */
class SupportMessagePosted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BroadcastsOnQueue;
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public readonly int $ticketId,
        public readonly string $ticketCode,
        public readonly int $customerProfileId,
        public readonly int $messageId,
        public readonly string $authorSide,
        public readonly bool $isInternal,
    ) {
        $this->dontBroadcastToCurrentUser();
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel(self::staffTicketChannel($this->ticketId)),
            new PrivateChannel(self::staffListChannel()),
        ];

        if (! $this->isInternal) {
            $channels[] = new PrivateChannel(self::customerTicketChannel($this->ticketId));
            $channels[] = new PrivateChannel(self::customerListChannel($this->customerProfileId));
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'SupportMessagePosted';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'ticket_id' => $this->ticketId,
            'ticket_code' => $this->ticketCode,
            'message_id' => $this->messageId,
            'author_side' => $this->authorSide,
            'is_internal' => $this->isInternal,
            'sent_at' => now()->toIso8601String(),
        ];
    }

    public static function staffTicketChannel(int $ticketId): string
    {
        return 'support.tickets.'.$ticketId.'.staff';
    }

    public static function customerTicketChannel(int $ticketId): string
    {
        return 'support.tickets.'.$ticketId.'.customer';
    }

    public static function staffListChannel(): string
    {
        return 'support.staff';
    }

    public static function customerListChannel(int $customerProfileId): string
    {
        return 'support.customers.'.$customerProfileId;
    }
}
