<?php

namespace App\Services;

use App\Enums\SupportTicketEventType;
use App\Enums\SupportTicketStatus;
use App\Events\SupportChatSessionChanged;
use App\Exceptions\SupportChatSessionExpiredException;
use App\Models\SupportChatSession;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Chat session lifecycle for support tickets.
 *
 * Concurrency model: every mutation locks the ticket row first (the same lock the
 * reply/status paths take), then the open session row. Message posting, expiry
 * recording and extension are therefore serialised per ticket, and the database
 * additionally guarantees a single open session per ticket (unique generated column).
 * Server time (now()) is the only clock that matters; clients only render a countdown.
 */
class SupportChatSessionService
{
    private const DUPLICATE_EXTENSION_WINDOW_SECONDS = 5;

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function sessionMinutes(): int
    {
        return max(1, (int) config('naatibasket.support_chat.session_minutes', 60));
    }

    public function extensionMinutes(): int
    {
        return max(1, (int) config('naatibasket.support_chat.extension_minutes', 30));
    }

    public function expiringSeconds(): int
    {
        return max(0, (int) config('naatibasket.support_chat.expiring_minutes', 5)) * 60;
    }

    /**
     * Most recent session (open or ended) for display purposes.
     */
    public function latestFor(SupportTicket $ticket): ?SupportChatSession
    {
        return SupportChatSession::query()
            ->where('support_ticket_id', $ticket->id)
            ->with(['extender:id,name'])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Read model for both UIs.
     *
     * state: none (legacy ticket, session starts on first reply), active, expiring, expired, ended (ticket closed).
     *
     * @return array{
     *     state: string,
     *     can_customer_post: bool,
     *     can_staff_post: bool,
     *     customer_reply_reopens: bool,
     *     expires_at_iso: string|null,
     *     expires_at_ms: int|null,
     *     server_now_ms: int,
     *     remaining_seconds: int,
     *     expiring_seconds: int,
     *     extension_count: int,
     *     last_extended_by: string|null,
     *     last_extended_at: CarbonInterface|null,
     *     started_at: CarbonInterface|null,
     *     extension_minutes: int,
     * }
     */
    public function describe(SupportTicket $ticket): array
    {
        $session = $this->latestFor($ticket);
        $now = now();
        $closed = $ticket->status === SupportTicketStatus::Closed;

        $base = [
            'state' => 'none',
            'can_customer_post' => ! $closed,
            'can_staff_post' => true,
            'customer_reply_reopens' => false,
            'expires_at_iso' => null,
            'expires_at_ms' => null,
            'server_now_ms' => (int) $now->getTimestampMs(),
            'remaining_seconds' => 0,
            'expiring_seconds' => $this->expiringSeconds(),
            'extension_count' => 0,
            'last_extended_by' => null,
            'last_extended_at' => null,
            'started_at' => null,
            'extension_minutes' => $this->extensionMinutes(),
        ];

        if ($session === null) {
            return $base;
        }

        $remaining = $session->remainingSeconds($now);
        $expired = $session->isOpen() && $session->hasExpired($now);

        $state = match (true) {
            ! $session->isOpen() => 'ended',
            $expired => 'expired',
            $remaining <= $this->expiringSeconds() => 'expiring',
            default => 'active',
        };

        $active = in_array($state, ['active', 'expiring'], true);
        $reopensOnReply = $state === 'expired' && $ticket->status === SupportTicketStatus::Resolved;

        return array_merge($base, [
            'state' => $state,
            'can_customer_post' => ! $closed && ($active || $reopensOnReply),
            'can_staff_post' => $active,
            'customer_reply_reopens' => $reopensOnReply,
            'expires_at_iso' => $session->expires_at->toIso8601String(),
            'expires_at_ms' => (int) $session->expires_at->getTimestampMs(),
            'remaining_seconds' => $remaining,
            'extension_count' => $session->extension_count,
            'last_extended_by' => $session->extender?->name,
            'last_extended_at' => $session->last_extended_at,
            'started_at' => $session->started_at,
        ]);
    }

    /**
     * Start the first session of a brand new ticket. Caller owns the transaction.
     */
    public function startForNewTicket(SupportTicket $ticket, User $customer): SupportChatSession
    {
        return $this->openSession($ticket, $customer, SupportTicketEventType::SessionStarted, SupportChatSessionChanged::CHANGE_STARTED);
    }

    /**
     * Must run inside the transaction that already holds the ticket row lock.
     *
     * @throws SupportChatSessionExpiredException
     */
    public function assertCustomerMayPost(SupportTicket $lockedTicket, User $customer): void
    {
        $session = $this->lockOpenSession($lockedTicket);

        if ($session === null) {
            if (! $this->hasAnySession($lockedTicket)) {
                $this->openSession($lockedTicket, $customer, SupportTicketEventType::SessionStarted, SupportChatSessionChanged::CHANGE_STARTED);

                return;
            }

            if ($lockedTicket->status === SupportTicketStatus::Resolved) {
                $this->openSession($lockedTicket, $customer, SupportTicketEventType::SessionReopened, SupportChatSessionChanged::CHANGE_REOPENED);

                return;
            }

            throw SupportChatSessionExpiredException::forCustomer();
        }

        if (! $session->hasExpired()) {
            return;
        }

        if ($lockedTicket->status === SupportTicketStatus::Resolved) {
            $session->update(['ended_at' => now(), 'ended_reason' => 'superseded', 'expired_at' => $session->expired_at ?? now()]);
            $this->openSession($lockedTicket, $customer, SupportTicketEventType::SessionReopened, SupportChatSessionChanged::CHANGE_REOPENED);

            return;
        }

        throw SupportChatSessionExpiredException::forCustomer();
    }

    /**
     * Staff replies (not internal notes) need an active session.
     *
     * @throws SupportChatSessionExpiredException
     */
    public function assertStaffMayReply(SupportTicket $lockedTicket, User $staff): void
    {
        $session = $this->lockOpenSession($lockedTicket);

        if ($session === null) {
            if (! $this->hasAnySession($lockedTicket)) {
                $this->openSession($lockedTicket, $staff, SupportTicketEventType::SessionStarted, SupportChatSessionChanged::CHANGE_STARTED);

                return;
            }

            throw $lockedTicket->status === SupportTicketStatus::Closed
                ? SupportChatSessionExpiredException::forClosedTicket()
                : SupportChatSessionExpiredException::forStaff();
        }

        if ($session->hasExpired()) {
            throw SupportChatSessionExpiredException::forStaff();
        }
    }

    /**
     * Extends (or reopens) the conversation window. Safe to call twice in a row:
     * a repeat by the same actor within a few seconds is reported as a duplicate and changes nothing.
     *
     * @return array{session: SupportChatSession, outcome: 'extended'|'reopened'|'duplicate'}
     */
    public function extend(User $actor, SupportTicket $ticket): array
    {
        Gate::forUser($actor)->authorize('extendSession', $ticket);

        $previousExpiry = null;

        /** @var array{session: SupportChatSession, outcome: 'extended'|'reopened'|'duplicate'} $result */
        $result = DB::transaction(function () use ($actor, $ticket, &$previousExpiry): array {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === SupportTicketStatus::Closed) {
                throw ValidationException::withMessages([
                    'session' => 'This ticket is closed. Reopen the ticket before extending the chat session.',
                ]);
            }

            $session = $this->lockOpenSession($locked);
            $now = now();

            if ($session === null) {
                $isFirst = ! $this->hasAnySession($locked);
                $created = $this->openSession(
                    $locked,
                    $actor,
                    $isFirst ? SupportTicketEventType::SessionStarted : SupportTicketEventType::SessionReopened,
                    $isFirst ? SupportChatSessionChanged::CHANGE_STARTED : SupportChatSessionChanged::CHANGE_REOPENED,
                );
                $created->update(['last_extended_by' => $actor->id, 'last_extended_at' => $now, 'extension_count' => 1]);

                return ['session' => $created->refresh(), 'outcome' => 'reopened'];
            }

            if (
                $session->extension_count > 0
                && $session->last_extended_by === $actor->id
                && $session->last_extended_at !== null
                && $session->last_extended_at->gte($now->copy()->subSeconds(self::DUPLICATE_EXTENSION_WINDOW_SECONDS))
            ) {
                return ['session' => $session, 'outcome' => 'duplicate'];
            }

            $previousExpiry = $session->expires_at;
            $wasExpired = $session->hasExpired($now);
            $base = $wasExpired ? $now : $session->expires_at;
            $newExpiry = $base->copy()->addMinutes($this->extensionMinutes());

            $session->update([
                'expires_at' => $newExpiry,
                'extension_count' => $session->extension_count + 1,
                'last_extended_by' => $actor->id,
                'last_extended_at' => $now,
                'expired_at' => null,
            ]);

            $this->recordEvent(
                $locked,
                $wasExpired ? SupportTicketEventType::SessionReopened : SupportTicketEventType::SessionExtended,
                $previousExpiry->format('Y-m-d H:i'),
                $newExpiry->format('Y-m-d H:i'),
                $actor,
            );

            $this->broadcast(
                $locked,
                $wasExpired ? SupportChatSessionChanged::CHANGE_REOPENED : SupportChatSessionChanged::CHANGE_EXTENDED,
                $newExpiry,
            );

            return ['session' => $session->refresh(), 'outcome' => $wasExpired ? 'reopened' : 'extended'];
        });

        if ($result['outcome'] !== 'duplicate') {
            $this->auditLogger->log(
                action: 'support_ticket.chat_session_'.$result['outcome'],
                subject: $ticket,
                targetLabel: $ticket->ticket_code,
                previousState: ['expires_at' => $previousExpiry?->toIso8601String()],
                newState: [
                    'expires_at' => $result['session']->expires_at->toIso8601String(),
                    'extension_count' => $result['session']->extension_count,
                ],
            );
        }

        return $result;
    }

    /**
     * Idempotently records that an open session has passed its expiry (event + broadcast once).
     * Safe to call from the scheduler, a Livewire refresh, or a rejected reply.
     */
    public function recordExpiryIfDue(SupportTicket $ticket): bool
    {
        return DB::transaction(function () use ($ticket): bool {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->first();
            if ($locked === null) {
                return false;
            }

            $session = $this->lockOpenSession($locked);
            if ($session === null || ! $session->hasExpired() || $session->expired_at !== null) {
                return false;
            }

            $session->update(['expired_at' => now()]);
            $this->recordEvent(
                $locked,
                SupportTicketEventType::SessionExpired,
                $session->expires_at->format('Y-m-d H:i'),
                null,
                null,
            );
            $this->broadcast($locked, SupportChatSessionChanged::CHANGE_EXPIRED, $session->expires_at);

            return true;
        });
    }

    /**
     * Scheduler entry point: backend enforcement does not depend on any browser being open.
     */
    public function sweepExpired(): int
    {
        $count = 0;

        SupportChatSession::query()
            ->open()
            ->whereNull('expired_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->pluck('support_ticket_id')
            ->each(function (int $ticketId) use (&$count): void {
                $ticket = SupportTicket::query()->find($ticketId);
                if ($ticket !== null && $this->recordExpiryIfDue($ticket)) {
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Closing a ticket ends its open session; history and messages stay untouched.
     * Caller holds the ticket row lock.
     */
    public function endForClosedTicket(SupportTicket $lockedTicket): void
    {
        $session = $this->lockOpenSession($lockedTicket);
        if ($session === null) {
            return;
        }

        $session->update(['ended_at' => now(), 'ended_reason' => 'closed']);
        $this->broadcast($lockedTicket, SupportChatSessionChanged::CHANGE_ENDED, $session->expires_at);
    }

    private function hasAnySession(SupportTicket $ticket): bool
    {
        return SupportChatSession::query()->where('support_ticket_id', $ticket->id)->exists();
    }

    private function lockOpenSession(SupportTicket $ticket): ?SupportChatSession
    {
        return SupportChatSession::query()
            ->where('support_ticket_id', $ticket->id)
            ->open()
            ->lockForUpdate()
            ->first();
    }

    private function openSession(SupportTicket $ticket, ?User $actor, SupportTicketEventType $eventType, string $change): SupportChatSession
    {
        $now = now();
        $session = SupportChatSession::query()->create([
            'support_ticket_id' => $ticket->id,
            'started_at' => $now,
            'expires_at' => $now->copy()->addMinutes($this->sessionMinutes()),
            'started_by' => $actor?->id,
        ]);

        $this->recordEvent($ticket, $eventType, null, $session->expires_at->format('Y-m-d H:i'), $actor);
        $this->broadcast($ticket, $change, $session->expires_at);

        return $session;
    }

    private function recordEvent(SupportTicket $ticket, SupportTicketEventType $type, ?string $from, ?string $to, ?User $actor): void
    {
        SupportTicketEvent::query()->create([
            'support_ticket_id' => $ticket->id,
            'event_type' => $type,
            'from_value' => $from,
            'to_value' => $to,
            'actor_user_id' => $actor?->id,
        ]);
    }

    private function broadcast(SupportTicket $ticket, string $change, CarbonInterface $expiresAt): void
    {
        SupportChatSessionChanged::dispatch(
            (int) $ticket->id,
            (string) $ticket->ticket_code,
            (int) $ticket->customer_profile_id,
            $change,
            $expiresAt->toIso8601String(),
        );
    }
}
