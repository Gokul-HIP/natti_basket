<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsOnQueue;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Chat session lifecycle change: started, extended, expired or reopened.
 * Visible to both sides of the conversation (no staff-only data inside).
 */
class SupportChatSessionChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BroadcastsOnQueue;
    use Dispatchable;
    use InteractsWithSockets;

    public const CHANGE_STARTED = 'started';

    public const CHANGE_EXTENDED = 'extended';

    public const CHANGE_EXPIRED = 'expired';

    public const CHANGE_REOPENED = 'reopened';

    public const CHANGE_ENDED = 'ended';

    public function __construct(
        public readonly int $ticketId,
        public readonly string $ticketCode,
        public readonly int $customerProfileId,
        public readonly string $change,
        public readonly string $expiresAtIso,
    ) {
        $this->dontBroadcastToCurrentUser();
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(SupportMessagePosted::staffTicketChannel($this->ticketId)),
            new PrivateChannel(SupportMessagePosted::customerTicketChannel($this->ticketId)),
            new PrivateChannel(SupportMessagePosted::staffListChannel()),
            new PrivateChannel(SupportMessagePosted::customerListChannel($this->customerProfileId)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'SupportChatSessionChanged';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'ticket_id' => $this->ticketId,
            'ticket_code' => $this->ticketCode,
            'change' => $this->change,
            'expires_at' => $this->expiresAtIso,
            'sent_at' => now()->toIso8601String(),
        ];
    }
}
