<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\SupportTicketAuthorSide;
use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketEventType;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Events\SupportMessagePosted;
use App\Exceptions\SupportChatSessionExpiredException;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketEvent;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Notifications\SupportTicketCustomerNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class SupportTicketService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly SupportTicketMediaService $media,
        private readonly AuditLogger $auditLogger,
        private readonly SupportChatSessionService $sessions,
    ) {}

    /**
     * @param  array{
     *     category: string,
     *     subject: string,
     *     body: string,
     *     priority?: string,
     *     order_id?: int|null,
     *     attachments?: list<UploadedFile>
     * }  $data
     */
    public function createForCustomer(User $customer, array $data): SupportTicket
    {
        $profile = $this->requireCustomerProfile($customer);
        $category = SupportTicketCategory::tryFrom((string) ($data['category'] ?? ''));
        $priority = SupportTicketPriority::tryFrom((string) ($data['priority'] ?? SupportTicketPriority::Normal->value))
            ?? SupportTicketPriority::Normal;
        $subject = trim((string) ($data['subject'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        $orderId = isset($data['order_id']) ? (int) $data['order_id'] : null;
        /** @var list<UploadedFile> $uploads */
        $uploads = array_values(array_filter($data['attachments'] ?? [], fn ($file): bool => $file instanceof UploadedFile));

        if ($category === null) {
            throw ValidationException::withMessages(['category' => 'Choose a valid ticket category.']);
        }
        if ($subject === '' || mb_strlen($subject) > 180) {
            throw ValidationException::withMessages(['subject' => 'Subject is required (max 180 characters).']);
        }
        if ($body === '' || mb_strlen($body) > 5000) {
            throw ValidationException::withMessages(['body' => 'Description is required (max 5000 characters).']);
        }
        if (count($uploads) > SupportTicketMediaService::MAX_FILES_PER_MESSAGE) {
            throw ValidationException::withMessages([
                'attachments' => 'You may attach up to '.SupportTicketMediaService::MAX_FILES_PER_MESSAGE.' files.',
            ]);
        }

        $order = null;
        if ($orderId !== null && $orderId > 0) {
            $order = Order::query()
                ->whereKey($orderId)
                ->where('customer_profile_id', $profile->id)
                ->first();
            if ($order === null || ! Gate::forUser($customer)->allows('view', $order)) {
                throw ValidationException::withMessages(['order_id' => 'You can only link one of your own orders.']);
            }
        }

        $ticket = $this->sequences->withRetry(function () use ($customer, $profile, $category, $priority, $subject, $body, $order, $uploads): SupportTicket {
            return DB::transaction(function () use ($customer, $profile, $category, $priority, $subject, $body, $order, $uploads): SupportTicket {
                $ticket = SupportTicket::query()->create([
                    'ticket_code' => $this->sequences->nextCode('support_ticket_code', 'NB-TKT-', 5),
                    'customer_profile_id' => $profile->id,
                    'order_id' => $order?->id,
                    'category' => $category,
                    'subject' => $subject,
                    'priority' => $priority,
                    'status' => SupportTicketStatus::Open,
                    'created_by' => $customer->id,
                    'last_customer_reply_at' => now(),
                ]);

                $message = SupportTicketMessage::query()->create([
                    'support_ticket_id' => $ticket->id,
                    'author_user_id' => $customer->id,
                    'author_side' => SupportTicketAuthorSide::Customer,
                    'body' => $body,
                    'is_internal' => false,
                ]);

                $this->storeAttachments($ticket, $message, $customer, $uploads);
                $this->recordEvent($ticket, SupportTicketEventType::Created, null, SupportTicketStatus::Open->value, $customer);
                $this->sessions->startForNewTicket($ticket, $customer);

                return $ticket->fresh(['messages', 'attachments', 'order']) ?? $ticket;
            });
        });

        $this->auditLogger->log(
            action: 'support_ticket.created',
            subject: $ticket,
            targetLabel: $ticket->ticket_code,
            newState: [
                'category' => $ticket->category->value,
                'priority' => $ticket->priority->value,
                'has_order' => $ticket->order_id !== null,
            ],
        );

        $this->notifyAdminsTicketCreated($ticket);

        $firstMessage = $ticket->messages->first();
        if ($firstMessage !== null) {
            $this->broadcastMessage($ticket, $firstMessage);
        }

        return $ticket;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    public function replyAsCustomer(User $customer, SupportTicket $ticket, string $body, array $uploads = []): SupportTicketMessage
    {
        Gate::forUser($customer)->authorize('reply', $ticket);
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw ValidationException::withMessages(['body' => 'Reply is required (max 5000 characters).']);
        }
        if (count($uploads) > SupportTicketMediaService::MAX_FILES_PER_MESSAGE) {
            throw ValidationException::withMessages([
                'attachments' => 'You may attach up to '.SupportTicketMediaService::MAX_FILES_PER_MESSAGE.' files.',
            ]);
        }

        $previousStatus = $ticket->status;
        $reopened = false;

        try {
            $message = $this->postCustomerReply($customer, $ticket, $body, $uploads, $previousStatus, $reopened);
        } catch (SupportChatSessionExpiredException $exception) {
            $this->sessions->recordExpiryIfDue($ticket);

            throw ValidationException::withMessages(['body' => $exception->getMessage()]);
        }

        $this->auditLogger->log(
            action: 'support_ticket.customer_replied',
            subject: $ticket,
            targetLabel: $ticket->ticket_code,
            newState: ['reopened' => $reopened],
        );

        $this->notifyAdminsCustomerReplied($ticket->fresh() ?? $ticket);
        $this->broadcastMessage($ticket, $message);

        return $message;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    private function postCustomerReply(
        User $customer,
        SupportTicket $ticket,
        string $body,
        array $uploads,
        SupportTicketStatus $previousStatus,
        bool &$reopened,
    ): SupportTicketMessage {
        return DB::transaction(function () use ($customer, $ticket, $body, $uploads, $previousStatus, &$reopened): SupportTicketMessage {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->allowsCustomerReply()) {
                throw ValidationException::withMessages(['body' => 'This ticket is closed and cannot accept replies.']);
            }

            $this->sessions->assertCustomerMayPost($locked, $customer);

            $message = SupportTicketMessage::query()->create([
                'support_ticket_id' => $locked->id,
                'author_user_id' => $customer->id,
                'author_side' => SupportTicketAuthorSide::Customer,
                'body' => $body,
                'is_internal' => false,
            ]);

            $this->storeAttachments($locked, $message, $customer, $uploads);

            $updates = ['last_customer_reply_at' => now()];
            if (in_array($locked->status, [SupportTicketStatus::Resolved, SupportTicketStatus::PendingCustomer], true)) {
                $updates['status'] = SupportTicketStatus::Open;
                $updates['resolved_at'] = null;
                $updates['closed_at'] = null;
                $reopened = $locked->status === SupportTicketStatus::Resolved;
            } elseif ($locked->status === SupportTicketStatus::Assigned) {
                $updates['status'] = SupportTicketStatus::PendingStaff;
            }

            $locked->update($updates);

            if ($reopened) {
                $this->recordEvent($locked, SupportTicketEventType::Reopened, $previousStatus->value, SupportTicketStatus::Open->value, $customer);
            } elseif (($updates['status'] ?? null) instanceof SupportTicketStatus || isset($updates['status'])) {
                $to = $locked->fresh()?->status->value ?? SupportTicketStatus::Open->value;
                if ($to !== $previousStatus->value) {
                    $this->recordEvent($locked, SupportTicketEventType::StatusChanged, $previousStatus->value, $to, $customer);
                }
            }

            $this->recordEvent($locked, SupportTicketEventType::MessagePosted, null, 'customer', $customer);

            return $message;
        });
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    public function replyAsStaff(
        User $staff,
        SupportTicket $ticket,
        string $body,
        bool $internal = false,
        array $uploads = [],
        ?SupportTicketStatus $nextStatus = null,
    ): SupportTicketMessage {
        Gate::forUser($staff)->authorize('respond', $ticket);
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw ValidationException::withMessages(['body' => 'Reply is required (max 5000 characters).']);
        }
        if (count($uploads) > SupportTicketMediaService::MAX_FILES_PER_MESSAGE) {
            throw ValidationException::withMessages([
                'attachments' => 'You may attach up to '.SupportTicketMediaService::MAX_FILES_PER_MESSAGE.' files.',
            ]);
        }

        $previousStatus = $ticket->status;

        try {
            $message = $this->postStaffMessage($staff, $ticket, $body, $internal, $uploads, $nextStatus, $previousStatus);
        } catch (SupportChatSessionExpiredException $exception) {
            $this->sessions->recordExpiryIfDue($ticket);

            throw ValidationException::withMessages(['body' => $exception->getMessage()]);
        }

        $this->auditLogger->log(
            action: $internal ? 'support_ticket.internal_note' : 'support_ticket.staff_replied',
            subject: $ticket,
            targetLabel: $ticket->ticket_code,
            newState: ['internal' => $internal],
        );

        $fresh = $ticket->fresh() ?? $ticket;
        if (! $internal) {
            $this->notifyCustomerStaffReplied($fresh);
            if ($fresh->status === SupportTicketStatus::Resolved) {
                $this->notifyCustomerResolved($fresh);
            }
        }
        $this->broadcastMessage($fresh, $message);

        return $message;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    private function postStaffMessage(
        User $staff,
        SupportTicket $ticket,
        string $body,
        bool $internal,
        array $uploads,
        ?SupportTicketStatus $nextStatus,
        SupportTicketStatus $previousStatus,
    ): SupportTicketMessage {
        return DB::transaction(function () use ($staff, $ticket, $body, $internal, $uploads, $nextStatus, $previousStatus): SupportTicketMessage {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! $internal) {
                $this->sessions->assertStaffMayReply($locked, $staff);
            }

            $message = SupportTicketMessage::query()->create([
                'support_ticket_id' => $locked->id,
                'author_user_id' => $staff->id,
                'author_side' => SupportTicketAuthorSide::Staff,
                'body' => $body,
                'is_internal' => $internal,
            ]);

            $this->storeAttachments($locked, $message, $staff, $uploads);

            $updates = [];
            if (! $internal) {
                $updates['last_staff_reply_at'] = now();
                $target = $nextStatus ?? SupportTicketStatus::PendingCustomer;
                if ($target === SupportTicketStatus::Resolved) {
                    Gate::forUser($staff)->authorize('resolve', $locked);
                    $updates['status'] = SupportTicketStatus::Resolved;
                    $updates['resolved_at'] = now();
                } elseif ($target === SupportTicketStatus::Closed) {
                    Gate::forUser($staff)->authorize('resolve', $locked);
                    $updates['status'] = SupportTicketStatus::Closed;
                    $updates['closed_at'] = now();
                    $updates['resolved_at'] = $locked->resolved_at ?? now();
                } else {
                    $updates['status'] = $target;
                }
            }

            if ($updates !== []) {
                $locked->update($updates);
                $fresh = $locked->fresh() ?? $locked;
                if ($fresh->status !== $previousStatus) {
                    $this->recordEvent(
                        $fresh,
                        SupportTicketEventType::StatusChanged,
                        $previousStatus->value,
                        $fresh->status->value,
                        $staff,
                    );
                }
                if ($fresh->status === SupportTicketStatus::Closed) {
                    $this->sessions->endForClosedTicket($fresh);
                }
            }

            $this->recordEvent($locked, SupportTicketEventType::MessagePosted, null, $internal ? 'staff_internal' : 'staff', $staff);

            return $message;
        });
    }

    private function broadcastMessage(SupportTicket $ticket, SupportTicketMessage $message): void
    {
        SupportMessagePosted::dispatch(
            (int) $ticket->id,
            (string) $ticket->ticket_code,
            (int) $ticket->customer_profile_id,
            (int) $message->id,
            $message->author_side->value,
            (bool) $message->is_internal,
        );
    }

    public function assign(User $actor, SupportTicket $ticket, ?User $assignee): SupportTicket
    {
        Gate::forUser($actor)->authorize('assign', $ticket);

        if ($assignee !== null && ! $assignee->can('support.respond')) {
            throw ValidationException::withMessages([
                'assigned_to' => 'Assignee must be able to respond to support tickets.',
            ]);
        }

        $previous = $ticket->assigned_to;
        $previousStatus = $ticket->status;

        $updated = DB::transaction(function () use ($actor, $ticket, $assignee, $previousStatus): SupportTicket {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'assigned_to' => $assignee?->id,
                'assigned_by' => $actor->id,
                'assigned_at' => $assignee !== null ? now() : null,
                'status' => $assignee !== null && in_array($locked->status, [SupportTicketStatus::Open, SupportTicketStatus::PendingStaff], true)
                    ? SupportTicketStatus::Assigned
                    : $locked->status,
            ]);

            $fresh = $locked->fresh() ?? $locked;
            $this->recordEvent(
                $fresh,
                SupportTicketEventType::Assigned,
                $previousStatus->value,
                $fresh->status->value,
                $actor,
                reason: null,
                metadata: ['assigned_to' => $assignee?->id],
            );

            if ($fresh->status !== $previousStatus) {
                $this->recordEvent($fresh, SupportTicketEventType::StatusChanged, $previousStatus->value, $fresh->status->value, $actor);
            }

            return $fresh;
        });

        $this->auditLogger->log(
            action: 'support_ticket.assigned',
            subject: $updated,
            targetLabel: $updated->ticket_code,
            previousState: ['assigned_to' => $previous],
            newState: ['assigned_to' => $updated->assigned_to],
        );

        if ($assignee !== null) {
            $this->notifyAssignee($updated, $assignee);
        }

        return $updated;
    }

    public function updateStatus(User $actor, SupportTicket $ticket, SupportTicketStatus $status): SupportTicket
    {
        if (in_array($status, [SupportTicketStatus::Resolved, SupportTicketStatus::Closed], true)) {
            Gate::forUser($actor)->authorize('resolve', $ticket);
        } else {
            Gate::forUser($actor)->authorize('updateStatus', $ticket);
        }

        $previous = $ticket->status;
        if ($previous === $status) {
            return $ticket;
        }

        $updated = DB::transaction(function () use ($actor, $ticket, $status, $previous): SupportTicket {
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $payload = ['status' => $status];
            if ($status === SupportTicketStatus::Resolved) {
                $payload['resolved_at'] = now();
            }
            if ($status === SupportTicketStatus::Closed) {
                $payload['closed_at'] = now();
                $payload['resolved_at'] = $locked->resolved_at ?? now();
            }
            if (in_array($status, [SupportTicketStatus::Open, SupportTicketStatus::Assigned, SupportTicketStatus::PendingCustomer, SupportTicketStatus::PendingStaff], true)) {
                $payload['resolved_at'] = null;
                $payload['closed_at'] = null;
            }

            $locked->update($payload);
            $fresh = $locked->fresh() ?? $locked;
            $this->recordEvent($fresh, SupportTicketEventType::StatusChanged, $previous->value, $status->value, $actor);
            if ($status === SupportTicketStatus::Closed) {
                $this->sessions->endForClosedTicket($fresh);
            }

            return $fresh;
        });

        $this->auditLogger->log(
            action: 'support_ticket.status_changed',
            subject: $updated,
            targetLabel: $updated->ticket_code,
            previousState: ['status' => $previous->value],
            newState: ['status' => $status->value],
        );

        if ($status === SupportTicketStatus::Resolved) {
            $this->notifyCustomerResolved($updated);
        }

        return $updated;
    }

    /**
     * @param  array{status?: string|null, priority?: string|null, assigned_to?: int|null, search?: string|null}  $filters
     */
    public function paginateForAdmin(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = SupportTicket::query()
            ->with(['customerProfile.user', 'assignee', 'order'])
            ->withCount('attachments')
            ->orderByDesc('updated_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }
        if (array_key_exists('assigned_to', $filters) && $filters['assigned_to'] !== null && $filters['assigned_to'] !== '') {
            if ((string) $filters['assigned_to'] === 'unassigned') {
                $query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', (int) $filters['assigned_to']);
            }
        }
        if (! empty($filters['search'])) {
            $term = '%'.trim((string) $filters['search']).'%';
            $query->where(function (Builder $builder) use ($term): void {
                $builder->where('ticket_code', 'like', $term)
                    ->orWhere('subject', 'like', $term);
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  'all'|'open'|'resolved'|'closed'|null  $statusGroup
     */
    public function paginateForCustomer(User $customer, int $perPage = 10, ?string $statusGroup = null): LengthAwarePaginator
    {
        $profile = $this->requireCustomerProfile($customer);

        $query = SupportTicket::query()
            ->where('customer_profile_id', $profile->id)
            ->with(['order'])
            ->withCount(['messages', 'attachments'])
            ->orderByDesc('updated_at');

        $this->applyCustomerStatusGroup($query, $statusGroup);

        return $query->paginate($perPage);
    }

    /**
     * @return array{all: int, open: int, resolved: int, closed: int}
     */
    public function customerStatusCounts(User $customer): array
    {
        $profile = $this->requireCustomerProfile($customer);
        $base = SupportTicket::query()->where('customer_profile_id', $profile->id);

        return [
            'all' => (clone $base)->count(),
            'open' => (clone $base)->whereIn('status', [
                SupportTicketStatus::Open->value,
                SupportTicketStatus::Assigned->value,
                SupportTicketStatus::PendingCustomer->value,
                SupportTicketStatus::PendingStaff->value,
            ])->count(),
            'resolved' => (clone $base)->where('status', SupportTicketStatus::Resolved->value)->count(),
            'closed' => (clone $base)->where('status', SupportTicketStatus::Closed->value)->count(),
        ];
    }

    /**
     * @param  Builder<SupportTicket>  $query
     */
    private function applyCustomerStatusGroup(Builder $query, ?string $statusGroup): void
    {
        $group = $statusGroup ?: 'all';

        if ($group === 'open') {
            $query->whereIn('status', [
                SupportTicketStatus::Open->value,
                SupportTicketStatus::Assigned->value,
                SupportTicketStatus::PendingCustomer->value,
                SupportTicketStatus::PendingStaff->value,
            ]);

            return;
        }

        if ($group === 'resolved') {
            $query->where('status', SupportTicketStatus::Resolved->value);

            return;
        }

        if ($group === 'closed') {
            $query->where('status', SupportTicketStatus::Closed->value);
        }
    }

    public function findOwnedOrFail(User $customer, string $ticketCode): SupportTicket
    {
        $profile = $this->requireCustomerProfile($customer);
        $ticket = SupportTicket::query()
            ->where('ticket_code', $ticketCode)
            ->where('customer_profile_id', $profile->id)
            ->first();

        if ($ticket === null) {
            abort(404);
        }

        Gate::forUser($customer)->authorize('view', $ticket);

        return $ticket;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    private function storeAttachments(SupportTicket $ticket, SupportTicketMessage $message, User $uploader, array $uploads): void
    {
        foreach ($uploads as $upload) {
            $stored = $this->media->store($upload, (int) $ticket->id);
            SupportTicketAttachment::query()->create([
                'support_ticket_id' => $ticket->id,
                'support_ticket_message_id' => $message->id,
                'uploaded_by' => $uploader->id,
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'original_name' => $stored['original_name'],
                'mime' => $stored['mime'],
                'size_bytes' => $stored['size'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function recordEvent(
        SupportTicket $ticket,
        SupportTicketEventType $type,
        ?string $from,
        ?string $to,
        ?User $actor,
        ?string $reason = null,
        ?array $metadata = null,
    ): void {
        SupportTicketEvent::query()->create([
            'support_ticket_id' => $ticket->id,
            'event_type' => $type,
            'from_value' => $from,
            'to_value' => $to,
            'actor_user_id' => $actor?->id,
            'reason' => $reason,
            'metadata' => $metadata,
        ]);
    }

    private function requireCustomerProfile(User $user): CustomerProfile
    {
        $profile = $user->customerProfile;
        if ($profile === null) {
            throw ValidationException::withMessages([
                'customer' => 'Only customers can create support tickets.',
            ]);
        }

        return $profile;
    }

    private function notifyAdminsTicketCreated(SupportTicket $ticket): void
    {
        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::TicketCreated,
            title: 'New support ticket',
            message: "Ticket {$ticket->ticket_code} was opened ({$ticket->category->label()}).",
            actionUrl: route('admin.support-tickets.show', $ticket),
            relatedType: SupportTicket::class,
            relatedId: $ticket->id,
            meta: [
                'ticket_code' => $ticket->ticket_code,
                'category' => $ticket->category->value,
                'priority' => $ticket->priority->value,
            ],
            dedupeKey: 'ticket.created:'.$ticket->id,
        );
    }

    private function notifyAdminsCustomerReplied(SupportTicket $ticket): void
    {
        $recipientIds = null;
        if ($ticket->assigned_to !== null) {
            $recipientIds = [(int) $ticket->assigned_to];
        }

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::TicketCustomerReplied,
            title: 'Customer replied to ticket',
            message: "Customer replied on ticket {$ticket->ticket_code}.",
            actionUrl: route('admin.support-tickets.show', $ticket),
            relatedType: SupportTicket::class,
            relatedId: $ticket->id,
            meta: [
                'ticket_code' => $ticket->ticket_code,
                'assigned_to' => $ticket->assigned_to,
            ],
            dedupeKey: 'ticket.customer_replied:'.$ticket->id.':'.now()->timestamp,
            recipientUserIds: $recipientIds,
        );
    }

    private function notifyAssignee(SupportTicket $ticket, User $assignee): void
    {
        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::TicketAssigned,
            title: 'Support ticket assigned',
            message: "Ticket {$ticket->ticket_code} was assigned to you.",
            actionUrl: route('admin.support-tickets.show', $ticket),
            relatedType: SupportTicket::class,
            relatedId: $ticket->id,
            meta: ['ticket_code' => $ticket->ticket_code],
            dedupeKey: 'ticket.assigned:'.$ticket->id.':'.$assignee->id,
            recipientUserIds: [$assignee->id],
        );
    }

    private function notifyCustomerStaffReplied(SupportTicket $ticket): void
    {
        $user = $ticket->customerProfile?->user;
        if ($user === null || ! filled($user->email)) {
            return;
        }

        Notification::send($user, new SupportTicketCustomerNotification(
            ticketCode: $ticket->ticket_code,
            subjectLine: 'Update on your support ticket '.$ticket->ticket_code,
            bodyLine: 'Our support team replied to your ticket. Sign in to view the conversation.',
            actionUrl: public_route('storefront.support.show', ['ticketCode' => $ticket->ticket_code]),
        ));
    }

    private function notifyCustomerResolved(SupportTicket $ticket): void
    {
        $user = $ticket->customerProfile?->user;
        if ($user === null || ! filled($user->email)) {
            return;
        }

        Notification::send($user, new SupportTicketCustomerNotification(
            ticketCode: $ticket->ticket_code,
            subjectLine: 'Your support ticket '.$ticket->ticket_code.' was resolved',
            bodyLine: 'Your ticket was marked resolved. You can reply from My Support if you still need help.',
            actionUrl: public_route('storefront.support.show', ['ticketCode' => $ticket->ticket_code]),
        ));
    }
}
