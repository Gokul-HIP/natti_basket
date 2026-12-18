<?php

namespace App\Livewire\Admin\SupportTickets;

use App\Enums\AccountStatus;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketStatus;
use App\Events\SupportMessagePosted;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportChatSessionService;
use App\Services\SupportTicketMediaService;
use App\Services\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Show extends Component
{
    use WithFileUploads;

    public SupportTicket $ticket;

    public string $body = '';

    public bool $internal = false;

    public string $replyStatus = 'pending_customer';

    public string $status = '';

    public string $assigneeId = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $attachments = [];

    public function mount(SupportTicket $ticket): void
    {
        Gate::authorize('view', $ticket);
        $this->ticket = $ticket;
        $this->status = $ticket->status->value;
        $this->assigneeId = $ticket->assigned_to !== null ? (string) $ticket->assigned_to : '';
    }

    public function removeAttachment(int $slot): void
    {
        unset($this->attachments[$slot]);
    }

    public function reply(SupportTicketService $tickets): void
    {
        Gate::authorize('respond', $this->ticket);
        $staff = auth()->user();
        abort_unless($staff !== null, 403);

        $this->validate([
            'body' => ['required', 'string', 'max:5000'],
            'attachments' => ['array', 'max:'.SupportTicketMediaService::MAX_FILES_PER_MESSAGE],
            'attachments.*' => ['file', 'max:'.SupportTicketMediaService::MAX_FILE_SIZE_KB],
            'replyStatus' => ['required', Rule::in(array_keys(SupportTicketStatus::options()))],
        ]);

        $nextStatus = $this->internal
            ? null
            : (SupportTicketStatus::tryFrom($this->replyStatus) ?? SupportTicketStatus::PendingCustomer);

        $uploads = array_values(array_filter(
            $this->attachments,
            static fn ($file): bool => $file instanceof TemporaryUploadedFile,
        ));

        try {
            $tickets->replyAsStaff(
                $staff,
                $this->ticket,
                $this->body,
                $this->internal,
                $uploads,
                $nextStatus,
            );
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->reset('body', 'attachments');
        $this->internal = false;
        $this->dispatch('support-uploader-reset');
        $this->ticket = $this->ticket->fresh() ?? $this->ticket;
        $this->status = $this->ticket->status->value;
        $this->dispatch('naati-toast', type: 'success', title: 'Reply Posted', message: 'Ticket updated.');
        $this->dispatch('support-scroll-latest');
    }

    /**
     * Pointer from support-realtime.js after a broadcast; the thread is rendered from the database.
     */
    public function receiveRealtime(): void
    {
        Gate::authorize('view', $this->ticket);
        $this->syncTicketFromDatabase();
    }

    /**
     * Client countdown reached zero: let the server confirm (and broadcast) the expiry.
     */
    public function refreshSession(SupportChatSessionService $sessions): void
    {
        Gate::authorize('view', $this->ticket);
        $sessions->recordExpiryIfDue($this->ticket);
        $this->syncTicketFromDatabase();
    }

    public function extendSession(SupportChatSessionService $sessions): void
    {
        Gate::authorize('extendSession', $this->ticket);
        $actor = auth()->user();
        abort_unless($actor !== null, 403);

        $result = $sessions->extend($actor, $this->ticket);
        $this->syncTicketFromDatabase();

        $minutes = $sessions->extensionMinutes();
        $this->dispatch(
            'naati-toast',
            type: 'success',
            title: $result['outcome'] === 'duplicate' ? 'Already Extended' : 'Session Extended',
            message: $result['outcome'] === 'duplicate'
                ? 'The chat session was just extended.'
                : "Chat session extended by {$minutes} minutes.",
        );
    }

    private function syncTicketFromDatabase(): void
    {
        $this->ticket = $this->ticket->fresh() ?? $this->ticket;
        $this->status = $this->ticket->status->value;
    }

    public function assign(SupportTicketService $tickets): void
    {
        Gate::authorize('assign', $this->ticket);
        $actor = auth()->user();
        abort_unless($actor !== null, 403);

        $assignee = null;
        if ($this->assigneeId !== '') {
            $assignee = User::query()->findOrFail((int) $this->assigneeId);
        }

        try {
            $this->ticket = $tickets->assign($actor, $this->ticket, $assignee);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->status = $this->ticket->status->value;
        $this->dispatch('naati-toast', type: 'success', title: 'Assignment Updated', message: 'Ticket assignee saved.');
    }

    public function updateStatus(SupportTicketService $tickets): void
    {
        Gate::authorize('updateStatus', $this->ticket);
        $actor = auth()->user();
        abort_unless($actor !== null, 403);

        $status = SupportTicketStatus::tryFrom($this->status);
        if ($status === null) {
            $this->addError('status', 'Choose a valid status.');

            return;
        }

        try {
            $this->ticket = $tickets->updateStatus($actor, $this->ticket, $status);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->dispatch('naati-toast', type: 'success', title: 'Status Updated', message: 'Ticket status saved.');
    }

    public function render(SupportChatSessionService $sessions): View
    {
        $this->ticket->load([
            'customerProfile.user',
            'order',
            'assignee',
            'messages.author',
            'messages.attachments',
            'events.actor',
            'attachments',
        ]);

        $assignees = User::query()
            ->permission('support.respond')
            ->where('account_status', AccountStatus::Active)
            ->orderBy('name')
            ->get(['id', 'name']);

        $assigneeOptions = ['' => 'Unassigned'];
        foreach ($assignees as $assignee) {
            $assigneeOptions[(string) $assignee->id] = $assignee->name;
        }

        return view('livewire.admin.support-tickets.show', [
            'statusOptions' => SupportTicketStatus::options(),
            'priorityOptions' => SupportTicketPriority::options(),
            'assigneeOptions' => $assigneeOptions,
            'canAssign' => Gate::allows('assign', $this->ticket),
            'canRespond' => Gate::allows('respond', $this->ticket),
            'canResolve' => Gate::allows('resolve', $this->ticket),
            'canExtend' => Gate::allows('extendSession', $this->ticket),
            'session' => $sessions->describe($this->ticket),
            'staffChannel' => SupportMessagePosted::staffTicketChannel((int) $this->ticket->id),
            'maxFiles' => SupportTicketMediaService::MAX_FILES_PER_MESSAGE,
            'maxKb' => SupportTicketMediaService::MAX_FILE_SIZE_KB,
        ])->layout('layouts.admin', [
            'title' => $this->ticket->ticket_code,
            'breadcrumbs' => [
                ['label' => 'Support'],
                ['label' => 'Tickets', 'href' => route('admin.support-tickets.index')],
                ['label' => $this->ticket->ticket_code],
            ],
        ]);
    }
}
