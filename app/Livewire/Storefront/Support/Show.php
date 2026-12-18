<?php

namespace App\Livewire\Storefront\Support;

use App\Events\SupportMessagePosted;
use App\Services\SupportChatSessionService;
use App\Services\SupportTicketMediaService;
use App\Services\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Show extends Component
{
    use WithFileUploads;

    public string $ticketCode = '';

    public string $body = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $attachments = [];

    public function mount(string $ticketCode, SupportTicketService $tickets): void
    {
        if (! Auth::check() || Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.support.show', $ticketCode)]), navigate: false);

            return;
        }

        $tickets->findOwnedOrFail(Auth::user(), $ticketCode);
        $this->ticketCode = $ticketCode;
    }

    public function removeAttachment(int $slot): void
    {
        unset($this->attachments[$slot]);
    }

    public function reply(SupportTicketService $tickets): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $ticket = $tickets->findOwnedOrFail($user, $this->ticketCode);

        $this->validate([
            'body' => ['required', 'string', 'max:5000'],
            'attachments' => ['array', 'max:'.SupportTicketMediaService::MAX_FILES_PER_MESSAGE],
            'attachments.*' => ['file', 'max:'.SupportTicketMediaService::MAX_FILE_SIZE_KB],
        ]);

        $uploads = array_values(array_filter(
            $this->attachments,
            static fn ($file): bool => $file instanceof TemporaryUploadedFile,
        ));

        try {
            $tickets->replyAsCustomer($user, $ticket, $this->body, $uploads);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->reset('body', 'attachments');
        $this->dispatch('support-uploader-reset');
        session()->flash('status', 'Reply sent.');
        $this->dispatch('support-scroll-latest');
    }

    /**
     * Called by support-realtime.js after a broadcast. The broadcast is only a pointer; the
     * thread is always rendered from the database through this authorised component, so
     * a message can never be shown twice or to the wrong person.
     */
    public function receiveRealtime(SupportTicketService $tickets): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $tickets->findOwnedOrFail($user, $this->ticketCode);
    }

    /**
     * Client countdown reached zero: let the server confirm (and broadcast) the expiry.
     */
    public function refreshSession(SupportTicketService $tickets, SupportChatSessionService $sessions): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $sessions->recordExpiryIfDue($tickets->findOwnedOrFail($user, $this->ticketCode));
    }

    public function render(SupportTicketService $tickets, SupportChatSessionService $sessions): View
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $ticket = $tickets->findOwnedOrFail($user, $this->ticketCode);
        $ticket->load([
            'order',
            'messages' => fn ($query) => $query->where('is_internal', false)->with(['author', 'attachments']),
        ]);

        $session = $sessions->describe($ticket);

        return view('livewire.storefront.support.show', [
            'ticket' => $ticket,
            'session' => $session,
            'customerChannel' => SupportMessagePosted::customerTicketChannel((int) $ticket->id),
            'canReply' => $ticket->status->allowsCustomerReply() && $session['can_customer_post'],
            'maxFiles' => SupportTicketMediaService::MAX_FILES_PER_MESSAGE,
            'maxKb' => SupportTicketMediaService::MAX_FILE_SIZE_KB,
        ])->layout('storefrontend.layouts.app', [
            'title' => $ticket->ticket_code.' — Support — '.brand()->name(),
            'description' => 'Support ticket conversation.',
            'bodyClass' => 'page-body page-account page-support',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'account-hub',
                6 => 'support',
            ],
            'robots' => 'noindex',
            'realtime' => true,
        ]);
    }
}
